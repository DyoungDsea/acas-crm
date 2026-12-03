<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Deal;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\ServiceJob;
use App\Models\ServiceStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Four management reports in one screen, each with a date range and CSV
// download of any table:
//   leads        lead sources, categories, owners, lost reasons, quotation conversion
//   staff        per-person leads, quotations, sales, collections, jobs
//   receivables  who owes what, aged by due date (instalments by their own dates)
//   service      jobs by category, status and person, time to complete
//
// Money here is real money only: void orders are excluded, voided receipts
// are not counted, and sales are shown before VAT.
class InsightReportPageController extends Controller
{
    private const REPORTS = ['leads' => 'Leads', 'staff' => 'Staff performance', 'receivables' => 'Receivables', 'service' => 'Service'];

    public function show(Request $request, Company $company, string $report)
    {
        abort_unless(isset(self::REPORTS[$report]), 404);

        $from = ($request->date('from') ?? now()->startOfMonth())->startOfDay();
        $to = ($request->date('to') ?? now())->endOfDay();

        $data = $this->{$report}($company, $from, $to);

        if ($key = $request->query('export')) {
            abort_unless(isset($data['tables'][$key]), 404);

            return $this->csv($report.'-'.$key, $data['tables'][$key]);
        }

        return view('company.reports.insights', [
            'company' => $company,
            'report' => $report,
            'reports' => self::REPORTS,
            'data' => $data,
            'from' => $from,
            'to' => $to,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    // ---- leads ------------------------------------------------------------

    private function leads(Company $company, $from, $to): array
    {
        $deals = Deal::where('company_id', $company->id)->whereBetween('created_at', [$from, $to])
            ->with(['contact', 'owner'])->get();

        $summary = fn ($group) => [
            'leads' => $group->count(),
            'won' => $group->where('status', 'won')->count(),
            'lost' => $group->where('status', 'lost')->count(),
        ];
        $table = function (string $label, $grouped) use ($summary) {
            $rows = $grouped->map(function ($g, $k) use ($summary) {
                $s = $summary($g);
                $closed = $s['won'] + $s['lost'];

                return [$k ?: 'Not recorded', $s['leads'], $s['won'], $s['lost'], $closed ? round($s['won'] / $closed * 100, 1) : null];
            })->sortByDesc(fn ($r) => $r[1])->values()->all();

            return ['title' => $label, 'headers' => [['Name', 'text'], ['Leads', 'int'], ['Won', 'int'], ['Lost', 'int'], ['Conversion %', 'pct']], 'rows' => $rows];
        };

        $won = $deals->where('status', 'won');
        $closed = $deals->whereIn('status', ['won', 'lost'])->count();
        $avgDays = $won->filter(fn ($d) => $d->closed_at)->avg(fn ($d) => $d->created_at->diffInDays($d->closed_at));

        $quotes = Quotation::where('company_id', $company->id)->whereBetween('created_at', [$from, $to])->get();
        $sentOrBeyond = $quotes->whereIn('status', ['sent', 'accepted', 'declined', 'converted']);
        $accepted = $quotes->whereIn('status', ['accepted', 'converted']);

        return [
            'cards' => [
                ['Leads created', $deals->count(), 'int'],
                ['Won', $won->count(), 'int'],
                ['Lost', $deals->where('status', 'lost')->count(), 'int'],
                ['Conversion %', $closed ? round($won->count() / $closed * 100, 1) : null, 'pct'],
                ['Avg days to win', $avgDays === null ? null : round($avgDays, 1), 'num'],
                ['Quotations accepted %', $sentOrBeyond->count() ? round($accepted->count() / $sentOrBeyond->count() * 100, 1) : null, 'pct'],
            ],
            'tables' => [
                'source' => $table('By lead source', $deals->groupBy(fn ($d) => $d->contact?->lead_source)),
                'category' => $table('By customer category', $deals->groupBy(fn ($d) => $d->contact?->customer_category)),
                'owner' => $table('By owner', $deals->groupBy(fn ($d) => $d->owner?->name)),
                'lost' => [
                    'title' => 'Why leads were lost',
                    'headers' => [['Reason', 'text'], ['Leads', 'int']],
                    'rows' => $deals->where('status', 'lost')->groupBy(fn ($d) => $d->lost_reason ?: 'No reason')
                        ->map(fn ($g, $k) => [$k, $g->count()])->sortByDesc(fn ($r) => $r[1])->values()->all(),
                ],
                'quotations' => [
                    'title' => 'Quotations created in this period',
                    'headers' => [['Status', 'text'], ['Count', 'int'], ['Value', 'money']],
                    'rows' => $quotes->groupBy('status')->map(fn ($g, $k) => [Quotation::LABELS[$k] ?? $k, $g->count(), (float) $g->sum('total_amount')])->values()->all(),
                ],
            ],
        ];
    }

    // ---- staff ------------------------------------------------------------

    private function staff(Company $company, $from, $to): array
    {
        $users = User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']);

        $deals = Deal::where('company_id', $company->id)->whereBetween('created_at', [$from, $to])->get()->groupBy('owner_id');
        $quotes = Quotation::where('company_id', $company->id)->whereBetween('created_at', [$from, $to])->get()->groupBy('created_by');
        $orders = Order::where('company_id', $company->id)->where('status', '!=', 'void')->whereBetween('created_at', [$from, $to])->get()->groupBy('created_by');
        $jobs = ServiceJob::where('company_id', $company->id)->whereBetween('completed_at', [$from, $to])->get()->groupBy('assigned_to');
        $collected = Payment::whereHas('order', fn ($q) => $q->where('company_id', $company->id))
            ->whereDoesntHave('receipt', fn ($q) => $q->whereNotNull('voided_at'))
            ->whereBetween('received_at', [$from, $to])
            ->selectRaw('received_by, SUM(amount) as total')->groupBy('received_by')->pluck('total', 'received_by');

        $rows = $users->map(function ($u) use ($deals, $quotes, $orders, $jobs, $collected) {
            $d = $deals->get($u->id, collect());
            $q = $quotes->get($u->id, collect());
            $o = $orders->get($u->id, collect());

            return [
                $u->name,
                $d->count(), $d->where('status', 'won')->count(),
                $q->count(), $q->whereIn('status', ['accepted', 'converted'])->count(),
                $o->count(), (float) $o->sum(fn ($x) => (float) $x->total_amount - (float) $x->tax_amount),
                (float) ($collected[$u->id] ?? 0),
                $jobs->get($u->id, collect())->count(),
            ];
        })->filter(fn ($r) => array_sum(array_slice($r, 1)) > 0)->sortByDesc(fn ($r) => $r[6])->values()->all();

        return [
            'cards' => [
                ['Staff active in period', count($rows), 'int'],
                ['Sales (ex-VAT)', array_sum(array_column($rows, 6)), 'money'],
                ['Collected', array_sum(array_column($rows, 7)), 'money'],
            ],
            'tables' => ['staff' => [
                'title' => 'Performance by person',
                'headers' => [['Staff', 'text'], ['Leads', 'int'], ['Leads won', 'int'], ['Quotations', 'int'], ['Accepted', 'int'],
                    ['Orders', 'int'], ['Sales (ex-VAT)', 'money'], ['Collected', 'money'], ['Jobs completed', 'int']],
                'rows' => $rows,
            ]],
            'note' => 'Sales are credited to whoever created the order; collections to whoever recorded the payment.',
        ];
    }

    // ---- receivables ------------------------------------------------------

    private function receivables(Company $company, $from, $to): array
    {
        // Not date-ranged: receivables are what is owed today.
        $orders = Order::where('company_id', $company->id)->whereIn('status', ['unpaid', 'partially_paid'])
            ->with(['contact', 'instalments'])->withSum('activePayments as paid_sum', 'amount')->get();

        $today = now()->startOfDay();
        $bucket = function ($due) use ($today) {
            if (! $due || $due->gte($today)) {
                return 0;
            }
            $days = $due->diffInDays($today);

            return $days <= 30 ? 1 : ($days <= 60 ? 2 : ($days <= 90 ? 3 : 4));
        };

        $byCustomer = [];
        foreach ($orders as $o) {
            $items = [];
            if ($o->instalments->isNotEmpty()) {
                foreach ($o->instalmentRows((float) $o->paid_sum) as $r) {
                    if ($r->outstanding > 0) {
                        $items[] = [$r->outstanding, $r->instalment->due_date];
                    }
                }
            } else {
                $bal = round((float) $o->total_amount - (float) $o->paid_sum, 2);
                if ($bal > 0) {
                    $items[] = [$bal, $o->due_date];
                }
            }
            foreach ($items as [$amt, $due]) {
                $name = $o->contact?->name ?? 'Unknown';
                $byCustomer[$name] ??= [$name, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
                $byCustomer[$name][1 + $bucket($due)] += $amt;
                $byCustomer[$name][6] += $amt;
            }
        }

        $rows = collect($byCustomer)->map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r))
            ->sortByDesc(fn ($r) => $r[6])->values()->all();
        $col = fn ($i) => array_sum(array_column($rows, $i));

        return [
            'cards' => [
                ['Total receivable', $col(6), 'money'],
                ['Not yet due', $col(1), 'money'],
                ['Overdue', $col(2) + $col(3) + $col(4) + $col(5), 'money'],
                ['Over 90 days', $col(5), 'money'],
                ['Customers owing', count($rows), 'int'],
            ],
            'tables' => ['customers' => [
                'title' => 'Outstanding by customer (as of today)',
                'headers' => [['Customer', 'text'], ['Not yet due', 'money'], ['1–30 days', 'money'], ['31–60 days', 'money'],
                    ['61–90 days', 'money'], ['Over 90 days', 'money'], ['Total', 'money']],
                'rows' => $rows,
            ]],
            'note' => 'Age is counted from the order due date; orders with an instalment schedule use each instalment\'s own date. This report is always as of today, whatever dates are chosen.',
        ];
    }

    // ---- service ----------------------------------------------------------

    private function service(Company $company, $from, $to): array
    {
        $created = ServiceJob::where('company_id', $company->id)->whereBetween('created_at', [$from, $to])->with(['category', 'status', 'assignee'])->get();
        $done = ServiceJob::where('company_id', $company->id)->whereBetween('completed_at', [$from, $to])->with(['category', 'assignee'])->get();
        $closedIds = ServiceStatus::where('company_id', $company->id)->where('is_closed', true)->pluck('id');
        $open = ServiceJob::where('company_id', $company->id)->whereNotIn('service_status_id', $closedIds)->with('assignee')->get();
        $overdue = $open->filter(fn ($j) => $j->target_date && $j->target_date->lt(now()->startOfDay()));
        $days = fn ($c) => $c->count() ? round($c->avg(fn ($j) => $j->created_at->diffInHours($j->completed_at) / 24), 1) : null;

        $cat = collect($created->pluck('category.name'))->merge($done->pluck('category.name'))->unique()->sort()->values();

        return [
            'cards' => [
                ['Jobs created', $created->count(), 'int'],
                ['Jobs completed', $done->count(), 'int'],
                ['Open now', $open->count(), 'int'],
                ['Overdue now', $overdue->count(), 'int'],
                ['Avg days to complete', $days($done), 'num'],
            ],
            'tables' => [
                'category' => [
                    'title' => 'By category',
                    'headers' => [['Category', 'text'], ['Created', 'int'], ['Completed', 'int'], ['Avg days to complete', 'num']],
                    'rows' => $cat->map(fn ($c) => [$c, $created->where('category.name', $c)->count(), $done->where('category.name', $c)->count(), $days($done->where('category.name', $c))])->all(),
                ],
                'status' => [
                    'title' => 'Jobs created in period, by current status',
                    'headers' => [['Status', 'text'], ['Jobs', 'int']],
                    'rows' => $created->groupBy('status.name')->map(fn ($g, $k) => [$k, $g->count()])->values()->all(),
                ],
                'people' => [
                    'title' => 'By assigned person',
                    'headers' => [['Staff', 'text'], ['Completed', 'int'], ['Open now', 'int'], ['Overdue now', 'int'], ['Avg days to complete', 'num']],
                    'rows' => $done->pluck('assignee.name')->merge($open->pluck('assignee.name'))->unique()->sort()->values()
                        ->map(fn ($n) => [$n ?? 'Unassigned', $done->where('assignee.name', $n)->count(), $open->where('assignee.name', $n)->count(),
                            $overdue->where('assignee.name', $n)->count(), $days($done->where('assignee.name', $n))])->all(),
                ],
            ],
            'note' => '"Open now" and "Overdue now" are as of today. Created and completed use the chosen dates.',
        ];
    }

    private function csv(string $name, array $table): StreamedResponse
    {
        return response()->streamDownload(function () use ($table) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
            fputcsv($out, array_column($table['headers'], 0));
            foreach ($table['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $name.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }
}
