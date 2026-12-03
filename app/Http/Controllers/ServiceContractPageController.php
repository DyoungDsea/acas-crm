<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Product;
use App\Models\ServiceContract;
use App\Support\ContractBilling;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

// Recurring services and fixed-term contracts. Each billing period becomes
// an ordinary Order (see App\Support\ContractBilling), so payments, receipts
// and instalments work on it as usual.
class ServiceContractPageController extends Controller
{
    private const TYPES = ['pharmacy', 'agric_services', 'energy', 'automotive'];

    public function index(Company $company)
    {
        $this->guard($company);

        $contracts = ServiceContract::where('company_id', $company->id)
            ->with(['contact', 'product', 'invoices.order'])
            ->orderByRaw("case status when 'active' then 1 when 'paused' then 2 else 3 end")
            ->orderBy('next_billing_date')
            ->get();

        $active = $contracts->where('status', 'active');
        $due = $active->filter(fn ($c) => $c->isDue());

        $cards = [
            'active' => $active->count(),
            'due' => $due->count(),
            'due_amount' => (float) $due->sum('amount'),
            'next30' => (float) $active->filter(fn ($c) => $c->next_billing_date && $c->next_billing_date->between(today(), today()->addDays(30)))->sum('amount'),
        ];

        return view('company.pharma.contracts', [
            'company' => $company,
            'contracts' => $contracts,
            'cards' => $cards,
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'services' => Product::where('company_id', $company->id)->where('is_active', true)->where('is_service', true)
                ->orderBy('name')->get(['id', 'name', 'unit_price', 'service_kind']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $data = $this->validated($request, $company);

        $contract = ServiceContract::create($data + [
            'company_id' => $company->id,
            'next_billing_date' => $data['start_date'], // first invoice on the start date
            'created_by' => Auth::id(),
        ]);

        return back()->with('status', "Contract \"{$contract->title}\" created. First invoice is due " . Carbon::parse($data['start_date'])->format('d M Y') . '.');
    }

    public function update(Request $request, Company $company, ServiceContract $contract)
    {
        $this->own($company, $contract);

        $data = $this->validated($request, $company);

        // the start date and customer are fixed once an invoice exists
        if ($contract->billed_count > 0) {
            unset($data['start_date'], $data['contact_id']);
        } else {
            $data['next_billing_date'] = $data['start_date'];
        }

        $contract->update($data);

        return back()->with('status', 'Contract updated. Changes apply to the next invoice.');
    }

    public function bill(Company $company, ServiceContract $contract)
    {
        $this->own($company, $contract);

        $order = ContractBilling::bill($contract);

        return back()->with('status', "Invoice {$order->order_number} created for {$contract->title}. Record payments on Payments.");
    }

    public function billDue(Company $company)
    {
        $this->guard($company);

        $due = ServiceContract::where('company_id', $company->id)->where('status', 'active')
            ->whereNotNull('next_billing_date')->whereDate('next_billing_date', '<=', today())->get();

        $n = ContractBilling::billAllDue($due);

        return back()->with('status', $n ? "{$n} invoice(s) created." : 'Nothing was due.');
    }

    public function status(Request $request, Company $company, ServiceContract $contract)
    {
        $this->own($company, $contract);

        $data = $request->validate(['status' => ['required', Rule::in(['active', 'paused', 'ended'])]]);

        // an ended contract stays ended: create a new one instead
        abort_if($contract->status === 'ended', 422, 'This contract has ended. Create a new one.');

        $update = ['status' => $data['status']];
        if ($data['status'] === 'ended') {
            $update['next_billing_date'] = null;
        }
        $contract->update($update);

        return back()->with('status', 'Contract ' . $data['status'] . '.');
    }

    private function validated(Request $request, Company $company): array
    {
        $data = $request->validate([
            'contact_id' => ['required', 'string', Rule::exists('contacts', 'id')->where('company_id', $company->id)],
            'product_id' => ['nullable', 'string', Rule::exists('products', 'id')->where('company_id', $company->id)->where('is_service', true)],
            'title' => ['required', 'string', 'max:255'],
            'contract_type' => ['required', Rule::in(array_keys(ServiceContract::TYPES))],
            'amount' => ['required', 'numeric', 'gt:0'],
            'frequency' => ['required', Rule::in(array_keys(ServiceContract::FREQUENCIES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['auto_bill'] = $request->boolean('auto_bill');

        if ($data['contract_type'] === 'contract' && empty($data['end_date'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_date' => 'A fixed-term contract needs an end date.']);
        }

        return $data;
    }

    private function guard(Company $company): void
    {
        abort_unless(in_array($company->type, self::TYPES, true), 404);
    }

    private function own(Company $company, ServiceContract $contract): void
    {
        $this->guard($company);
        abort_unless($contract->company_id === $company->id, 404);
    }
}
