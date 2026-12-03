<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Order;
use App\Models\PharmacyBatch;
use App\Models\Payment;
use App\Support\DashboardInsights;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Universal widgets (contacts/deals/orders/payments) render for every
// company type — same reasoning as OrderPageController, these
// resources exist for all of them. The stock-alerts section at the
// bottom is pharmacy-only and gated the same way PharmacyBatch pages
// already are, via $company->type rather than a route-level guard,
// since this is one shared dashboard route for every company.
class CompanyDashboardController extends Controller
{
    public function index(Company $company)
    {
        $openDeals = Deal::where('company_id', $company->id)->where('status', 'open');

        $data = [
            'company' => $company,
            'contactsCount' => Contact::where('company_id', $company->id)->count(),
            'openDealsCount' => (clone $openDeals)->count(),
            'openDealsValue' => (clone $openDeals)->sum('amount'),
            'ordersCount' => Order::where('company_id', $company->id)->where('status', '!=', 'void')->count(),
            'totalRevenue' => Order::where('company_id', $company->id)->where('status', '!=', 'void')->sum('total_amount'),
            'outstandingBalance' => $this->outstandingBalance($company),
            'paymentsThisMonth' => 0, // set below from the insights (excludes voided receipts, net of refunds)
            'recentOrders' => Order::where('company_id', $company->id)
                ->with('contact')
                ->latest()
                ->take(5)
                ->get(),
            'recentPayments' => Payment::whereHas('order', fn($q) => $q->where('company_id', $company->id))
                ->with('order.contact')
                ->latest('received_at')
                ->take(5)
                ->get(),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ];

        $data['insights'] = DashboardInsights::build($company);
        $data['paymentsThisMonth'] = $data['insights']['month']['collected'];

        if ($company->type === 'pharmacy') {
            $data['expiringBatches'] = PharmacyBatch::where('company_id', $company->id)
                ->where('status', 'active')
                ->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(30)->toDateString()])
                ->with('product')
                ->orderBy('expiry_date')
                ->get();

            // 10 units is an arbitrary default, not a per-product
            // setting — the schema has no reorder_level column on
            // Product yet. If that ever gets added, swap this
            // ->having('total', '<=', 10) for a join against it.
            $data['lowStockProducts'] = PharmacyBatch::where('company_id', $company->id)
                ->where('status', 'active')
                ->where('expiry_date', '>=', now()->toDateString())
                ->selectRaw('product_id, SUM(quantity_remaining) as total')
                ->groupBy('product_id')
                ->having('total', '<=', 10)
                ->with('product')
                ->get();
        }

        return view('dashboards.company', $data);
    }

    // What customers still owe on open orders, in a handful of queries instead of one per order.
    // Payments whose receipt was voided do not count, and refunds paid out through credit notes
    // are taken off what has been received (same rule as Order::amountPaid()).
    private function outstandingBalance(Company $company): float
    {
        $open = Order::where('company_id', $company->id)->whereIn('status', ['unpaid', 'partially_paid']);
        $ids = (clone $open)->pluck('id');
        if ($ids->isEmpty()) {
            return 0.0;
        }

        $total = (float) (clone $open)->sum('total_amount');
        $paid = (float) DB::table('payments')->leftJoin('receipts', 'receipts.payment_id', '=', 'payments.id')
            ->whereIn('payments.order_id', $ids)->whereNull('receipts.voided_at')->sum('payments.amount');
        $refunds = Schema::hasTable('credit_notes') ? (float) DB::table('credit_notes')->whereIn('order_id', $ids)->sum('refund_amount') : 0.0;

        return max(0.0, round($total - ($paid - $refunds), 2));
    }
}
