<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderPageRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatch;
use App\Models\OrderItemStockLot;
use App\Models\PharmacyBatch;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Available to every company type, so no abort_unless($company->type
// === ...) guard here. Stock drawdown is the one part that depends on
// the company: pharmacy draws from PharmacyBatch (expiry-aware, FEFO),
// the types in Company::STOCK_TRACKED_TYPES (hair vendor and the ACAS
// Farms units) draw from StockLot (oldest received first, FIFO), and
// every other type has no stock table to check against, so
// allocateStock/restoreStock no-op for them.
//
// An order carries: line items, an optional discount, an optional due
// date (defaults from the company's "default due days" setting) and
// notes. Every order also gets one Delivery row (delivery or
// collection) that the Deliveries page then moves through its stages.
//
// No destroy() on purpose — an order is financial history, not a
// draft. cancel() marks it void instead: stock goes back, the
// delivery is cancelled, and it drops out of revenue. cancel() and
// update() both refuse while the order has money recorded against it:
// void those payments first (Payments page).
class OrderPageController extends Controller
{
    public function index(Company $company)
    {
        $orders = Order::where('company_id', $company->id)
            ->with(['contact', 'items.product', 'payments.receipt', 'delivery'])
            ->latest()
            ->get();

        $products = Product::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'unit_price']);

        // For stock-tracked companies (and pharmacy) tell the form how
        // much of each product is available so staff aren't guessing
        // and hitting the server-side rejection blind. This is a UX
        // hint only — allocateStock() below is what enforces it.
        $tracksStock = $company->type === 'pharmacy' || $company->tracksStock();
        if ($tracksStock) {
            $stockByProduct = $this->availableStockByProduct($company);

            $products = $products->map(function ($product) use ($stockByProduct) {
                $product->available_qty = round((float) ($stockByProduct[$product->id] ?? 0), 2);

                return $product;
            });
        }

        return view('company.orders.index', [
            'company' => $company,
            'orders' => $orders,
            'contacts' => Contact::where('company_id', $company->id)
                ->where('type', 'customer')
                ->orderBy('name')
                ->get(['id', 'name', 'customer_type', 'address', 'location']),
            'products' => $products,
            'tracksStock' => $tracksStock,
            'defaultDueDays' => $company->paymentSetting?->default_due_days,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreOrderPageRequest $request, Company $company)
    {
        $this->assertBelongsToCompany($request, $company);

        $order = DB::transaction(function () use ($request, $company) {
            // Inside the transaction on purpose: if a line below is
            // refused for lack of stock, a customer created just for
            // this order is rolled back with it instead of being left
            // behind with no order.
            $contactId = $this->resolveContactId($request, $company);

            [$subtotal, $discount, $total] = $this->totals($request);

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $contactId,
                'order_number' => $this->generateOrderNumber($company),
                'total_amount' => $total,
                'discount_amount' => $discount,
                'due_date' => $this->dueDate($request, $company),
                'notes' => $request->validated('notes'),
                'created_by' => auth()->id(),
            ]);

            foreach ($request->validated('items') as $item) {
                $orderItem = $order->items()->create($this->itemPayload($item));

                // Throws and rolls back the whole transaction —
                // including the order and every item already created
                // in this loop — the moment one line can't be
                // fulfilled from stock. A stock-tracked order either
                // goes through in full or not at all.
                $this->allocateStock($orderItem, $company);
            }

            $order->delivery()->create($this->deliveryPayload($request, $company));

            return $order;
        });

        return redirect()->route('company.orders.index', ['company' => $company->slug])
            ->with('status', "Order {$order->order_number} added.");
    }

    public function update(StoreOrderPageRequest $request, Company $company, Order $order)
    {
        abort_unless($order->company_id === $company->id, 404);
        abort_if($order->status === 'void', 422, 'A cancelled order cannot be edited.');
        abort_if($order->payments()->exists(), 422, 'Cannot edit an order that already has payments logged.');
        $this->assertBelongsToCompany($request, $company);

        DB::transaction(function () use ($request, $company, $order) {
            // Give back whatever the order's current items drew from
            // stock BEFORE checking the new items against it —
            // otherwise changing 5 to 6 of the same product would look
            // like "need 6 more" instead of "need 1 more".
            $order->load('items');
            $this->restoreStock($order, $company);

            $contactId = $this->resolveContactId($request, $company);

            [$subtotal, $discount, $total] = $this->totals($request);

            $order->items()->delete();

            foreach ($request->validated('items') as $item) {
                $orderItem = $order->items()->create($this->itemPayload($item));
                $this->allocateStock($orderItem, $company);
            }

            $order->update([
                'contact_id' => $contactId,
                'total_amount' => $total,
                'discount_amount' => $discount,
                'due_date' => $this->dueDate($request, $company),
                'notes' => $request->validated('notes'),
            ]);

            // Delivery details are only rewritten while the delivery
            // is still at "received" — once staff have started moving
            // it through the stages, the Deliveries page owns it.
            $delivery = $order->delivery;
            if (! $delivery) {
                $order->delivery()->create($this->deliveryPayload($request, $company));
            } elseif ($delivery->status === 'received') {
                $delivery->update($this->deliveryPayload($request, $company));
            }
        });

        return redirect()->route('company.orders.index', ['company' => $company->slug])
            ->with('status', "Order {$order->order_number} updated.");
    }

    public function cancel(Company $company, Order $order)
    {
        abort_unless($order->company_id === $company->id, 404);
        abort_if($order->status === 'void', 422, 'This order is already cancelled.');
        abort_if(
            $order->activePayments()->exists(),
            422,
            'This order has payments recorded. Void them on the Payments page first, then cancel the order.'
        );

        DB::transaction(function () use ($company, $order) {
            $order->load('items');
            $this->restoreStock($order, $company);

            $order->update(['status' => 'void']);
            $order->delivery?->update(['status' => 'cancelled', 'updated_by' => auth()->id()]);
        });

        return redirect()->route('company.orders.index', ['company' => $company->slug])
            ->with('status', "Order {$order->order_number} cancelled.");
    }

    // ---- totals / payloads ------------------------------------------------

    // [subtotal, discount, total] for the submitted lines. The discount
    // can't exceed what the lines add up to.
    private function totals(StoreOrderPageRequest $request): array
    {
        $subtotal = round(collect($request->validated('items'))
            ->sum(fn ($item) => round((float) $item['quantity'] * (float) $item['unit_price'], 2)), 2);

        $discount = round((float) ($request->validated('discount_amount') ?? 0), 2);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Discount cannot be more than the order subtotal ('.number_format($subtotal, 2).').',
            ]);
        }

        return [$subtotal, $discount, round($subtotal - $discount, 2)];
    }

    private function itemPayload(array $item): array
    {
        $quantity = round((float) $item['quantity'], 2);
        $price = round((float) $item['unit_price'], 2);

        return [
            'product_id' => $item['product_id'] ?? null,
            'description' => $item['description'],
            'quantity' => $quantity,
            'unit_price' => $price,
            'subtotal' => round($quantity * $price, 2),
        ];
    }

    // Typed due date wins; otherwise today + the company's default
    // due days; otherwise no due date at all.
    private function dueDate(StoreOrderPageRequest $request, Company $company): ?string
    {
        if ($typed = $request->validated('due_date')) {
            return $typed;
        }

        $days = $company->paymentSetting?->default_due_days;

        return $days ? now()->addDays($days)->toDateString() : null;
    }

    private function deliveryPayload(StoreOrderPageRequest $request, Company $company): array
    {
        $method = $request->validated('delivery_method');
        $isDelivery = $method === 'delivery';

        return [
            'company_id' => $company->id,
            'method' => $method,
            'status' => 'received',
            'address' => $isDelivery ? $request->validated('delivery_address') : null,
            'location' => $isDelivery ? $request->validated('delivery_location') : null,
            'delivery_date' => $request->validated('delivery_date'),
            'updated_by' => auth()->id(),
        ];
    }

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

    // ---- ownership / contact ---------------------------------------------

    // Same gap already closed for Deals/PharmacyBatches: the request's
    // bare 'exists:' rules only confirm the row exists SOMEWHERE, not
    // that it belongs to THIS company (the validator queries the raw
    // table directly, bypassing CompanyScope). A contact_id is only
    // checked when one was actually picked — a brand-new contact is
    // created for this company by resolveContactId().
    private function assertBelongsToCompany(StoreOrderPageRequest $request, Company $company): void
    {
        $contactId = $request->validated('contact_id');
        $contactOk = ! $contactId || Contact::where('id', $contactId)
            ->where('company_id', $company->id)
            ->exists();

        $productIds = collect($request->validated('items'))->pluck('product_id')->filter();
        $productsOk = $productIds->isEmpty()
            || Product::where('company_id', $company->id)->whereIn('id', $productIds)->count() === $productIds->unique()->count();

        abort_unless($contactOk && $productsOk, 422, 'Selected customer or product does not belong to this company.');
    }

    // Returns the customer this order is for: the one picked from the
    // list, or — when the person used "+ Add new customer" — a fresh
    // customer created from what they typed. New contacts are always
    // type "customer" because that's what the Orders page lists, so
    // they show up in the dropdown next time.
    private function resolveContactId(StoreOrderPageRequest $request, Company $company): string
    {
        if ($contactId = $request->validated('contact_id')) {
            return $contactId;
        }

        return Contact::create([
            'company_id' => $company->id,
            'type' => 'customer',
            'customer_type' => $request->validated('new_contact_type') ?: 'individual',
            'name' => $request->validated('new_contact_name'),
            'contact_person' => $request->validated('new_contact_person'),
            'phone' => $request->validated('new_contact_phone'),
            'email' => $request->validated('new_contact_email'),
            'location' => $request->validated('new_contact_location'),
        ])->id;
    }

    // Delegates to DocumentNumber so the sequence is shared by every
    // company with the same 3-letter prefix (see that class).
    private function generateOrderNumber(Company $company): string
    {
        return DocumentNumber::order($company->name);
    }
}
