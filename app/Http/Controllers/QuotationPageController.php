<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AllocatesStock;
use App\Http\Requests\StoreQuotationRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Access;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Quotations for every company type.
//
//   draft -> submit -> (approved | pending_approval) -> sent -> accepted -> converted
//
// ACAS rules built in:
//  * Sales staff use approved prices; a DISCOUNT needs management
//    approval. A quotation with no discount, or a discount within the
//    company's "allowed without approval" percentage, is approved on
//    submit. Anything larger waits for a company_admin (or super
//    admin), who cannot approve their own quotation unless they are a
//    super admin.
//  * VAT is a rate per quotation (default from Settings), applied only
//    to lines marked taxable. Land and building sales are exempt, so
//    those lines are left unticked.
//  * Expiry is computed from the validity date; an expired quotation
//    cannot be converted.
//
// Converting creates a normal Order (stock is drawn exactly as on the
// Orders page), so payments, receipts, invoice and delivery all work
// unchanged. No destroy: a quotation is a record; reject, decline or
// let it expire.
class QuotationPageController extends Controller
{
    use AllocatesStock;

    public function index(Company $company)
    {
        $quotations = Quotation::where('company_id', $company->id)
            ->when(Access::ownOnly(), fn ($q) => $q->where(fn ($w) => $w->where('created_by', auth()->id())->orWhere('assigned_to', auth()->id())))
            ->with(['contact', 'items.product', 'creator', 'assignee', 'approver', 'order'])
            ->latest()
            ->get();

        $setting = $company->paymentSetting;

        return view('company.quotations.index', [
            'company' => $company,
            'quotations' => $quotations,
            'contacts' => Contact::where('company_id', $company->id)
                ->whereIn('type', ['customer', 'lead'])->orderBy('name')->get(['id', 'name', 'type']),
            'products' => Product::where('company_id', $company->id)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'unit', 'unit_price', 'installation_mode', 'installation_price']),
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'vatRate' => (float) ($setting->vat_rate ?? 0),
            'discountLimit' => (float) ($setting->discount_limit_percent ?? 0),
            'canApprove' => $this->canApprove(),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreQuotationRequest $request, Company $company)
    {
        $this->assertOwnership($request, $company);

        $quotation = DB::transaction(function () use ($request, $company) {
            $quotation = Quotation::create([
                'company_id' => $company->id,
                'quotation_number' => DocumentNumber::quotation($company->name),
                'contact_id' => $request->validated('contact_id'),
                'created_by' => auth()->id(),
                'status' => 'draft',
            ] + $this->fields($request, $company));

            $this->saveItems($quotation, $request->validated('items'));

            return $quotation;
        });

        return $this->back($company, "Quotation {$quotation->quotation_number} saved as a draft.");
    }

    public function update(StoreQuotationRequest $request, Company $company, Quotation $quotation)
    {
        $this->own($company, $quotation);
        abort_unless($quotation->isEditable(), 422, 'Only a draft or rejected quotation can be edited.');
        $this->assertOwnership($request, $company);

        DB::transaction(function () use ($request, $company, $quotation) {
            $quotation->update([
                'contact_id' => $request->validated('contact_id'),
                // an edited quotation goes back to draft and must be re-submitted
                'status' => 'draft',
                'needs_approval' => false,
                'approval_note' => null,
            ] + $this->fields($request, $company));

            $quotation->items()->delete();
            $this->saveItems($quotation, $request->validated('items'));
        });

        return $this->back($company, "Quotation {$quotation->quotation_number} updated.");
    }

    public function submit(Company $company, Quotation $quotation)
    {
        $this->own($company, $quotation);
        abort_unless($quotation->status === 'draft', 422, 'Only a draft can be submitted.');

        $limit = (float) ($company->paymentSetting->discount_limit_percent ?? 0);
        $subtotal = (float) $quotation->subtotal;
        $discountPercent = $subtotal > 0 ? ((float) $quotation->discount_amount / $subtotal) * 100 : 0;
        $needs = (float) $quotation->discount_amount > 0 && $discountPercent > $limit + 0.00001;

        $quotation->forceFill([
            'status' => $needs ? 'pending_approval' : 'approved',
            'needs_approval' => $needs,
            'submitted_at' => now(),
            'approved_at' => $needs ? null : now(),
        ])->save();

        return $this->back($company, $needs
            ? "Quotation {$quotation->quotation_number} is waiting for management approval (discount over the limit)."
            : "Quotation {$quotation->quotation_number} approved.");
    }

    public function approve(Company $company, Quotation $quotation)
    {
        $this->own($company, $quotation);
        abort_unless($this->canApprove(), 403, 'Only management can approve a quotation.');
        abort_unless($quotation->status === 'pending_approval', 422, 'This quotation is not waiting for approval.');
        abort_if(
            $quotation->created_by === auth()->id() && ! auth()->user()->is_super_admin,
            403,
            'You cannot approve your own quotation. Ask another manager.'
        );

        $quotation->forceFill([
            'status' => 'approved',
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ])->save();

        return $this->back($company, "Quotation {$quotation->quotation_number} approved.");
    }

    public function reject(Request $request, Company $company, Quotation $quotation)
    {
        $this->own($company, $quotation);
        abort_unless($this->canApprove(), 403, 'Only management can reject a quotation.');
        abort_unless($quotation->status === 'pending_approval', 422, 'This quotation is not waiting for approval.');

        $data = $request->validate(['approval_note' => ['required', 'string', 'max:1000']]);

        $quotation->forceFill([
            'status' => 'rejected',
            'approval_note' => $data['approval_note'],
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ])->save();

        return $this->back($company, "Quotation {$quotation->quotation_number} rejected. The creator can edit and resubmit it.");
    }

    public function send(Company $company, Quotation $quotation)
    {
        return $this->move($company, $quotation, ['approved'], 'sent', 'marked as sent to the customer');
    }

    public function accept(Company $company, Quotation $quotation)
    {
        return $this->move($company, $quotation, ['approved', 'sent'], 'accepted', 'accepted by the customer');
    }

    public function decline(Company $company, Quotation $quotation)
    {
        return $this->move($company, $quotation, ['approved', 'sent', 'accepted'], 'declined', 'declined by the customer');
    }

    public function convert(Request $request, Company $company, Quotation $quotation)
    {
        $this->own($company, $quotation);
        abort_unless($quotation->status === 'accepted', 422, 'Only an accepted quotation can be converted to an order.');
        abort_if($quotation->isExpired(), 422, 'This quotation has expired. Create a new one.');

        $data = $request->validate([
            'delivery_method' => ['required', 'in:delivery,collection,none'],
            'due_date' => ['nullable', 'date'],
        ]);

        $order = DB::transaction(function () use ($company, $quotation, $data) {
            $quotation = Quotation::lockForUpdate()->with('items')->find($quotation->id);
            if ($quotation->status !== 'accepted') {
                throw ValidationException::withMessages(['status' => 'This quotation was already converted.']);
            }

            $days = $company->paymentSetting->default_due_days ?? null;

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $quotation->contact_id,
                'quotation_id' => $quotation->id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $quotation->total_amount,
                'discount_amount' => $quotation->discount_amount,
                'tax_amount' => $quotation->tax_amount,
                'due_date' => $data['due_date'] ?? ($days ? now()->addDays($days)->toDateString() : null),
                'notes' => $quotation->notes,
                'created_by' => auth()->id(),
            ]);

            foreach ($quotation->items as $line) {
                $item = $order->items()->create([
                    'product_id' => $line->product_id,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'subtotal' => $line->subtotal,
                ]);
                // throws (and rolls everything back) if stock is short
                $this->allocateStock($item, $company);
            }

            if ($data['delivery_method'] !== 'none') {
                $order->delivery()->create([
                    'company_id' => $company->id,
                    'method' => $data['delivery_method'],
                    'status' => 'received',
                    'updated_by' => auth()->id(),
                ]);
            }

            $quotation->forceFill(['status' => 'converted', 'order_id' => $order->id])->save();

            return $order;
        });

        return redirect()->route('company.orders.index', ['company' => $company->slug])
            ->with('status', "Order {$order->order_number} created from quotation {$quotation->quotation_number}.");
    }

    // ---- helpers ----------------------------------------------------------

    private function move(Company $company, Quotation $quotation, array $from, string $to, string $words)
    {
        $this->own($company, $quotation);
        abort_unless(in_array($quotation->status, $from, true), 422, 'That is not possible at the quotation\'s current stage.');

        $quotation->forceFill(['status' => $to])->save();

        return $this->back($company, "Quotation {$quotation->quotation_number} {$words}.");
    }

    private function canApprove(): bool
    {
        return (bool) auth()->user()->can('quotations.approve');
    }

    private function own(Company $company, Quotation $quotation): void
    {
        abort_unless($quotation->company_id === $company->id, 404);
        // a Sales Representative only reaches their own quotations
        abort_if(
            Access::ownOnly() && $quotation->created_by !== auth()->id() && $quotation->assigned_to !== auth()->id(),
            404
        );
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.quotations.index', ['company' => $company->slug])->with('status', $message);
    }

    // The request's bare exists: rules don't check ownership.
    private function assertOwnership(StoreQuotationRequest $request, Company $company): void
    {
        $contactOk = Contact::where('id', $request->validated('contact_id'))->where('company_id', $company->id)->exists();

        $productIds = collect($request->validated('items'))->pluck('product_id')->filter()->unique();
        $productsOk = $productIds->isEmpty()
            || Product::where('company_id', $company->id)->whereIn('id', $productIds)->count() === $productIds->count();

        $staffId = $request->validated('assigned_to');
        $staffOk = ! $staffId || User::where('id', $staffId)->where('company_id', $company->id)->exists();

        abort_unless($contactOk && $productsOk && $staffOk, 422, 'Customer, product or staff member does not belong to this company.');
    }

    // Totals, computed server-side from the lines (never trusted from
    // the browser). Discount is shared across lines pro rata, so the
    // VAT base shrinks with it.
    private function fields(StoreQuotationRequest $request, Company $company): array
    {
        $lines = collect($request->validated('items'))->map(function ($i) {
            $sub = round((float) $i['quantity'] * (float) $i['unit_price'], 2);

            return ['sub' => $sub, 'taxable' => (bool) ($i['taxable'] ?? false)];
        });

        $subtotal = round($lines->sum('sub'), 2);
        $discount = round((float) ($request->validated('discount_amount') ?? 0), 2);

        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount_amount' => 'Discount cannot be more than the subtotal ('.number_format($subtotal, 2).').',
            ]);
        }

        $rate = (float) ($request->validated('tax_rate') ?? ($company->paymentSetting->vat_rate ?? 0));
        $taxableSub = $lines->where('taxable', true)->sum('sub');
        $factor = $subtotal > 0 ? ($subtotal - $discount) / $subtotal : 1;
        $tax = round($taxableSub * $factor * $rate / 100, 2);

        return [
            'title' => $request->validated('title'),
            'valid_until' => $request->validated('valid_until'),
            'assigned_to' => $request->validated('assigned_to'),
            'notes' => $request->validated('notes'),
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_rate' => $rate,
            'tax_amount' => $tax,
            'total_amount' => round($subtotal - $discount + $tax, 2),
        ];
    }

    private function saveItems(Quotation $quotation, array $items): void
    {
        foreach ($items as $i) {
            $qty = round((float) $i['quantity'], 2);
            $price = round((float) $i['unit_price'], 2);
            $quotation->items()->create([
                'product_id' => $i['product_id'] ?? null,
                'description' => $i['description'],
                'quantity' => $qty,
                'unit_price' => $price,
                'taxable' => (bool) ($i['taxable'] ?? false),
                'subtotal' => round($qty * $price, 2),
            ]);
        }
    }
}
