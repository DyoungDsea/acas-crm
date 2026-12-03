@extends('layouts.app')

@section('title', $v->label())

@section('content')
<div class="mb-3">
    <a href="{{ route('company.fleet.vehicles.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Vehicle register</a>
    <h1 class="h4 mb-1 mt-1">{{ $v->label() }} <span class="badge text-bg-secondary fs-6">{{ $statuses[$v->status] ?? $v->status }}</span></h1>
    <p class="text-muted small mb-0">{{ $v->ownership === 'company' ? 'Company-owned' : 'Owner: ' . ($v->owner->name ?? '—') }}@if ($v->odometer) · {{ number_format($v->odometer) }} km @endif</p>
    @if ($v->alerts())<div class="text-danger small mt-1">{{ implode(' · ', $v->alerts()) }}</div>@endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="fw-semibold mb-2">Details</div>
        <form method="POST" action="{{ route('company.fleet.vehicles.update', ['company' => $company->slug, 'vehicle' => $v->id]) }}">@csrf @method('PUT')
            @include('company.fleet._vehicle-fields')
            <button class="btn btn-primary btn-sm mt-3">Save</button>
        </form>
    </div></div></div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Service history</div>
            @forelse ($v->jobs as $j)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span><a class="text-decoration-none" href="{{ route('company.jobcards.show', ['company' => $company->slug, 'job' => $j->id]) }}">{{ $j->job_number }}</a> · {{ $j->title }}</span>
                    <span class="text-muted">{{ $j->status->name ?? '' }} · {{ formatNaira($j->lines->sum(fn ($l) => $l->total())) }}</span>
                </div>
            @empty
                <div class="small text-muted">No jobs yet. Link this vehicle from a job card.</div>
            @endforelse
        </div></div>
        @if ($v->ownership === 'company')
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Leases</div>
            @forelse ($v->leases as $l)
                <div class="small border-bottom py-1">{{ $l->contact->name ?? '' }} · {{ $l->start_date->format('d M Y') }}@if ($l->end_date) – {{ $l->end_date->format('d M Y') }}@endif · {{ formatNaira($l->rate_amount) }} {{ $l->frequency }} · {{ $l->status }}</div>
            @empty
                <div class="small text-muted">Never leased.</div>
            @endforelse
        </div></div>
        @endif
    </div>
</div>
@endsection
