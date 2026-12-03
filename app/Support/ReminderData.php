<?php

namespace App\Support;

use App\Models\Deal;
use App\Models\Order;
use App\Models\PaymentReminder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// What needs chasing today for one company. Shared by the Reminders page and the daily digest.
// $ownerId limits it to one person's own records (sales reps and field officers).
class ReminderData
{
    // Unpaid orders that are late, or fall due within $soonDays. Each row: order, balance, days_late, state.
    public static function payments(string $companyId, ?string $ownerId = null, int $soonDays = 7): Collection
    {
        $today = today();

        $orders = Order::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['unpaid', 'partially_paid'])
            ->when($ownerId, fn ($q) => $q->where('created_by', $ownerId))
            ->where(fn ($q) => $q->whereDate('due_date', '<=', $today->copy()->addDays($soonDays))->orWhereHas('instalments'))
            ->with(['contact', 'instalments'])->limit(400)->get();

        $last = PaymentReminder::withoutGlobalScopes()->whereIn('order_id', $orders->pluck('id'))
            ->latest()->get()->unique('order_id')->keyBy('order_id');

        return $orders->map(function (Order $o) use ($today, $last, $soonDays) {
            $balance = $o->balanceDue();
            if ($balance <= 0) {
                return null;
            }

            $lateSince = null;
            if ($o->due_date && $o->due_date->lt($today)) {
                $lateSince = $o->due_date;
            }
            if ($o->instalments->isNotEmpty()) {
                $firstLate = $o->instalmentRows()->where('late', true)->map(fn ($r) => $r->instalment->due_date)->sort()->first();
                if ($firstLate && (! $lateSince || $firstLate->lt($lateSince))) {
                    $lateSince = $firstLate;
                }
            }

            $soon = ! $lateSince && $o->due_date && $o->due_date->lte($today->copy()->addDays($soonDays));
            if (! $lateSince && ! $soon) {
                return null;
            }

            return [
                'order' => $o, 'balance' => $balance,
                'days_late' => $lateSince ? (int) $lateSince->diffInDays($today) : 0,
                'state' => $lateSince ? 'late' : 'soon',
                'last' => $last->get($o->id),
            ];
        })->filter()->sortByDesc(fn ($r) => [$r['state'] === 'late' ? 1 : 0, $r['days_late'], $r['balance']])->values();
    }

    public static function followUps(string $companyId, ?string $ownerId = null): Collection
    {
        return Deal::withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'open')
            ->whereNotNull('follow_up_date')->whereDate('follow_up_date', '<=', today())
            ->when($ownerId, fn ($q) => $q->where('owner_id', $ownerId))
            ->with('contact')->orderBy('follow_up_date')->limit(300)->get();
    }

    // Recurring service contracts waiting to be billed.
    public static function contracts(string $companyId): Collection
    {
        if (! Schema::hasTable('service_contracts')) {
            return collect();
        }

        return DB::table('service_contracts')->where('company_id', $companyId)->where('status', 'active')
            ->whereNotNull('next_billing_date')->whereDate('next_billing_date', '<=', today())->orderBy('next_billing_date')->get();
    }

    // Vehicles with a service, insurance or roadworthiness date due within 30 days.
    public static function vehicles(string $companyId): Collection
    {
        if (! Schema::hasTable('client_vehicles')) {
            return collect();
        }
        $limit = today()->addDays(30)->toDateString();

        return DB::table('client_vehicles')->where('company_id', $companyId)->whereNotIn('status', ['sold', 'retired'])
            ->where(fn ($q) => $q->whereDate('next_service_due', '<=', $limit)->orWhereDate('insurance_expiry', '<=', $limit)->orWhereDate('roadworthiness_expiry', '<=', $limit))
            ->orderBy('make')->get();
    }

    // Open service jobs past their target date.
    public static function jobs(string $companyId, ?string $ownerId = null): Collection
    {
        if (! Schema::hasTable('service_jobs')) {
            return collect();
        }

        return DB::table('service_jobs')->leftJoin('service_statuses', 'service_statuses.id', '=', 'service_jobs.service_status_id')
            ->where('service_jobs.company_id', $companyId)
            ->where(fn ($q) => $q->whereNull('service_statuses.is_closed')->orWhere('service_statuses.is_closed', false))
            ->whereNotNull('service_jobs.target_date')->whereDate('service_jobs.target_date', '<', today())
            ->when($ownerId, fn ($q) => $q->where(fn ($w) => $w->where('service_jobs.assigned_to', $ownerId)->orWhere('service_jobs.created_by', $ownerId)))
            ->select('service_jobs.id', 'service_jobs.job_number', 'service_jobs.title', 'service_jobs.target_date')
            ->orderBy('service_jobs.target_date')->limit(200)->get();
    }
}
