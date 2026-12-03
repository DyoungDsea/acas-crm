<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockLot;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Purchase orders to suppliers: foreign-currency goods, landed costs
// (freight, duty, clearing), supplier payments, and receiving into stock.
class PurchaseOrderPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = PurchaseOrder::where('company_id', $company->id)->with(['supplier', 'items', 'payments'])->latest();
        if ($request->filled('status') && isset(PurchaseOrder::STATUSES[$request->status])) {
            $q->where('status', $request->status);
        }

        $rates = [];
        foreach (array_keys(ExchangeRate::CURRENCIES) as $c) {
            $rates[$c] = ExchangeRate::current($company->id, $c);
        }

        return view('company.kezong.purchase-orders', [
            'company' => $company,
            'orders' => $q->paginate(25)->withQueryString(),
            'suppliers' => $this->suppliers($company),
            'products' => Product::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'currencies' => ExchangeRate::CURRENCIES, 'rates' => $rates,
            'statuses' => PurchaseOrder::STATUSES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $data = $request->validate([
            'supplier_contact_id' => ['required', 'string'],
            'currency' => ['required', Rule::in(array_keys(ExchangeRate::CURRENCIES))],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'ordered_on' => ['nullable', 'date'],
            'expected_on' => ['nullable', 'date'],
            'origin_country' => ['nullable', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', 'string'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ]);

        abort_unless(Contact::where('company_id', $company->id)->whereKey($data['supplier_contact_id'])->exists(), 422);

        $rate = $data['currency'] === 'NGN' ? 1 : ($data['exchange_rate'] ?? ExchangeRate::current($company->id, $data['currency']));
        if (! $rate) {
            throw ValidationException::withMessages(['exchange_rate' => "No {$data['currency']} rate has been entered yet. Add it under Exchange rates, or type the rate here."]);
        }

        // keep only the lines that were filled in
        $items = [];
        foreach ($data['items'] as $i) {
            if (empty($i['quantity']) || ! isset($i['unit_price']) || $i['unit_price'] === '') {
                continue;
            }
            $pid = $i['product_id'] ?: null;
            $desc = trim((string) ($i['description'] ?? ''));
            if ($pid) {
                $p = Product::where('company_id', $company->id)->whereKey($pid)->first();
                abort_unless($p, 422);
                $desc = $desc ?: $p->name;
            }
            if ($desc === '') {
                throw ValidationException::withMessages(['items' => 'Each line needs a product or a description.']);
            }
            $items[] = ['product_id' => $pid, 'description' => $desc, 'quantity' => $i['quantity'], 'unit_price' => $i['unit_price'], 'received_qty' => 0];
        }
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'Add at least one line with a quantity and a price.']);
        }

        $po = DB::transaction(function () use ($company, $data, $rate, $items) {
            $po = PurchaseOrder::create([
                'company_id' => $company->id,
                'po_number' => DocumentNumber::purchaseOrder($company->name),
                'supplier_contact_id' => $data['supplier_contact_id'],
                'currency' => $data['currency'],
                'exchange_rate' => $rate,
                'status' => 'draft',
                'ordered_on' => $data['ordered_on'] ?? null,
                'expected_on' => $data['expected_on'] ?? null,
                'origin_country' => $data['origin_country'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $po->items()->createMany($items);

            return $po;
        });

        return redirect()->route('company.purchase-orders.show', ['company' => $company->slug, 'po' => $po->id])
            ->with('status', "Purchase order {$po->po_number} saved as a draft.");
    }

    public function show(Company $company, string $po)
    {
        $this->guard($company);
        $order = $this->find($company, $po);
        $order->load(['supplier', 'items.product', 'costs.party', 'payments', 'shipments']);

        return view('company.kezong.purchase-order-show', [
            'company' => $company, 'po' => $order,
            'parties' => Contact::where('company_id', $company->id)->whereIn('type', ['vendor', 'partner'])->orderBy('name')->get(['id', 'name']),
            'costTypes' => PurchaseOrder::COST_TYPES,
            'landed' => $this->landedUnitCosts($order),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    // draft -> ordered
    public function place(Company $company, string $po)
    {
        $this->guard($company);
        $order = $this->find($company, $po);
        abort_unless($order->status === 'draft', 422);
        $order->update(['status' => 'ordered', 'ordered_on' => $order->ordered_on ?? today()]);

        return back()->with('status', 'Purchase order marked as ordered.');
    }

    public function addCost(Request $request, Company $company, string $po)
    {
        $this->guard($company);
        $order = $this->find($company, $po);
        abort_if(in_array($order->status, ['cancelled'], true), 422);

        $data = $request->validate([
            'cost_type' => ['required', Rule::in(array_keys(PurchaseOrder::COST_TYPES))],
            'party_contact_id' => ['nullable', 'string'],
            'amount_ngn' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'incurred_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if (! empty($data['party_contact_id'])) {
            abort_unless(Contact::where('company_id', $company->id)->whereKey($data['party_contact_id'])->exists(), 422);
        }

        $order->costs()->create($data + ['incurred_on' => $data['incurred_on'] ?? today()]);

        $msg = 'Cost added.';
        if (in_array($order->status, ['received', 'partially_received'], true)) {
            $msg .= ' Stock already received keeps the landed cost it was received at.';
        }

        return back()->with('status', $msg);
    }

    public function addPayment(Request $request, Company $company, string $po)
    {
        $this->guard($company);
        $order = $this->find($company, $po);
        abort_if($order->status === 'cancelled', 422);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'paid_on' => ['nullable', 'date'],
        ]);

        $rate = $order->currency === 'NGN' ? 1 : ($data['exchange_rate'] ?? (float) $order->exchange_rate);
        $order->payments()->create([
            'amount' => $data['amount'],
            'exchange_rate' => $rate,
            'amount_ngn' => round($data['amount'] * $rate, 2),
            'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null,
            'paid_on' => $data['paid_on'] ?? today(),
            'created_by' => auth()->id(),
        ]);

        return back()->with('status', 'Supplier payment recorded.');
    }

    // Receive goods. Product lines go into stock as a lot at their landed cost.
    public function receive(Request $request, Company $company, string $po)
    {
        $this->guard($company);

        $request->validate(['qty' => ['required', 'array'], 'qty.*' => ['nullable', 'numeric', 'min:0']]);

        $count = DB::transaction(function () use ($request, $company, $po) {
            $order = PurchaseOrder::where('company_id', $company->id)->whereKey($po)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($order->status, ['ordered', 'partially_received'], true), 422, 'Only ordered purchase orders can be received.');
            $order->load('items');
            $landed = $this->landedUnitCosts($order);
            $n = 0;

            foreach ($order->items as $item) {
                $q = (float) ($request->input("qty.{$item->id}") ?? 0);
                if ($q <= 0) {
                    continue;
                }
                $left = (float) $item->quantity - (float) $item->received_qty;
                if ($q > $left + 0.0001) {
                    throw ValidationException::withMessages(['qty' => "Only {$left} of \"{$item->description}\" is still outstanding."]);
                }

                if ($item->product_id) {
                    StockLot::create([
                        'company_id' => $company->id,
                        'product_id' => $item->product_id,
                        'vendor_contact_id' => $order->supplier_contact_id,
                        'reference' => $order->po_number,
                        'quantity_received' => $q,
                        'quantity_remaining' => $q,
                        'unit_cost' => $landed[$item->id],
                        'received_at' => now(),
                        'status' => 'active',
                    ]);
                }
                $item->update(['received_qty' => (float) $item->received_qty + $q]);
                $n++;
            }

            if ($n === 0) {
                throw ValidationException::withMessages(['qty' => 'Enter a quantity for at least one line.']);
            }

            $order->load('items');
            $done = $order->items->every(fn ($i) => (float) $i->received_qty >= (float) $i->quantity - 0.0001);
            $order->update(['status' => $done ? 'received' : 'partially_received', 'received_at' => $done ? now() : $order->received_at]);

            return $n;
        });

        return back()->with('status', "Received {$count} line(s).");
    }

    public function cancel(Company $company, string $po)
    {
        $this->guard($company);
        $order = $this->find($company, $po);
        abort_unless(in_array($order->status, ['draft', 'ordered'], true) && $order->items()->sum('received_qty') == 0, 422, 'Only a purchase order with nothing received can be cancelled.');
        $order->update(['status' => 'cancelled']);

        return back()->with('status', 'Purchase order cancelled.');
    }

    // ---- helpers ---------------------------------------------------------

    // item id => landed cost per unit in naira:
    // goods at the PO rate plus this PO's costs shared out by goods value.
    private function landedUnitCosts(PurchaseOrder $order): array
    {
        $order->loadMissing(['items', 'costs']);
        $rate = (float) $order->exchange_rate;
        $goodsNgn = $order->items->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_price * $rate);
        $costs = (float) $order->costs->sum('amount_ngn');
        $out = [];
        foreach ($order->items as $i) {
            $qty = (float) $i->quantity;
            $lineNgn = $qty * (float) $i->unit_price * $rate;
            $share = $goodsNgn > 0 ? $costs * $lineNgn / $goodsNgn : 0;
            $out[$i->id] = $qty > 0 ? round((float) $i->unit_price * $rate + $share / $qty, 2) : 0;
        }

        return $out;
    }

    private function guard(Company $company): void
    {
        abort_unless(in_array($company->type, array_merge(['trading'], Company::FARM_UNIT_TYPES), true), 404);
    }

    private function find(Company $company, string $id): PurchaseOrder
    {
        return PurchaseOrder::where('company_id', $company->id)->whereKey($id)->firstOrFail();
    }

    private function suppliers(Company $company)
    {
        return Contact::where('company_id', $company->id)->whereIn('type', ['vendor', 'partner'])->orderBy('name')->get(['id', 'name']);
    }
}
