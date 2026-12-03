<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderInstalment;
use App\Models\PaymentPlan;
use App\Support\Access;
use App\Support\InstalmentPlanner;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Instalment schedules on orders (Homes, Helion, Kezong).
// The schedule must add up to the order total. Payments are recorded as
// usual on the order; this screen only says which instalments they cover
// and which are late. Changing an existing schedule needs a reason and is
// recorded on the order's history and in the audit log.
class InstalmentPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $view = $request->query('view', 'late');

        $orders = Order::where('company_id', $company->id)
            ->where('status', '!=', 'void')
            ->whereHas('instalments')
            ->when(Access::ownOnly(), fn ($q) => $q->where('created_by', auth()->id()))
            ->with(['contact', 'instalments'])
            ->withSum('activePayments as paid_sum', 'amount')
            ->get();

        $rows = collect();
        foreach ($orders as $order) {
            foreach ($order->instalmentRows((float) $order->paid_sum) as $r) {
                $r->order = $order;
                $rows->push($r);
            }
        }

        $open = $rows->where('outstanding', '>', 0);
        $weekEnd = now()->addDays(7)->endOfDay();
        $week = $open->filter(fn ($r) => ! $r->late && $r->instalment->due_date->lte($weekEnd));

        $shown = match ($view) {
            'late' => $open->where('late', true),
            'week' => $week,
            'upcoming' => $open->where('late', false),
            default => $rows,
        };

        return view('company.instalments.index', [
            'company' => $company,
            'rows' => $shown->sortBy(fn ($r) => $r->instalment->due_date)->values(),
            'view' => $view,
            'cards' => [
                'outstanding' => (float) $open->sum('outstanding'),
                'late_amount' => (float) $open->where('late', true)->sum('outstanding'),
                'late_customers' => $open->where('late', true)->pluck('order.contact_id')->unique()->count(),
                'week_amount' => (float) $week->sum('outstanding'),
            ],
            'plans' => PaymentPlan::where('company_id', $company->id)->orderBy('name')->get(),
            'orders' => Order::where('company_id', $company->id)->where('status', '!=', 'void')
                ->when(Access::ownOnly(), fn ($q) => $q->where('created_by', auth()->id()))
                ->with('contact:id,name')->withCount('instalments')->latest()->limit(300)->get()
                ->map(fn ($o) => ['id' => $o->id, 'label' => $o->order_number.' · '.$o->contact?->name.' · '.formatNaira($o->total_amount),
                    'has' => $o->instalments_count > 0, 'total' => (float) $o->total_amount]),
            'canSetup' => $this->canSetup(),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    // Rows generated from a plan, for the modal to show and let staff adjust.
    public function preview(Request $request, Company $company)
    {
        $data = $request->validate([
            'order_id' => ['required', 'string'],
            'plan_id' => ['required', 'string'],
            'start_date' => ['required', 'date'],
        ]);
        $order = $this->order($company, $data['order_id']);
        $plan = PaymentPlan::where('company_id', $company->id)->findOrFail($data['plan_id']);

        return response()->json([
            'total' => (float) $order->total_amount,
            'rows' => InstalmentPlanner::generate((float) $order->total_amount, $plan, Carbon::parse($data['start_date'])),
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $data = $request->validate([
            'order_id' => ['required', 'string'],
            'rows' => ['required', 'array', 'min:1', 'max:60'],
            'rows.*.label' => ['required', 'string', 'max:80'],
            'rows.*.due_date' => ['required', 'date'],
            'rows.*.amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $this->order($company, $data['order_id']);
        $total = round((float) $order->total_amount, 2);
        $sum = round(collect($data['rows'])->sum(fn ($r) => (float) $r['amount']), 2);

        if (abs($sum - $total) > 0.009) {
            throw ValidationException::withMessages([
                'rows' => 'The instalments add up to '.formatNaira($sum, 2).' but the order total is '.formatNaira($total, 2).'.',
            ]);
        }

        $changing = $order->instalments()->exists();
        if ($changing && empty($data['reason'])) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for changing an existing schedule.']);
        }

        DB::transaction(function () use ($order, $company, $data, $changing) {
            // delete one by one so each removal reaches the audit log
            $order->instalments()->get()->each->delete();

            foreach (collect($data['rows'])->sortBy('due_date')->values() as $i => $r) {
                (new OrderInstalment)->forceFill([
                    'company_id' => $company->id,
                    'order_id' => $order->id,
                    'sequence' => $i + 1,
                    'label' => $r['label'],
                    'due_date' => $r['due_date'],
                    'amount' => round((float) $r['amount'], 2),
                ])->save();
            }

            (new Activity)->forceFill([
                'company_id' => $company->id,
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'type' => 'note',
                'description' => ($changing ? 'Instalment schedule changed: '.$data['reason'] : 'Instalment schedule set')
                    .' ('.count($data['rows']).' payments).',
                'user_id' => auth()->id(),
                'occurred_at' => now(),
            ])->save();
        });

        return $this->back($company, "Schedule saved for {$order->order_number}.");
    }

    public function storePlan(Request $request, Company $company)
    {
        abort_unless($this->canSetup(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('payment_plans')->where('company_id', $company->id)],
            'deposit_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'instalments' => ['required', 'integer', 'min:1', 'max:60'],
            'interval_months' => ['required', 'integer', 'min:1', 'max:12'],
        ]);
        PaymentPlan::create([...$data, 'company_id' => $company->id]);

        return $this->back($company, 'Plan added.');
    }

    public function updatePlan(Request $request, Company $company, PaymentPlan $plan)
    {
        abort_unless($this->canSetup(), 403);
        abort_unless($plan->company_id === $company->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('payment_plans')->where('company_id', $company->id)->ignore($plan->id)],
            'deposit_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'instalments' => ['required', 'integer', 'min:1', 'max:60'],
            'interval_months' => ['required', 'integer', 'min:1', 'max:12'],
        ]);
        // existing schedules were already generated, so editing a plan never changes them
        $plan->update([...$data, 'is_active' => $request->boolean('is_active')]);

        return $this->back($company, 'Plan saved.');
    }

    private function order(Company $company, string $id): Order
    {
        $order = Order::where('company_id', $company->id)->findOrFail($id);
        abort_if($order->status === 'void', 422, 'This order was cancelled.');
        abort_if(Access::ownOnly() && $order->created_by !== auth()->id(), 404);

        return $order;
    }

    private function canSetup(): bool
    {
        $u = auth()->user();

        return $u->is_super_admin || $u->hasAnyRole(['company_admin', 'management']);
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.instalments.index', ['company' => $company->slug])->with('status', $message);
    }
}
