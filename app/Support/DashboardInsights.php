<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Expense;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Numbers for the company dashboard. Everything is scoped to one company and written as
// a few grouped queries rather than a query per row.
class DashboardInsights
{
    public static function build(Company $company): array
    {
        $id = $company->id;
        $start = now()->startOfMonth();
        $prevStart = now()->subMonthNoOverflow()->startOfMonth();

        $sales = fn ($from, $to) => (float) DB::table('orders')->where('company_id', $id)->where('status', '!=', 'void')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('total_amount');
        $collected = fn ($from, $to) => self::collected($id, $from, $to);
        $spent = fn ($from, $to) => self::spent($id, $from, $to);

        $out = [
            'month' => [
                'sales' => $sales($start, now()->addDay()->startOfDay()),
                'sales_prev' => $sales($prevStart, $start),
                'collected' => $collected($start, now()->addDay()->startOfDay()),
                'collected_prev' => $collected($prevStart, $start),
                'spent' => $spent($start, now()->addDay()->startOfDay()),
                'spent_prev' => $spent($prevStart, $start),
            ],
            'series' => [],
            'topCustomers' => self::topCustomers($id),
            'topProducts' => self::topProducts($id),
            'panels' => [],
        ];

        for ($i = 5; $i >= 0; $i--) {
            $a = now()->subMonthsNoOverflow($i)->startOfMonth();
            $b = $a->copy()->addMonthNoOverflow();
            $out['series'][] = ['label' => $a->format('M'), 'sales' => $sales($a, $b), 'collected' => $collected($a, $b), 'spent' => $spent($a, $b)];
        }

        if (class_exists(ReminderData::class)) {
            $late = ReminderData::payments($id)->where('state', 'late');
            $out['late'] = ['count' => $late->count(), 'amount' => (float) $late->sum('balance')];
        }

        $out['panels'] = self::panels($company);

        return $out;
    }

    // Money received in the period, net of refunds, ignoring payments whose receipt was voided.
    private static function collected(string $companyId, $from, $to): float
    {
        $paid = (float) DB::table('payments')->join('orders', 'orders.id', '=', 'payments.order_id')
            ->leftJoin('receipts', 'receipts.payment_id', '=', 'payments.id')
            ->where('orders.company_id', $companyId)->whereNull('receipts.voided_at')
            ->where('payments.received_at', '>=', $from)->where('payments.received_at', '<', $to)->sum('payments.amount');

        $refunds = Schema::hasTable('credit_notes')
            ? (float) DB::table('credit_notes')->where('company_id', $companyId)->where('credit_date', '>=', $from)->where('credit_date', '<', $to)->sum('refund_amount')
            : 0.0;

        return round($paid - $refunds, 2);
    }

    private static function spent(string $companyId, $from, $to): float
    {
        return (float) Expense::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('voided_at')
            ->where('expense_date', '>=', $from)->where('expense_date', '<', $to)->sum('amount');
    }

    private static function topCustomers(string $companyId)
    {
        return DB::table('orders')->join('contacts', 'contacts.id', '=', 'orders.contact_id')
            ->where('orders.company_id', $companyId)->where('orders.status', '!=', 'void')
            ->where('orders.created_at', '>=', now()->subYear())
            ->groupBy('contacts.id', 'contacts.name')
            ->selectRaw('contacts.name, SUM(orders.total_amount) as total, COUNT(*) as orders')
            ->orderByDesc('total')->limit(5)->get();
    }

    private static function topProducts(string $companyId)
    {
        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.company_id', $companyId)->where('orders.status', '!=', 'void')
            ->where('orders.created_at', '>=', now()->subYear())
            ->groupBy('order_items.description')
            ->selectRaw('order_items.description as name, SUM(order_items.subtotal) as total, SUM(order_items.quantity) as qty')
            ->orderByDesc('total')->limit(5)->get();
    }

    // Small business-specific panels: [title, link-route|null, [[label, value, tone]]]
    private static function panels(Company $company): array
    {
        $id = $company->id;
        $t = $company->type;
        $p = [];
        $n = fn ($v) => number_format((float) $v);

        if ($company->tracksStock() && Schema::hasTable('stock_lots')) {
            $value = (float) DB::table('stock_lots')->where('company_id', $id)->where('status', 'active')->selectRaw('SUM(quantity_remaining * COALESCE(unit_cost,0)) as v')->value('v');
            $low = DB::table('stock_lots')->join('products', 'products.id', '=', 'stock_lots.product_id')
                ->where('stock_lots.company_id', $id)->where('stock_lots.status', 'active')
                ->groupBy('products.id', 'products.name')->havingRaw('SUM(stock_lots.quantity_remaining) <= 10')
                ->selectRaw('products.name, SUM(stock_lots.quantity_remaining) as q')->orderBy('q')->limit(6)->get();
            $rows = [['Stock value at cost', formatNaira($value), '']];
            foreach ($low as $l) {
                $rows[] = ['Low: '.$l->name, rtrim(rtrim(number_format((float) $l->q, 2), '0'), '.').' left', 'danger'];
            }
            $p[] = ['Stock', 'stock-lots.index', $rows];
        }

        if ($t === 'trading') {
            $open = DB::table('sourcing_requests')->where('company_id', $id)->whereIn('status', ['open', 'quoted'])->count();
            $po = DB::table('purchase_orders')->where('company_id', $id)->whereIn('status', ['ordered', 'partially_received'])->count();
            $ship = DB::table('shipments')->where('company_id', $id)->whereIn('status', ['ordered', 'in_transit', 'at_customs'])->count();
            $goods = (float) DB::table('purchase_order_items')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
                ->where('purchase_orders.company_id', $id)->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])
                ->selectRaw('SUM(purchase_order_items.quantity * purchase_order_items.unit_price * purchase_orders.exchange_rate) as v')->value('v');
            $paidSup = (float) DB::table('purchase_payments')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_payments.purchase_order_id')
                ->where('purchase_orders.company_id', $id)->whereNotIn('purchase_orders.status', ['draft', 'cancelled'])->sum('purchase_payments.amount_ngn');
            $p[] = ['Sourcing & imports', 'sourcing.index', [
                ['Requests awaiting a quote or decision', $n($open), ''],
                ['Purchase orders not fully received', $n($po), ''],
                ['Shipments on the way', $n($ship), ''],
                ['Owed to suppliers (approx., naira)', formatNaira(max(0, $goods - $paidSup)), $goods - $paidSup > 0 ? 'warning' : ''],
            ]];
        }

        if ($t === 'automotive') {
            $jobs = DB::table('service_jobs')->leftJoin('service_statuses', 'service_statuses.id', '=', 'service_jobs.service_status_id')
                ->where('service_jobs.company_id', $id)->where(fn ($q) => $q->whereNull('service_statuses.is_closed')->orWhere('service_statuses.is_closed', false))->count();
            $rows = [['Open job cards', $n($jobs), '']];
            if (Schema::hasTable('fleet_leases')) {
                $rows[] = ['Active leases', $n(DB::table('fleet_leases')->where('company_id', $id)->where('status', 'active')->count()), ''];
                $rows[] = ['Leases due for billing', $n(DB::table('fleet_leases')->where('company_id', $id)->where('status', 'active')->whereDate('next_billing_date', '<=', today())->count()), ''];
            }
            if (Schema::hasTable('logistics_trips')) {
                $tm = DB::table('logistics_trips')->where('company_id', $id)->where('status', '!=', 'cancelled')->where('trip_date', '>=', now()->startOfMonth());
                $rows[] = ['Trips this month', $n((clone $tm)->count()).' · '.formatNaira((clone $tm)->sum('amount')), ''];
                $rows[] = ['Delivered, not yet invoiced', $n(DB::table('logistics_trips')->where('company_id', $id)->where('status', 'delivered')->count()), ''];
            }
            $p[] = ['Workshop, fleet & logistics', 'jobcards.index', $rows];
        }

        if ($t === 'agric_services' && Schema::hasTable('client_sites') && Schema::hasColumn('client_sites', 'status')) {
            $p[] = ['Farms', 'farms.index', [
                ['Active farms', $n(DB::table('client_sites')->where('company_id', $id)->where('status', 'active')->count()), ''],
                ['Farm costs recorded this month', formatNaira(Schema::hasTable('farm_costs') ? DB::table('farm_costs')->where('company_id', $id)->where('spent_on', '>=', now()->startOfMonth())->sum('amount') : 0), ''],
            ]];
        }

        if ($t === 'properties' && Schema::hasTable('property_reservations')) {
            $p[] = ['Sales & reservations', 'homes.reservations.index', [
                ['Provisional holds', $n(DB::table('property_reservations')->where('company_id', $id)->where('status', 'provisional')->count()), ''],
                ['Expiring within 24 hours', $n(DB::table('property_reservations')->where('company_id', $id)->where('status', 'provisional')->where('expires_at', '<=', now()->addDay())->count()), 'warning'],
                ['Units available for sale', $n(DB::table('property_units')->join('properties', 'properties.id', '=', 'property_units.property_id')->where('properties.company_id', $id)->where('property_units.sale_status', 'available')->count()), ''],
            ]];
        }

        if (Schema::hasTable('service_contracts') && in_array($t, ['pharmacy', 'agric_services', 'energy', 'automotive'], true)) {
            $p[] = ['Service contracts', 'pharma.contracts.index', [
                ['Active contracts', $n(DB::table('service_contracts')->where('company_id', $id)->where('status', 'active')->count()), ''],
                ['Due for billing', $n(DB::table('service_contracts')->where('company_id', $id)->where('status', 'active')->whereDate('next_billing_date', '<=', today())->count()), 'warning'],
            ]];
        }

        return $p;
    }
}
