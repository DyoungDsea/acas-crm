<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Deal;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ServiceJob;
use App\Models\ServiceStatus;
use App\Models\StockLot;
use App\Support\SerialCheck;

// One page for Helion Dynamics (type energy): stock and serials, warranties,
// tickets against their targets, installations, deliveries held up by missing
// serial numbers, and this month's sales.
class HelionDashboardController extends Controller
{
    public function index(Company $company)
    {
        abort_unless($company->type === 'energy', 404);

        $cid = $company->id;
        $today = today();

        // ---- stock and serials ----
        $units = ProductUnit::where('company_id', $cid)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $lotQty = StockLot::where('company_id', $cid)->where('status', 'active')
            ->selectRaw('product_id, SUM(quantity_remaining) as q')->groupBy('product_id')->pluck('q', 'product_id');
        $low = Product::where('company_id', $cid)->where('is_active', true)->whereNotNull('reorder_level')->orderBy('name')->get()
            ->filter(fn ($p) => (float) ($lotQty[$p->id] ?? 0) <= (float) $p->reorder_level)
            ->map(fn ($p) => ['name' => $p->name, 'stock' => (float) ($lotQty[$p->id] ?? 0), 'reorder' => (float) $p->reorder_level])->values();

        $expiring = ProductUnit::where('company_id', $cid)->where('status', 'sold')
            ->whereBetween('warranty_expires_at', [$today->toDateString(), $today->copy()->addDays(60)->toDateString()])
            ->with(['product:id,name', 'contact:id,name'])->orderBy('warranty_expires_at')->limit(15)->get();

        // ---- deliveries held up by missing serials ----
        $blocked = Delivery::where('company_id', $cid)->whereNotIn('status', ['completed', 'cancelled'])
            ->with('order.contact')->latest()->limit(100)->get()
            ->map(fn ($d) => ['delivery' => $d, 'missing' => $d->order ? SerialCheck::missing($d->order) : []])
            ->filter(fn ($r) => $r['missing'])->values();

        // ---- tickets and installations ----
        $closedIds = ServiceStatus::where('company_id', $cid)->where('is_closed', true)->pluck('id');
        $open = ServiceJob::where('company_id', $cid)->whereNotIn('service_status_id', $closedIds)
            ->with(['contact:id,name', 'category:id,name', 'assignee:id,name'])->get();

        $overdue = $open->filter(fn ($j) => $j->target_at ? $j->target_at->lt(now()) : ($j->target_date && $j->target_date->lt($today)));
        $byPriority = $open->groupBy('priority')->map->count();

        $installs = $open->filter(fn ($j) => $j->category && stripos($j->category->name, 'install') !== false)
            ->sortBy(fn ($j) => $j->scheduled_date?->timestamp ?? PHP_INT_MAX)->take(10)->values();

        $closed = ServiceJob::where('company_id', $cid)->whereIn('service_status_id', $closedIds)
            ->whereNotNull('completed_at')->where('completed_at', '>=', now()->subDays(90))->limit(1000)->get(['created_at', 'completed_at']);
        $avgHours = $closed->count() ? round($closed->avg(fn ($j) => $j->created_at->diffInMinutes($j->completed_at, true) / 60), 1) : null;

        // ---- sales ----
        $monthOrders = Order::where('company_id', $cid)->where('status', '!=', 'void')->where('created_at', '>=', now()->startOfMonth());

        return view('company.helion.dashboard', [
            'company' => $company,
            'units' => $units,
            'low' => $low,
            'expiring' => $expiring,
            'blocked' => $blocked,
            'open' => $open,
            'overdue' => $overdue->sortBy(fn ($j) => $j->target_at?->timestamp ?? $j->target_date?->timestamp)->values(),
            'byPriority' => $byPriority,
            'installs' => $installs,
            'avgHours' => $avgHours,
            'monthSales' => (float) (clone $monthOrders)->sum('total_amount'),
            'monthCount' => (clone $monthOrders)->count(),
            'openLeads' => Deal::where('company_id', $cid)->where('status', 'open')->count(),
            'priorities' => ServiceJob::PRIORITIES,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }
}
