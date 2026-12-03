<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Order;
use Illuminate\Http\Request;

// Group overview for a parent company (ACAS Farms LTD): one row per
// unit with this month's sales, what's been paid and what's still
// owed. Reached only through the parent's own URL, which the tenant
// middleware limits to super admins and the parent's company_admin.
class GroupPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        abort_unless($request->user()->is_super_admin || $request->user()->hasRole('company_admin'), 403);

        $units = $company->children()->orderBy('name')->get();

        $from = now()->startOfMonth();
        $rows = $units->map(function ($unit) use ($from) {
            $orders = Order::withoutGlobalScopes()
                ->where('company_id', $unit->id)
                ->where('status', '!=', 'void')
                ->where('created_at', '>=', $from)
                ->get();

            $sales = (float) $orders->sum('total_amount');
            $paid = (float) \App\Models\Payment::withoutGlobalScopes()
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereDoesntHave('receipt', fn($q) => $q->whereNotNull('voided_at'))
                ->sum('amount');

            return ['unit' => $unit, 'orders' => $orders->count(), 'sales' => $sales, 'paid' => $paid, 'owed' => max(0, $sales - $paid)];
        });

        return view('company.group.index', [
            'company' => $company,
            'rows' => $rows,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }
}
