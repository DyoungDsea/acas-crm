<?php

namespace App\Http\Controllers;

use App\Models\AgentCommission;
use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Agent commissions accrue when a sale is created (Reservations -> Sell)
// with an agent and a rate. Finance approves, then marks them paid; the
// actual payout happens outside the CRM. The order's paid-so-far is shown
// next to each row so finance can see how much has really come in.
class HomesCommissionPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $query = AgentCommission::where('company_id', $company->id)->with(['agent', 'order.contact', 'unit.property']);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('agent')) {
            $query->where('agent_id', $request->input('agent'));
        }

        $rows = $query->latest()->get();

        $byAgent = AgentCommission::where('company_id', $company->id)->where('status', '!=', 'cancelled')
            ->with('agent')->get()->groupBy('agent_id')
            ->map(fn ($set) => [
                'name' => $set->first()->agent->name ?? '—',
                'sales' => $set->count(),
                'owed' => (float) $set->whereIn('status', ['pending', 'approved'])->sum('amount'),
                'paid' => (float) $set->where('status', 'paid')->sum('amount'),
            ])->values();

        return view('company.homes.commissions', [
            'company' => $company,
            'rows' => $rows,
            'byAgent' => $byAgent,
            'agents' => \App\Models\User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['status', 'agent']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function approve(Company $company, AgentCommission $commission)
    {
        $this->own($company, $commission);
        abort_unless($commission->status === 'pending', 422, 'Only a pending commission can be approved.');

        $commission->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);

        return back()->with('status', 'Commission approved.');
    }

    public function pay(Company $company, AgentCommission $commission)
    {
        $this->own($company, $commission);
        abort_unless($commission->status === 'approved', 422, 'Approve the commission before marking it paid.');

        $commission->update(['status' => 'paid', 'paid_at' => now()]);

        return back()->with('status', 'Commission marked as paid.');
    }

    public function cancel(Request $request, Company $company, AgentCommission $commission)
    {
        $this->own($company, $commission);
        abort_if($commission->status === 'paid', 422, 'A paid commission cannot be cancelled.');

        $data = $request->validate(['notes' => ['required', 'string', 'max:500']]);
        $commission->update(['status' => 'cancelled', 'notes' => $data['notes']]);

        return back()->with('status', 'Commission cancelled.');
    }

    // Only a pending commission can have its rate changed.
    public function update(Request $request, Company $company, AgentCommission $commission)
    {
        $this->own($company, $commission);
        abort_unless($commission->status === 'pending', 422, 'Only a pending commission can be changed.');

        $data = $request->validate(['rate_percent' => ['required', 'numeric', 'min:0', 'max:100']]);

        $commission->update([
            'rate_percent' => $data['rate_percent'],
            'amount' => round((float) $commission->base_amount * $data['rate_percent'] / 100, 2),
        ]);

        return back()->with('status', 'Rate updated.');
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'properties', 404);
    }

    private function own(Company $company, AgentCommission $commission): void
    {
        $this->guard($company);
        abort_unless($commission->company_id === $company->id, 404);
    }
}
