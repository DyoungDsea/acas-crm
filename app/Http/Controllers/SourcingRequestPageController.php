<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SourcingQuote;
use App\Models\SourcingRequest;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Customer sourcing requests: request -> supplier quotes -> choose one ->
// invoice the customer (order) and/or raise a purchase order to the supplier.
class SourcingRequestPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = SourcingRequest::where('company_id', $company->id)->with(['customer', 'chosenQuote.supplier'])->latest();
        if ($request->filled('status') && isset(SourcingRequest::STATUSES[$request->status])) {
            $q->where('status', $request->status);
        }

        return view('company.kezong.sourcing', [
            'company' => $company,
            'requests' => $q->paginate(25)->withQueryString(),
            'customers' => $this->contacts($company, ['customer', 'lead']),
            'products' => Product::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'statuses' => SourcingRequest::STATUSES,
            'feeTypes' => SourcingRequest::FEE_TYPES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $data = $request->validate([
            'customer_contact_id' => ['required', 'string'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'product_id' => ['nullable', 'string'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'unit' => ['nullable', 'string', 'max:30'],
            'target_price_ngn' => ['nullable', 'numeric', 'min:0'],
            'needed_by' => ['nullable', 'date'],
            'fee_type' => ['required', Rule::in(array_keys(SourcingRequest::FEE_TYPES))],
            'fee_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $this->ownContact($company, $data['customer_contact_id']);
        if (! empty($data['product_id'])) {
            abort_unless(Product::where('company_id', $company->id)->whereKey($data['product_id'])->exists(), 422);
        }

        $sr = SourcingRequest::create($data + [
            'company_id' => $company->id,
            'request_number' => DocumentNumber::sourcingRequest($company->name),
            'status' => 'open',
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('company.sourcing.show', ['company' => $company->slug, 'sourcing' => $sr->id])
            ->with('status', "Request {$sr->request_number} created. Now add supplier quotes.");
    }

    public function show(Company $company, string $sourcing)
    {
        $this->guard($company);
        $sr = $this->find($company, $sourcing);
        $sr->load(['customer', 'quotes.supplier', 'chosenQuote.supplier', 'order', 'purchaseOrder', 'product']);

        $rates = [];
        foreach (array_keys(ExchangeRate::CURRENCIES) as $c) {
            $rates[$c] = ExchangeRate::current($company->id, $c);
        }

        return view('company.kezong.sourcing-show', [
            'company' => $company, 'sr' => $sr,
            'suppliers' => $this->contacts($company, ['vendor', 'partner']),
            'currencies' => ExchangeRate::CURRENCIES, 'rates' => $rates,
            'feeTypes' => SourcingRequest::FEE_TYPES, 'statuses' => SourcingRequest::STATUSES,
            'lines' => $this->invoiceLines($sr),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, string $sourcing)
    {
        $this->guard($company);
        $sr = $this->find($company, $sourcing);

        $data = $request->validate([
            'fee_type' => ['required', Rule::in(array_keys(SourcingRequest::FEE_TYPES))],
            'fee_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'status' => ['required', Rule::in(array_keys(SourcingRequest::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        // the fee decides the invoice amount, so it is locked once a customer order exists
        if ($sr->order_id && ($data['fee_type'] !== $sr->fee_type || (float) $data['fee_value'] !== (float) $sr->fee_value)) {
            throw ValidationException::withMessages(['fee_type' => 'The customer order already exists, so the fee can no longer change.']);
        }

        $sr->update($data);

        return back()->with('status', 'Request updated.');
    }

    public function addQuote(Request $request, Company $company, string $sourcing)
    {
        $this->guard($company);
        $sr = $this->find($company, $sourcing);
        abort_if(in_array($sr->status, ['closed', 'cancelled'], true), 422);

        $data = $request->validate([
            'supplier_contact_id' => ['required', 'string'],
            'currency' => ['required', Rule::in(array_keys(ExchangeRate::CURRENCIES))],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'origin_country' => ['nullable', 'string', 'max:80'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->ownContact($company, $data['supplier_contact_id']);
        $data['exchange_rate'] = $data['currency'] === 'NGN' ? 1 : ($data['exchange_rate'] ?? ExchangeRate::current($company->id, $data['currency']));
        if (! $data['exchange_rate']) {
            throw ValidationException::withMessages(['exchange_rate' => "No {$data['currency']} rate has been entered yet. Add it under Exchange rates, or type the rate here."]);
        }

        $sr->quotes()->create($data);
        if ($sr->status === 'open') {
            $sr->update(['status' => 'quoted']);
        }

        return back()->with('status', 'Quote added.');
    }

    public function chooseQuote(Company $company, string $sourcing, string $quote)
    {
        $this->guard($company);
        $sr = $this->find($company, $sourcing);
        abort_if($sr->order_id || $sr->purchase_order_id, 422, 'An order has already been raised from this request.');

        $q = $sr->quotes()->whereKey($quote)->firstOrFail();
        $sr->update(['chosen_quote_id' => $q->id]);

        return back()->with('status', 'Quote chosen.');
    }

    // Invoice the customer from the chosen quote, applying the fee rule.
    public function createOrder(Company $company, string $sourcing)
    {
        $this->guard($company);

        $order = DB::transaction(function () use ($company, $sourcing) {
            $sr = SourcingRequest::where('company_id', $company->id)->whereKey($sourcing)->lockForUpdate()->firstOrFail();
            abort_if($sr->order_id, 422, 'The customer order was already created.');
            abort_unless($sr->chosen_quote_id, 422, 'Choose a quote first.');
            $sr->load('chosenQuote');

            $lines = $this->invoiceLines($sr);
            $total = round(collect($lines)->sum(fn ($l) => $l['qty'] * $l['price']), 2);

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $sr->customer_contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $total,
                'discount_amount' => 0,
                'notes' => "Sourcing request {$sr->request_number}: {$sr->title}",
                'created_by' => auth()->id(),
            ]);

            foreach ($lines as $l) {
                $order->items()->create([
                    'product_id' => $l['product_id'],
                    'description' => $l['description'],
                    'quantity' => $l['qty'],
                    'unit_price' => $l['price'],
                    'subtotal' => round($l['qty'] * $l['price'], 2),
                ]);
            }

            // goods are shipped in for the customer, not taken from stock
            $order->delivery()->create([
                'company_id' => $company->id, 'method' => 'delivery', 'status' => 'received', 'updated_by' => auth()->id(),
            ]);

            $sr->update(['order_id' => $order->id, 'status' => 'ordered']);

            return $order;
        });

        return back()->with('status', "Customer order {$order->order_number} created.");
    }

    // Raise the purchase order to the chosen supplier.
    public function raisePo(Company $company, string $sourcing)
    {
        $this->guard($company);

        $po = DB::transaction(function () use ($company, $sourcing) {
            $sr = SourcingRequest::where('company_id', $company->id)->whereKey($sourcing)->lockForUpdate()->firstOrFail();
            abort_if($sr->purchase_order_id, 422, 'A purchase order was already raised.');
            abort_unless($sr->chosen_quote_id, 422, 'Choose a quote first.');
            $q = $sr->chosenQuote;

            $po = PurchaseOrder::create([
                'company_id' => $company->id,
                'po_number' => DocumentNumber::purchaseOrder($company->name),
                'supplier_contact_id' => $q->supplier_contact_id,
                'currency' => $q->currency,
                'exchange_rate' => $q->exchange_rate,
                'status' => 'draft',
                'expected_on' => $q->lead_time_days ? now()->addDays($q->lead_time_days)->toDateString() : null,
                'origin_country' => $q->origin_country,
                'reference' => $sr->request_number,
                'created_by' => auth()->id(),
            ]);
            // sourced for a customer, so the line carries no product and is not put into stock on receipt
            $po->items()->create([
                'product_id' => null,
                'description' => $sr->title,
                'quantity' => $sr->quantity,
                'unit_price' => $q->unit_price,
                'received_qty' => 0,
            ]);

            $sr->update(['purchase_order_id' => $po->id]);

            return $po;
        });

        return redirect()->route('company.purchase-orders.show', ['company' => $company->slug, 'po' => $po->id])
            ->with('status', "Purchase order {$po->po_number} raised.");
    }

    // ---- helpers ---------------------------------------------------------

    // What the customer is billed, in naira, per the fee rule.
    private function invoiceLines(SourcingRequest $sr): array
    {
        $q = $sr->chosenQuote;
        if (! $q) {
            return [];
        }
        $qty = (float) $sr->quantity;
        $cost = $q->unitPriceNgn();
        $fee = (float) $sr->fee_value;
        $desc = $sr->title;
        $pid = $sr->product_id;

        switch ($sr->fee_type) {
            case 'markup_on_cost':
                return [['product_id' => $pid, 'description' => $desc, 'qty' => $qty, 'price' => round($cost * (1 + $fee / 100), 2)]];
            case 'fixed':
                return array_values(array_filter([
                    ['product_id' => $pid, 'description' => $desc, 'qty' => $qty, 'price' => $cost],
                    $fee > 0 ? ['product_id' => null, 'description' => 'Sourcing fee', 'qty' => 1, 'price' => round($fee, 2)] : null,
                ]));
            case 'percent_of_goods':
                $f = round($qty * $cost * $fee / 100, 2);

                return array_values(array_filter([
                    ['product_id' => $pid, 'description' => $desc, 'qty' => $qty, 'price' => $cost],
                    $f > 0 ? ['product_id' => null, 'description' => "Sourcing fee ({$fee}% of goods)", 'qty' => 1, 'price' => $f] : null,
                ]));
            default:
                return [['product_id' => $pid, 'description' => $desc, 'qty' => $qty, 'price' => $cost]];
        }
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'trading', 404);
    }

    private function find(Company $company, string $id): SourcingRequest
    {
        return SourcingRequest::where('company_id', $company->id)->whereKey($id)->firstOrFail();
    }

    private function contacts(Company $company, array $types)
    {
        return Contact::where('company_id', $company->id)->whereIn('type', $types)->orderBy('name')->get(['id', 'name', 'type']);
    }

    private function ownContact(Company $company, string $id): void
    {
        if (! Contact::where('company_id', $company->id)->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['contact' => 'That contact does not belong to this company.']);
        }
    }
}
