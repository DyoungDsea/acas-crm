@php
    $m = $insights['month'];
    $pct = function ($now, $prev) {
        if ($prev <= 0) { return $now > 0 ? null : 0; }
        return round(($now - $prev) / $prev * 100);
    };
    $delta = function ($now, $prev, $goodUp = true) use ($pct) {
        $p = $pct($now, $prev);
        if ($p === null) { return ['new', 'text-muted']; }
        if ($p == 0) { return ['no change', 'text-muted']; }
        $up = $p > 0;
        return [($up ? '▲ ' : '▼ ') . abs($p) . '% vs last month', ($up === $goodUp) ? 'text-success' : 'text-danger'];
    };
    $net = $m['collected'] - $m['spent'];
    $netPrev = $m['collected_prev'] - $m['spent_prev'];
    $cards = [
        ['Sales this month', $m['sales'], $delta($m['sales'], $m['sales_prev'])],
        ['Collected this month', $m['collected'], $delta($m['collected'], $m['collected_prev'])],
        ['Expenses this month', $m['spent'], $delta($m['spent'], $m['spent_prev'], false)],
        ['Collected less expenses', $net, ['last month ' . formatNaira($netPrev), 'text-muted']],
    ];
    $max = max(1, collect($insights['series'])->flatMap(fn ($s) => [$s['sales'], $s['collected'], $s['spent']])->max());
    $link = fn ($name) => \Illuminate\Support\Facades\Route::has('company.' . $name) ? route('company.' . $name, ['company' => $company->slug]) : null;
    $tone = ['danger' => 'text-danger', 'warning' => 'text-warning-emphasis', '' => ''];
@endphp

@if (! empty($insights['late']) && $insights['late']['count'] > 0)
    <div class="alert alert-warning d-flex justify-content-between align-items-center py-2 mb-3">
        <span><strong>{{ $insights['late']['count'] }}</strong> late payment(s), {{ formatNaira($insights['late']['amount']) }} overdue.</span>
        @if ($link('reminders.index'))<a href="{{ $link('reminders.index') }}" class="btn btn-sm btn-warning">Chase them</a>@endif
    </div>
@endif

<div class="row g-3 mb-4">
    @foreach ($cards as [$label, $value, [$note, $cls]])
        <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $label }}</div>
            <div class="h5 mb-0 {{ $value < 0 ? 'text-danger' : '' }}">{{ formatNaira($value) }}</div>
            <div class="small {{ $cls }}">{{ $note }}</div>
        </div></div></div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-7"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-semibold mb-0">Last 6 months</h6>
            <span class="small text-muted"><span style="color:#0d6efd">■</span> Sales <span style="color:#198754" class="ms-2">■</span> Collected <span style="color:#dc3545" class="ms-2">■</span> Expenses</span>
        </div>
        <div class="d-flex align-items-end gap-3" style="height:170px">
            @foreach ($insights['series'] as $s)
                <div class="flex-fill text-center" style="min-width:0">
                    <div class="d-flex align-items-end justify-content-center gap-1" style="height:140px">
                        @foreach ([['sales', '#0d6efd'], ['collected', '#198754'], ['spent', '#dc3545']] as [$k, $c])
                            <div title="{{ ucfirst($k) }}: {{ formatNaira($s[$k]) }}" style="width:30%;max-width:22px;background:{{ $c }};height:{{ max(2, round($s[$k] / $max * 140)) }}px;border-radius:3px 3px 0 0"></div>
                        @endforeach
                    </div>
                    <div class="small text-muted mt-1">{{ $s['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div></div></div>

    <div class="col-lg-5"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <h6 class="fw-semibold mb-2">Top customers (12 months)</h6>
        @forelse ($insights['topCustomers'] as $c)
            <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $c->name }} <span class="text-muted">· {{ $c->orders }} order(s)</span></span><span>{{ formatNaira($c->total) }}</span></div>
        @empty
            <p class="text-muted small mb-0">No sales yet.</p>
        @endforelse
        <h6 class="fw-semibold mt-3 mb-2">Top products (12 months)</h6>
        @forelse ($insights['topProducts'] as $p)
            <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ \Illuminate\Support\Str::limit($p->name, 38) }}</span><span>{{ formatNaira($p->total) }}</span></div>
        @empty
            <p class="text-muted small mb-0">No sales yet.</p>
        @endforelse
    </div></div></div>
</div>

@if (count($insights['panels']))
<div class="row g-3 mb-4">
    @foreach ($insights['panels'] as [$title, $route, $rows])
        <div class="col-md-6 col-xl-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-semibold mb-0">{{ $title }}</h6>
                @if ($route && $link($route))<a href="{{ $link($route) }}" class="small">Open</a>@endif
            </div>
            @foreach ($rows as [$label, $value, $t])
                <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $label }}</span><span class="fw-semibold {{ $tone[$t] ?? '' }}">{{ $value }}</span></div>
            @endforeach
        </div></div></div>
    @endforeach
</div>
@endif
