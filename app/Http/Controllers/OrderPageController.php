<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AllocatesStock;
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
use App\Support\Access;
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
    use AllocatesStock;

    public function index(Company $company)
    {
        $orders = Order::where('company_id', $company->id)
            ->when(Access::ownOnly(), fn($q) => $q->where('created_by', auth()->id()))
            ->with(['contact', 'items.product', 'payments.receipt', 'delivery', 'instalments'])
            ->latest()
            ->get();

        $products = Product::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'unit_price', 'is_service']);

        // For stock-tracked companies (and pharmacy) tell the form how
        // much of each product is available so staff aren't guessing
        // and hitting the server-side rejection blind. This is a UX
        // hint only — allocateStock() below is what enforces it.
        $tracksStock = $company->type === 'pharmacy' || $company->tracksStock();
        if ($tracksStock) {
            $stockByProduct = $this->availableStockByProduct($company);

            $products = $products->map(function ($product) use ($stockByProduct) {
                // a service has no stock, so it is never shown as "0 left"
                $product->available_qty = $product->is_service ? null : round((float) ($stockByProduct[$product->id] ?? 0), 2);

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
        abort_if(Access::ownOnly() && $order->created_by !== auth()->id(), 404);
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
        abort_if(Access::ownOnly() && $order->created_by !== auth()->id(), 404);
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
            ->sum(fn($item) => round((float) $item['quantity'] * (float) $item['unit_price'], 2)), 2);

        $discount = round((float) ($request->validated('discount_amount') ?? 0), 2);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Discount cannot be more than the order subtotal (' . number_format($subtotal, 2) . ').',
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
            'assigned_to' => auth()->id(),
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
