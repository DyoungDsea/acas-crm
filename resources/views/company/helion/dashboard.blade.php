@extends('layouts.app')

@section('title', 'Helion dashboard')

@section('content')
@php
    $ok = fn ($n) => $n > 0 ? 'text-danger' : '';
    $badge = ['low' => 'secondary', 'normal' => 'info', 'high' => 'warning', 'urgent' => 'danger'];
@endphp

<div class="mb-4">
    <h1 class="h4 mb-1">Helion dashboard</h1>
    <p class="text-muted small mb-0">Stock and serial numbers, warranties, tickets against their targets, installations and deliveries waiting on serials.</p>
</div>

<div class="row g-3 mb-4">
    @foreach ([
        ['Units in stock', (int) ($units['in_stock'] ?? 0), '', route('company.helion.units.index', ['company' => $company->slug])],
        ['Units sold', (int) ($units['sold'] ?? 0), '', null],
        ['Faulty units', (int) ($units['faulty'] ?? 0), $ok((int) ($units['faulty'] ?? 0)), null],
        ['Low-stock products', $low->count(), $ok($low->count()), null],
        ['Deliveries waiting on serials', $blocked->count(), $ok($blocked->count()), null],
        ['Open tickets', $open->count(), '', route('company.service.index', ['company' => $company->slug])],
        ['Past target', $overdue->count(), $ok($overdue->count()), route('company.service.index', ['company' => $company->slug, 'view' => 'overdue'])],
        ['Sales this month', formatNaira($monthSales), '', null],
    ] as [$label, $value, $cls, $href])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $label }}</div>
            <div class="h4 mb-0 {{ $cls }}">@if ($href)<a href="{{ $href }}" class="text-reset text-decoration-none">{{ $value }}</a>@else{{ $value }}@endif</div>
        </div></div></div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Deliveries waiting on serial numbers</div>
            @forelse ($blocked as $r)
                <div class="border-bottom py-2 small">
                    <div class="fw-semibold">{{ $r['delivery']->order->order_number ?? '' }} · {{ $r['delivery']->order->contact->name ?? '' }}</div>
                    <div class="text-muted">@foreach ($r['missing'] as $m){{ $m['name'] }}: {{ $m['missing'] }} of {{ $m['needed'] }} missing @if (! $loop->last) · @endif @endforeach</div>
                </div>
            @empty
                <div class="text-muted small">None. Every order that is waiting has its serial numbers.</div>
            @endforelse
            <div class="small mt-2"><a href="{{ route('company.helion.units.index', ['company' => $company->slug]) }}">Assign serial numbers</a></div>
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Low stock (at or below reorder level)</div>
            @forelse ($low as $p)
                <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $p['name'] }}</span><span class="text-danger">{{ rtrim(rtrim(number_format($p['stock'], 2), '0'), '.') }} left · reorder at {{ rtrim(rtrim(number_format($p['reorder'], 2), '0'), '.') }}</span></div>
            @empty
                <div class="text-muted small">Nothing is below its reorder level.</div>
            @endforelse
        </div></div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="d-flex justify-content-between"><div class="fw-semibold mb-2">Tickets past their target</div>
                <div class="small text-muted">@if ($avgHours !== null)Average resolution (90 days): {{ $avgHours }} h @endif</div></div>
            @forelse ($overdue->take(10) as $j)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span><span class="badge text-bg-{{ $badge[$j->priority] ?? 'light' }}">{{ $priorities[$j->priority] ?? $j->priority }}</span>
                        {{ $j->job_number }} · {{ $j->contact->name ?? '' }}<span class="text-muted"> · {{ $j->assignee->name ?? 'unassigned' }}</span></span>
                    <span class="text-danger">{{ $j->target_at ? $j->target_at->format('d M H:i') : $j->target_date->format('d M') }}</span>
                </div>
            @empty
                <div class="text-muted small">No ticket is past its target.</div>
            @endforelse
            <div class="small text-muted mt-2">Open by priority:
                @foreach ($priorities as $k => $l){{ $l }} {{ $byPriority[$k] ?? 0 }}@if (! $loop->last) · @endif @endforeach
                · <a href="{{ route('company.service.targets', ['company' => $company->slug]) }}">Set target times</a></div>
        </div></div>

        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Installations (open)</div>
            @forelse ($installs as $j)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $j->job_number }} · {{ $j->contact->name ?? '' }}<span class="text-muted"> · {{ $j->assignee->name ?? 'unassigned' }}</span></span>
                    <span>{{ $j->scheduled_date ? $j->scheduled_date->format('d M') : 'not scheduled' }}</span>
                </div>
            @empty
                <div class="text-muted small">No open installation jobs.</div>
            @endforelse
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Warranties expiring in 60 days</div>
            @forelse ($expiring as $u)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $u->product->name ?? '' }} · {{ $u->serial }}<span class="text-muted"> · {{ $u->contact->name ?? '' }}</span></span>
                    <span>{{ $u->warranty_expires_at->format('d M Y') }}</span>
                </div>
            @empty
                <div class="text-muted small">No warranty expires in the next 60 days.</div>
            @endforelse
        </div></div>
    </div>
</div>
@endsection
