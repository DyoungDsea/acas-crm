<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;

// Who did what, newest first. For a group parent, ?scope=group also
// shows its units' activity.
class AuditLogPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        abort_unless($request->user()->can('audit.view'), 403);

        $ids = $request->query('scope') === 'group' && $company->isGroup()
            ? $company->children()->pluck('id')->push($company->id)->all()
            : [$company->id];

        $from = $request->date('from') ?? now()->subDays(7);
        $to = $request->date('to') ?? now();

        $logs = AuditLog::whereIn('company_id', $ids)
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($request->query('user'), fn ($q, $u) => $q->where('user_id', $u))
            ->when($request->query('type'), fn ($q, $t) => $q->where('auditable_type', $t))
            ->with('user')
            ->latest('created_at')
            ->limit(1000)
            ->get();

        return view('company.audit.index', [
            'company' => $company,
            'logs' => $logs,
            'from' => $from, 'to' => $to,
            'staff' => User::whereIn('company_id', $ids)->orderBy('name')->get(['id', 'name']),
            'types' => AuditLog::whereIn('company_id', $ids)->distinct()->pluck('auditable_type'),
            'filters' => $request->only(['user', 'type', 'scope']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }
}
