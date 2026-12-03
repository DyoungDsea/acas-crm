<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatch;
use App\Models\OrderItemStockLot;
use App\Models\PharmacyBatch;
use App\Models\StockLot;
use App\Support\Access;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Customer returns. A credit note lowers the order total, can put goods back into stock
// (from the lots/batches they came from), and records any refund paid out.
class CreditNotePageController extends Controller
{
    public function index(Company $company)
    {
        $notes = CreditNote::where('company_id', $company->id)->with(['order.contact:id,name', 'creator:id,name'])
            ->when(Access::ownOnly(), fn ($q) => $q->whereHas('order', fn ($o) => $o->where('created_by', auth()->id())))
            ->latest('credit_date')->latest()->paginate(30);

        return view('company.returns.index', [
            'company' => $company, 'notes' => $notes,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function create(Company $company, string $order)
    {
        $o = $this->order($company, $order);
        abort_if($o->status === 'void', 422, 'This order is cancelled.');
        $o->load(['items.product', 'contact']);

        $returned = $this->returnedQty($o);
        $f = $this->netFactor($o);
        $rows = $o->items->map(fn ($i) => [
            'item' => $i,
            'left' => round((float) $i->quantity - (float) ($returned[$i->id] ?? 0), 2),
            'net_price' => round((float) $i->unit_price * $f, 2),
            'stocked' => $this->movesStock($i, $company),
        ]);

        return view('company.returns.create', [
            'company' => $company, 'order' => $o, 'rows' => $rows,
            'paid' => $o->amountPaid(),
            'hasInstalments' => $o->instalments()->exists(),
            'pharmacy' => $company->type === 'pharmacy',
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company, string $order)
    {
        $d = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
            'credit_date' => ['required', 'date'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.restock' => ['nullable', 'boolean'],
            'refund_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'refund_method' => ['nullable', 'string', 'max:40'],
            'refund_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $note = DB::transaction(function () use ($company, $order, $d) {
            $o = Order::where('company_id', $company->id)->whereKey($order)->lockForUpdate()->firstOrFail();
            abort_if(Access::ownOnly() && $o->created_by !== auth()->id(), 404);
            abort_if($o->status === 'void', 422, 'This order is cancelled.');
            if ($o->instalments()->exists()) {
                throw ValidationException::withMessages(['lines' => 'This order has an instalment schedule. Cancel or change the schedule first, then return the goods.']);
            }
            $o->load('items');

            $returned = $this->returnedQty($o);
            $f = $this->netFactor($o);
            $lines = [];
            foreach ($o->items as $item) {
                $q = round((float) ($d['lines'][$item->id]['qty'] ?? 0), 2);
                if ($q <= 0) {
                    continue;
                }
                $left = round((float) $item->quantity - (float) ($returned[$item->id] ?? 0), 2);
                if ($q > $left + 0.0001) {
                    throw ValidationException::withMessages(['lines' => "Only {$left} of \"{$item->description}\" can still be returned."]);
                }
                $unit = round((float) $item->unit_price * $f, 2);
                $lines[] = ['item' => $item, 'qty' => $q, 'unit' => $unit, 'amount' => round($q * $unit, 2), 'restock' => (bool) ($d['lines'][$item->id]['restock'] ?? false)];
            }
            if (! $lines) {
                throw ValidationException::withMessages(['lines' => 'Enter a quantity for at least one item.']);
            }

            $credit = round(collect($lines)->sum('amount'), 2);
            $credit = min($credit, round((float) $o->total_amount, 2));   // never more than the order is worth
            $newTotal = round((float) $o->total_amount - $credit, 2);

            // refund can only be money actually received beyond the new total
            $refund = round((float) ($d['refund_amount'] ?? 0), 2);
            $maxRefund = max(0, round($o->amountPaid() - $newTotal, 2));
            if ($refund > $maxRefund + 0.0001) {
                throw ValidationException::withMessages(['refund_amount' => 'At most '.number_format($maxRefund, 2).' can be refunded: the customer has paid '.number_format($o->amountPaid(), 2).' against a new total of '.number_format($newTotal, 2).'.']);
            }

            $note = CreditNote::create([
                'company_id' => $company->id, 'order_id' => $o->id,
                'credit_number' => DocumentNumber::creditNote($company->name),
                'credit_date' => $d['credit_date'], 'reason' => $d['reason'] ?? null,
                'total_amount' => $credit, 'refund_amount' => $refund,
                'refund_method' => $refund > 0 ? ($d['refund_method'] ?? null) : null,
                'refund_reference' => $refund > 0 ? ($d['refund_reference'] ?? null) : null,
                'created_by' => auth()->id(),
            ]);

            foreach ($lines as $l) {
                $restocked = false;
                if ($l['restock'] && $this->movesStock($l['item'], $company)) {
                    $this->restock($l['item'], $l['qty'], $company);
                    $restocked = true;
                }
                $note->items()->create([
                    'order_item_id' => $l['item']->id, 'quantity' => $l['qty'], 'unit_price' => $l['unit'],
                    'amount' => $l['amount'], 'restocked' => $restocked,
                ]);
            }

            // scale discount and tax with the new total so the order still adds up
            $oldTotal = (float) $o->total_amount;
            $ratio = $oldTotal > 0 ? $newTotal / $oldTotal : 0;
            $o->discount_amount = round((float) $o->discount_amount * $ratio, 2);
            $o->tax_amount = round((float) $o->tax_amount * $ratio, 2);
            $o->total_amount = $newTotal;
            $o->save();

            if ($newTotal <= 0.005) {
                $o->update(['status' => 'void']);            // returned in full
                $o->delivery?->update(['status' => 'cancelled', 'updated_by' => auth()->id()]);
            } else {
                $o->refreshStatus();
            }

            return $note;
        });

        return redirect()->route('company.returns.show', ['company' => $company->slug, 'note' => $note->id])
            ->with('status', "Credit note {$note->credit_number} created.");
    }

    public function show(Company $company, string $note)
    {
        $n = CreditNote::where('company_id', $company->id)->whereKey($note)->firstOrFail();
        abort_if(Access::ownOnly() && $n->order?->created_by !== auth()->id(), 404);
        $n->load(['order.contact', 'items.orderItem', 'creator']);

        return view('company.returns.show', ['company' => $company, 'note' => $n, 'menu' => config('menus.company'), 'contextLabel' => $company->name]);
    }

    // ---- helpers ---------------------------------------------------------

    private function order(Company $company, string $id): Order
    {
        $o = Order::where('company_id', $company->id)->whereKey($id)->firstOrFail();
        abort_if(Access::ownOnly() && $o->created_by !== auth()->id(), 404);

        return $o;
    }

    // order_item_id => quantity already returned
    private function returnedQty(Order $o): array
    {
        return CreditNoteItem::whereIn('order_item_id', $o->items()->pluck('id'))
            ->selectRaw('order_item_id, SUM(quantity) as q')->groupBy('order_item_id')->pluck('q', 'order_item_id')
            ->map(fn ($v) => (float) $v)->all();
    }

    // what the customer really paid per naira of list price (after discount and tax)
    private function netFactor(Order $o): float
    {
        $lines = (float) $o->items()->sum('subtotal');

        return $lines > 0 ? (float) $o->total_amount / $lines : 1.0;
    }

    private function movesStock(OrderItem $item, Company $company): bool
    {
        if (! $item->product_id || $item->product()->where('is_service', true)->exists()) {
            return false;
        }

        return $company->type === 'pharmacy' || $company->tracksStock();
    }

    // Give the returned quantity back to the lots/batches the sale drew from, latest draw first.
    private function restock(OrderItem $item, float $qty, Company $company): void
    {
        $remaining = $qty;

        if ($company->type === 'pharmacy') {
            foreach (OrderItemBatch::where('order_item_id', $item->id)->orderByDesc('id')->lockForUpdate()->get() as $a) {
                if ($remaining <= 0) {
                    break;
                }
                $give = min((float) $a->quantity, $remaining);
                $batch = PharmacyBatch::lockForUpdate()->find($a->pharmacy_batch_id);
                if ($batch) {
                    $batch->quantity_remaining = (int) $batch->quantity_remaining + (int) round($give);
                    if ($batch->status === 'depleted') {
                        $batch->status = 'active';
                    }
                    $batch->save();
                }
                $a->quantity = round((float) $a->quantity - $give, 2);
                $a->quantity > 0 ? $a->save() : $a->delete();
                $remaining = round($remaining - $give, 2);
            }

            return;
        }

        foreach (OrderItemStockLot::where('order_item_id', $item->id)->orderByDesc('id')->lockForUpdate()->get() as $a) {
            if ($remaining <= 0) {
                break;
            }
            $give = min((float) $a->quantity, $remaining);
            $lot = StockLot::lockForUpdate()->find($a->stock_lot_id);
            if ($lot) {
                $lot->quantity_remaining = round((float) $lot->quantity_remaining + $give, 2);
                if ($lot->status === 'depleted') {
                    $lot->status = 'active';
                }
                $lot->save();
            }
            $a->quantity = round((float) $a->quantity - $give, 2);
            $a->quantity > 0 ? $a->save() : $a->delete();
            $remaining = round($remaining - $give, 2);
        }
    }
}
