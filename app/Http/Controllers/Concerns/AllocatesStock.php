<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatch;
use App\Models\OrderItemStockLot;
use App\Models\PharmacyBatch;
use App\Models\StockLot;
use Illuminate\Validation\ValidationException;

// Stock draw-down and give-back for order lines, shared by the Orders
// page and the Quotations page (converting a quotation creates an
// order, which must take stock exactly like a hand-typed one).
// Pharmacy draws from PharmacyBatch (FEFO); the types in
// Company::STOCK_TRACKED_TYPES draw from StockLot (FIFO); every other
// type has no stock table and these methods do nothing for it.
trait AllocatesStock
{
    // ---- stock ------------------------------------------------------------

    private function qty($value): float
    {
        return round((float) $value, 2);
    }

    // "5.00" -> "5", "2.50" -> "2.5" for messages.
    private function fmt($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    // Units currently sellable per product, keyed by product id.
    // Pharmacy counts only active, unexpired batches; stock-tracked
    // types count active lots. Mirrors exactly what allocateStock()
    // is allowed to draw from, so the hint can't disagree with the
    // real check.
    private function availableStockByProduct(Company $company)
    {
        if ($company->type === 'pharmacy') {
            return PharmacyBatch::where('company_id', $company->id)
                ->where('status', 'active')
                ->where('expiry_date', '>=', now()->toDateString())
                ->selectRaw('product_id, SUM(quantity_remaining) as total')
                ->groupBy('product_id')
                ->pluck('total', 'product_id');
        }

        return StockLot::where('company_id', $company->id)
            ->where('status', 'active')
            ->selectRaw('product_id, SUM(quantity_remaining) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');
    }

    // Draws the item's quantity down from stock for companies that
    // track it, and does nothing for custom lines (no product) or for
    // company types with no stock table. Throws if there's no stock
    // for the product at all, or not enough of it — this is the
    // actual enforcement, not just a UI warning.
    private function allocateStock(OrderItem $item, Company $company): void
    {
        if (! $item->product_id) {
            return;
        }

        // services (education sessions, outreach, consultations...) never touch stock
        if ($item->product()->where('is_service', true)->exists()) {
            return;
        }

        if ($company->type === 'pharmacy') {
            $this->allocatePharmacyStock($item, $company);
        } elseif ($company->tracksStock()) {
            $this->allocateLotStock($item, $company);
        }
    }

    // Pharmacy: active, unexpired batches that expire soonest first
    // (FEFO), splitting across batches if one alone isn't enough.
    // Whole units only.
    private function allocatePharmacyStock(OrderItem $item, Company $company): void
    {
        $requested = (int) $item->quantity;
        $remaining = $requested;

        $batches = PharmacyBatch::where('company_id', $company->id)
            ->where('product_id', $item->product_id)
            ->where('status', 'active')
            ->where('expiry_date', '>=', now()->toDateString())
            ->where('quantity_remaining', '>', 0)
            ->orderBy('expiry_date') // FEFO — soonest-expiring stock drawn first
            ->lockForUpdate()
            ->get();

        if ($batches->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => "No stock found for \"{$item->description}\" — add a batch under Operations > Pharmacy stock before this order can go through.",
            ]);
        }

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $onHand = (int) $batch->quantity_remaining;
            $take = min($onHand, $remaining);

            $batch->quantity_remaining = $onHand - $take;
            if ($batch->quantity_remaining <= 0) {
                $batch->status = 'depleted';
            }
            $batch->save();

            OrderItemBatch::create([
                'order_item_id' => $item->id,
                'pharmacy_batch_id' => $batch->id,
                'quantity' => $take,
            ]);

            $remaining -= $take;
        }

        if ($remaining > 0) {
            $available = $requested - $remaining;
            throw ValidationException::withMessages([
                'items' => "Not enough stock for \"{$item->description}\" — only {$available} of {$requested} available across active batches.",
            ]);
        }
    }

    // Stock-tracked types: active lots, oldest received first (FIFO —
    // no expiry to order by), splitting across lots if one alone isn't
    // enough. Quantities may be decimals (kg).
    private function allocateLotStock(OrderItem $item, Company $company): void
    {
        $requested = $this->qty($item->quantity);
        $remaining = $requested;

        $lots = StockLot::where('company_id', $company->id)
            ->where('product_id', $item->product_id)
            ->where('status', 'active')
            ->where('quantity_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        if ($lots->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => "No stock found for \"{$item->description}\" — add it under Operations > Stock before this order can go through.",
            ]);
        }

        foreach ($lots as $lot) {
            if ($remaining <= 0) {
                break;
            }

            $onHand = $this->qty($lot->quantity_remaining);
            $take = min($onHand, $remaining);

            $lot->quantity_remaining = $this->qty($onHand - $take);
            if ($lot->quantity_remaining <= 0) {
                $lot->status = 'depleted';
            }
            $lot->save();

            OrderItemStockLot::create([
                'order_item_id' => $item->id,
                'stock_lot_id' => $lot->id,
                'quantity' => $take,
            ]);

            $remaining = $this->qty($remaining - $take);
        }

        if ($remaining > 0) {
            $available = $this->qty($requested - $remaining);
            throw ValidationException::withMessages([
                'items' => "Not enough stock for \"{$item->description}\" — only {$this->fmt($available)} of {$this->fmt($requested)} in stock.",
            ]);
        }
    }

    // Reverses allocateStock() for every item currently on the order.
    // Called before an order's items are replaced during update(), and
    // when an order is cancelled. Safe to no-op for company types that
    // don't track stock.
    private function restoreStock(Order $order, Company $company): void
    {
        if ($company->type === 'pharmacy') {
            $this->restorePharmacyStock($order);
        } elseif ($company->tracksStock()) {
            $this->restoreLotStock($order);
        }
    }

    private function restorePharmacyStock(Order $order): void
    {
        $allocations = OrderItemBatch::whereIn('order_item_id', $order->items->pluck('id'))
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            $batch = PharmacyBatch::lockForUpdate()->find($allocation->pharmacy_batch_id);

            if ($batch) {
                $batch->quantity_remaining = (int) $batch->quantity_remaining + (int) $allocation->quantity;
                if ($batch->status === 'depleted') {
                    $batch->status = $batch->isExpired() ? 'expired' : 'active';
                }
                $batch->save();
            }

            $allocation->delete();
        }
    }

    private function restoreLotStock(Order $order): void
    {
        $allocations = OrderItemStockLot::whereIn('order_item_id', $order->items->pluck('id'))
            ->lockForUpdate()
            ->get();

        foreach ($allocations as $allocation) {
            $lot = StockLot::lockForUpdate()->find($allocation->stock_lot_id);

            if ($lot) {
                $lot->quantity_remaining = $this->qty($lot->quantity_remaining + $allocation->quantity);
                if ($lot->status === 'depleted') {
                    $lot->status = 'active';
                }
                $lot->save();
            }

            $allocation->delete();
        }
    }
}
