<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\Order;
use Illuminate\Http\Request;

// Money going out. Any staff member can record an expense; only
// management (company_admin / super admin) can void one, and voiding
// needs a reason. Nothing is ever deleted, and a voided expense stops
// counting toward profit but stays visible.
//
// An expense may be linked to an order, which is how a job or sale can
// be costed (for example fuel for a delivery, or labour on a repair).
// Costs of goods bought for resale are NOT entered here: those come
// from the unit cost on stock lots, so entering them twice would
// double count.
class ExpensePageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now();

        $expenses = Expense::where('company_id', $company->id)
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->with(['payee', 'order', 'creator'])
            ->orderByDesc('expense_date')->latest()
            ->get();

        $categories = collect(Expense::DEFAULT_CATEGORIES)
            ->merge(Expense::where('company_id', $company->id)->distinct()->pluck('category'))
            ->unique()->sort()->values();

        return view('company.expenses.index', [
            'company' => $company,
            'expenses' => $expenses,
            'from' => $from, 'to' => $to,
            'total' => (float) $expenses->whereNull('voided_at')->sum('amount'),
            'categories' => $categories,
            'payees' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'orders' => Order::where('company_id', $company->id)->where('status', '!=', 'void')
                ->latest()->limit(200)->get(['id', 'order_number']),
            'canVoid' => $this->canVoid(),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreExpenseRequest $request, Company $company)
    {
        $this->assertOwnership($request, $company);

        $expense = Expense::create($request->validated() + [
            'company_id' => $company->id,
            'created_by' => auth()->id(),
        ]);

        return $this->back($company, "Expense of ".number_format((float) $expense->amount, 2)." recorded.");
    }

    public function update(StoreExpenseRequest $request, Company $company, Expense $expense)
    {
        abort_unless($expense->company_id === $company->id, 404);
        abort_if($expense->isVoided(), 422, 'A voided expense cannot be edited.');
        $this->assertOwnership($request, $company);

        $expense->update($request->validated());

        return $this->back($company, 'Expense updated.');
    }

    public function void(Request $request, Company $company, Expense $expense)
    {
        abort_unless($expense->company_id === $company->id, 404);
        abort_unless($this->canVoid(), 403, 'Only management can void an expense.');
        abort_if($expense->isVoided(), 422, 'This expense is already voided.');

        $data = $request->validate(['void_reason' => ['required', 'string', 'max:255']]);

        $expense->forceFill([
            'voided_at' => now(),
            'voided_by' => auth()->id(),
            'void_reason' => $data['void_reason'],
        ])->save();

        return $this->back($company, 'Expense voided.');
    }

    private function canVoid(): bool
    {
        return (bool) auth()->user()->can('expenses.void');
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.expenses.index', ['company' => $company->slug])->with('status', $message);
    }

    // The request's bare exists: rules don't check ownership.
    private function assertOwnership(StoreExpenseRequest $request, Company $company): void
    {
        $payee = $request->validated('payee_contact_id');
        $order = $request->validated('order_id');

        $ok = (! $payee || Contact::where('id', $payee)->where('company_id', $company->id)->exists())
            && (! $order || Order::where('id', $order)->where('company_id', $company->id)->exists());

        abort_unless($ok, 422, 'Payee or order does not belong to this company.');
    }
}
