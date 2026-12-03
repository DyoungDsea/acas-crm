@extends('layouts.app')

@section('title', 'Vehicle register')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Vehicle register</h1>
        <p class="text-muted small mb-0">Client vehicles T &amp; T services or manages, and company-owned vehicles for leasing. Service, insurance and roadworthiness dates warn 30 days ahead.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newV">+ Add vehicle</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newV"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.fleet.vehicles.store', ['company' => $company->slug]) }}">@csrf
        @include('company.fleet._vehicle-fields', ['v' => null])
        <button class="btn btn-primary btn-sm mt-3">Save vehicle</button>
    </form>
</div></div></div>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search registration, make, model, VIN"></div>
    <div class="col-md-3"><select name="ownership" class="form-select form-select-sm"><option value="">All ownership</option>@foreach ($ownership as $k => $l)<option value="{{ $k }}" @selected(request('ownership') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><select name="status" class="form-select form-select-sm"><option value="">All statuses</option>@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Filter</button></div>
</form>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Vehicle</th><th>Owner</th><th>Status</th><th>Odometer</th><th>Alerts</th></tr></thead>
        <tbody>
        @forelse ($vehicles as $x)
            <tr>
                <td><a href="{{ route('company.fleet.vehicles.show', ['company' => $company->slug, 'vehicle' => $x->id]) }}" class="fw-semibold text-decoration-none">{{ $x->label() }}</a><div class="small text-muted">{{ $x->year }} {{ $x->colour }}</div></td>
                <td>{{ $x->ownership === 'company' ? 'Company-owned' : ($x->owner->name ?? '—') }}</td>
                <td><span class="badge text-bg-secondary">{{ $statuses[$x->status] ?? $x->status }}</span></td>
                <td>{{ $x->odometer ? number_format($x->odometer) . ' km' : '—' }}</td>
                <td class="small text-danger">{{ implode(' · ', $x->alerts()) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted text-center py-4">No vehicles yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $vehicles->links() }}</div>
@endsection
