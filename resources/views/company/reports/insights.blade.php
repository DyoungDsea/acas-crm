@extends('layouts.app')

@section('title', 'Reports')

@section('content')
@php
    $fmt = function ($v, $type) {
        if ($v === null) return '—';
        return match ($type) {
            'money' => formatNaira($v, 2),
            'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            'num' => number_format((float) $v, 1),
            'int' => number_format((int) $v),
            default => $v,
        };
    };
    $q = ['company' => $company->slug, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
@endphp

<div class="mb-4">
    <h1 class="h4 mb-1">Reports</h1>
    <p class="text-muted small mb-0">{{ $company->name }}</p>
</div>

<ul class="nav nav-pills mb-3">
    @foreach ($reports as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $report === $key ? 'active' : '' }}" href="{{ route('company.reports.insights', ['report' => $key] + $q) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<form class="row g-2 mb-4 align-items-end" method="GET">
    <div class="col-auto"><label class="form-label small mb-0">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control"></div>
    <div class="col-auto"><label class="form-label small mb-0">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control"></div>
    <div class="col-auto"><button class="btn btn-primary">Apply</button></div>
</form>

<div class="row g-3 mb-4">
    @foreach ($data['cards'] as [$label, $value, $type])
        <div class="col-6 col-md-4 col-xl-2"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">{{ $label }}</div><div class="h5 mb-0">{{ $fmt($value, $type) }}</div>
        </div></div></div>
    @endforeach
</div>

@foreach ($data['tables'] as $key => $t)
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold">{{ $t['title'] }}</span>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('company.reports.insights', ['report' => $report, 'export' => $key] + $q) }}"><i class="bi bi-download me-1"></i>CSV</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr>@foreach ($t['headers'] as [$h, $type])<th class="{{ $type === 'text' ? '' : 'text-end' }}">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($t['rows'] as $row)
                <tr>@foreach ($row as $i => $cell)<td class="{{ $t['headers'][$i][1] === 'text' ? '' : 'text-end' }}">{{ $fmt($cell, $t['headers'][$i][1]) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($t['headers']) }}" class="text-muted">Nothing in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endforeach

@if (! empty($data['note']))<p class="text-muted small">{{ $data['note'] }}</p>@endif
@endsection
