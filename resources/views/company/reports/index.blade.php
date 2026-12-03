@extends('layouts.app')

@section('title', 'Reports')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">Reports</h1>
        <p class="text-muted small mb-0">
            {{ $groupMode ? $company->name.' — all units combined' : $company->name }}
            · {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}
        </p>
    </div>
    <form class="d-flex gap-2 flex-wrap" method="GET">
        @if ($groupMode)<input type="hidden" name="scope" value="group">@endif
        <input type="date" class="form-control form-control-sm" name="from" value="{{ $from->toDateString() }}">
        <input type="date" class="form-control form-control-sm" name="to" value="{{ $to->toDateString() }}">
        <select class="form-select form-select-sm" name="period" style="width:auto">
            @foreach (['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'] as $k => $l)
                <option value="{{ $k }}" @selected($period === $k)>{{ $l }}</option>
            @endforeach
        </select>
        <button class="btn btn-sm btn-primary">Apply</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i></button>
    </form>
</div>

<div class="row g-3 mb-4">
    @foreach ([['Orders', number_format($orderCount)], ['Sales', formatNaira($totalSales, 2)], ['Paid', formatNaira($totalPaid, 2)], ['Outstanding', formatNaira($totalOutstanding, 2)]] as [$label, $value])
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-5 fw-semibold">{{ $value }}</div>
            </div></div>
        </div>
    @endforeach
</div>


<div class="row g-3 mb-4">
    @foreach ([['Revenue (excl. VAT)', formatNaira($revenue, 2)], ['Cost of goods', formatNaira($costOfGoods, 2)], ['Gross profit', formatNaira($grossProfit, 2)], ['Expenses', formatNaira($totalExpenses, 2)], ['Net profit', formatNaira($netProfit, 2)]] as [$label, $value])
        <div class="col-6 col-lg">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-5 fw-semibold {{ $label === 'Net profit' && $netProfit < 0 ? 'text-danger' : '' }}">{{ $value }}</div>
            </div></div>
        </div>
    @endforeach
</div>
<p class="text-muted small">Profit uses the unit cost on stock lots for goods sold, plus recorded expenses. Products stocked without a unit cost count as zero cost, which overstates profit.</p>

@php
    // [title, headers, rows] — one tiny partial-less renderer for every table below.
    $tables = [];
    $tables[] = ['Sales by '.['day' => 'day', 'week' => 'week', 'month' => 'month'][$period], ['Period', 'Orders', 'Sales'],
        $salesOverTime->map(fn ($r, $k) => [$k, $r['orders'], formatNaira($r['total'], 2)])->values()];
    if ($groupMode) {
        $tables[] = ['Sales by unit', ['Unit', 'Orders', 'Sales', 'Paid'],
            $byUnit->map(fn ($r, $k) => [$k, $r['orders'], formatNaira($r['total'], 2), formatNaira($r['paid'], 2)])->values()];
    }
    $tables[] = ['Products — sold, revenue and profit (fast sellers first)', ['Product', 'Qty sold', 'Revenue', 'Cost', 'Profit'],
        $byProduct->map(fn ($r, $k) => [$k, rtrim(rtrim(number_format($r['qty'], 2), '0'), '.').($r['unit'] ? ' '.$r['unit'] : ''), formatNaira($r['revenue'], 2), formatNaira($r['cost'], 2), formatNaira($r['profit'], 2)])->values()];
    $tables[] = ['Customers', ['Customer', 'Orders', 'Total', 'Paid', 'Outstanding'],
        $byCustomer->map(fn ($r, $k) => [$k, $r['orders'], formatNaira($r['total'], 2), formatNaira($r['paid'], 2), formatNaira($r['outstanding'], 2)])->values()];
    $tables[] = ['Sales by location', ['Location', 'Orders', 'Sales'],
        $byLocation->map(fn ($r, $k) => [$k, $r['orders'], formatNaira($r['total'], 2)])->values()];
    $tables[] = ['Expenses by category', ['Category', 'Entries', 'Total'],
        $expensesByCategory->map(fn ($r, $k) => [$k, $r['count'], formatNaira($r['total'], 2)])->values()];
    if ($groupMode) {
        $tables[] = ['Profit by unit', ['Unit', 'Revenue', 'Cost of goods', 'Expenses', 'Net profit'],
            $profitByUnit->map(fn ($r, $k) => [$k, formatNaira($r['revenue'], 2), formatNaira($r['cogs'], 2), formatNaira($r['expenses'], 2), formatNaira($r['net'], 2)])->values()];
    }
    $tables[] = ['Overdue payments', ['Order #', 'Customer', 'Due date', 'Balance'],
        $overdue->map(fn ($r) => [$r['number'], $r['customer'] ?? '—', $r['due']->format('d M Y'), formatNaira($r['balance'], 2)])];
    $tables[] = ['Deliveries by status', ['Status', 'Count'],
        $deliveriesByStatus->map(fn ($c, $k) => [\App\Models\Delivery::LABELS[$k] ?? $k, $c])->values()];
    $tables[] = ['Deliveries by location', ['Location', 'Count'],
        $deliveriesByLocation->map(fn ($c, $k) => [$k, $c])->values()];
    $tables[] = ['Stock on hand (active lots)', ['Product', 'Quantity', 'Value at cost'],
        $stock->map(fn ($r) => [$r['name'] ?? '—', rtrim(rtrim(number_format($r['qty'], 2), '0'), '.').($r['unit'] ? ' '.$r['unit'] : ''), formatNaira($r['value'], 2)])->values()];
@endphp

@foreach ($tables as [$title, $headers, $rows])
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent fw-semibold">{{ $title }}</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr>@foreach ($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>@foreach ($r as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headers) }}" class="text-muted">Nothing in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endforeach
@endsection
