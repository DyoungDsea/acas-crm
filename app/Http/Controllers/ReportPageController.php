<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\StockLot;
use Illuminate\Http\Request;

// Sales, customer, product, payment and delivery reports for one
// company — or, for a group parent (ACAS Farms LTD), the whole group
// with a per-unit breakdown (?scope=group).
//
// Everything is worked out from orders, active payments and delivery
// rows in the chosen date range. Void (cancelled) orders are
// excluded from every sales figure. Profit uses the unit cost of the
// stock lots each order line actually drew from; a line with no
// recorded cost counts as zero cost, so profit is only meaningful for
// products whose stock was entered with a unit cost.
class ReportPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $user = $request->user();
        $groupMode = $request->query('scope') === 'group' && $company->isGroup();

        // Only a super admin or the parent's own company_admin may see
        // the consolidated view (the tenant middleware already admits
        // exactly those people to the parent's URL space).
        abort_if($groupMode && ! ($user->is_super_admin || $user->hasRole('company_admin')), 403);

        $companyIds = $groupMode
            ? $company->children()->pluck('id')->push($company->id)->all()
            : [$company->id];

        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now();
        $period = in_array($request->query('period'), ['day', 'week', 'month'], true) ? $request->query('period') : 'day';

        // withoutGlobalScopes: the ids above were derived server-side
        // from an already-authorised company, so the scope would only
        // get in the way of the consolidated view.
        $orders = Order::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->where('status', '!=', 'void')
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['contact', 'company', 'delivery', 'items.product', 'items.stockLotAllocations.stockLot'])
            ->get();

        $paidByOrder = \App\Models\Payment::withoutGlobalScopes()
            ->whereIn('order_id', $orders->pluck('id'))
            ->whereDoesntHave('receipt', fn ($q) => $q->whereNotNull('voided_at'))
            ->selectRaw('order_id, SUM(amount) as total')
            ->groupBy('order_id')
            ->pluck('total', 'order_id');

        $paid = fn ($o) => (float) ($paidByOrder[$o->id] ?? 0);

        // --- sales over time ---
        $fmt = ['day' => 'd M Y', 'week' => 'o-\WW', 'month' => 'M Y'][$period];
        $salesOverTime = $orders->groupBy(fn ($o) => $o->created_at->format($fmt))
            ->map(fn ($g) => ['orders' => $g->count(), 'total' => $g->sum('total_amount')]);

        // --- sales by product / unit / customer / location ---
        $lines = $orders->flatMap(fn ($o) => $o->items->map(fn ($i) => ['order' => $o, 'item' => $i]));

        $byProduct = $lines->groupBy(fn ($l) => $l['item']->description)->map(function ($g) {
            $qty = $g->sum(fn ($l) => (float) $l['item']->quantity);
            $revenue = $g->sum(fn ($l) => (float) $l['item']->subtotal);
            $cost = $g->sum(fn ($l) => $l['item']->stockLotAllocations->sum(
                fn ($a) => (float) $a->quantity * (float) ($a->stockLot->unit_cost ?? 0)
            ));

            return [
                'unit' => $g->first()['item']->product?->unit,
                'qty' => $qty, 'revenue' => $revenue, 'cost' => $cost, 'profit' => $revenue - $cost,
            ];
        });

        $byCustomer = $orders->groupBy(fn ($o) => $o->contact?->name ?? '—')->map(fn ($g) => [
            'orders' => $g->count(),
            'total' => $g->sum('total_amount'),
            'paid' => $g->sum($paid),
            'outstanding' => $g->sum(fn ($o) => max(0, (float) $o->total_amount - $paid($o))),
        ]);

        $byLocation = $orders->groupBy(fn ($o) => $o->delivery?->location ?: ($o->contact?->location ?: 'Unspecified'))
            ->map(fn ($g) => ['orders' => $g->count(), 'total' => $g->sum('total_amount')]);

        $byUnit = $groupMode
            ? $orders->groupBy(fn ($o) => $o->company->name)->map(fn ($g) => [
                'orders' => $g->count(), 'total' => $g->sum('total_amount'), 'paid' => $g->sum($paid),
            ])
            : collect();

        // --- payments ---
        $totalSales = (float) $orders->sum('total_amount');
        $totalPaid = (float) $orders->sum($paid);
        $overdue = $orders->filter(fn ($o) => $o->due_date && $o->due_date->lt(now()->startOfDay())
            && (float) $o->total_amount - $paid($o) > 0.009)
            ->map(fn ($o) => [
                'number' => $o->order_number, 'customer' => $o->contact?->name, 'due' => $o->due_date,
                'balance' => (float) $o->total_amount - $paid($o),
            ])->values();

        // --- deliveries ---
        $deliveries = Delivery::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get();
        $deliveriesByStatus = $deliveries->groupBy('status')->map->count();
        $deliveriesByLocation = $deliveries->groupBy(fn ($d) => $d->location ?: 'Unspecified')->map->count();

        // --- expenses and profit ---
        // Revenue is net of VAT (VAT is collected for the tax authority,
        // not earned). Cost of goods comes from stock-lot unit costs;
        // other costs come from the Expenses page. Voided expenses and
        // cancelled orders are excluded.
        $revenue = (float) $orders->sum(fn ($o) => (float) $o->total_amount - (float) $o->tax_amount);
        $costOfGoods = (float) $byProduct->sum('cost');
        $grossProfit = $revenue - $costOfGoods;

        $expenseRows = \App\Models\Expense::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->whereNull('voided_at')
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->get();
        $totalExpenses = (float) $expenseRows->sum('amount');
        $expensesByCategory = $expenseRows->groupBy('category')->map(fn ($g) => ['count' => $g->count(), 'total' => (float) $g->sum('amount')])->sortByDesc('total');
        $netProfit = $grossProfit - $totalExpenses;

        $profitByUnit = $groupMode
            ? $orders->groupBy(fn ($o) => $o->company->name)->map(function ($g, $name) use ($expenseRows) {
                $companyId = $g->first()->company_id;
                $rev = (float) $g->sum(fn ($o) => (float) $o->total_amount - (float) $o->tax_amount);
                $cogs = (float) $g->sum(fn ($o) => $o->items->sum(fn ($i) => $i->stockLotAllocations->sum(
                    fn ($a) => (float) $a->quantity * (float) ($a->stockLot->unit_cost ?? 0)
                )));
                $exp = (float) $expenseRows->where('company_id', $companyId)->sum('amount');

                return ['revenue' => $rev, 'cogs' => $cogs, 'expenses' => $exp, 'net' => $rev - $cogs - $exp];
            })
            : collect();

        // --- stock on hand ---
        $stock = StockLot::withoutGlobalScopes()
            ->whereIn('company_id', $companyIds)
            ->where('status', 'active')
            ->with('product')
            ->get()
            ->groupBy('product_id')
            ->map(fn ($g) => [
                'name' => $g->first()->product?->name,
                'unit' => $g->first()->product?->unit,
                'qty' => $g->sum(fn ($l) => (float) $l->quantity_remaining),
                'value' => $g->sum(fn ($l) => (float) $l->quantity_remaining * (float) ($l->unit_cost ?? 0)),
            ]);

        return view('company.reports.index', [
            'company' => $company,
            'groupMode' => $groupMode,
            'from' => $from, 'to' => $to, 'period' => $period,
            'salesOverTime' => $salesOverTime,
            'byProduct' => $byProduct->sortByDesc('qty'),
            'byCustomer' => $byCustomer->sortByDesc('total'),
            'byLocation' => $byLocation->sortByDesc('total'),
            'byUnit' => $byUnit,
            'totalSales' => $totalSales,
            'totalPaid' => $totalPaid,
            'totalOutstanding' => max(0, $totalSales - $totalPaid),
            'orderCount' => $orders->count(),
            'overdue' => $overdue,
            'deliveriesByStatus' => $deliveriesByStatus,
            'deliveriesByLocation' => $deliveriesByLocation,
            'stock' => $stock,
            'revenue' => $revenue, 'costOfGoods' => $costOfGoods, 'grossProfit' => $grossProfit,
            'totalExpenses' => $totalExpenses, 'netProfit' => $netProfit,
            'expensesByCategory' => $expensesByCategory, 'profitByUnit' => $profitByUnit,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }
}
