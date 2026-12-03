@extends('layouts.app')

@section('title', 'Logistics trips')

@section('content')
@php
    $badge = ['planned' => 'secondary', 'in_transit' => 'primary', 'delivered' => 'success', 'invoiced' => 'dark', 'cancelled' => 'danger'];
    $m = old('pricing_model', 'distance');
@endphp
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Logistics trips</h1>
        <p class="text-muted small mb-0">Price a trip by distance, weight, a fixed price or a contract rate. Delivered trips are invoiced as an order.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newT">+ New trip</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newT"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.logistics.trips.store', ['company' => $company->slug]) }}">@csrf
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label small">Customer</label>
                <select name="contact_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected(old('contact_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Trip date</label><input type="date" name="trip_date" value="{{ old('trip_date', now()->toDateString()) }}" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><label class="form-label small">Truck / vehicle</label>
                <select name="client_vehicle_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($vehicles as $v)<option value="{{ $v->id }}">{{ $v->label() }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Driver</label>
                <select name="driver_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($drivers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label small">From</label><input name="origin" value="{{ old('origin') }}" class="form-control form-control-sm" required></div>
            <div class="col-md-4"><label class="form-label small">To</label><input name="destination" value="{{ old('destination') }}" class="form-control form-control-sm" required></div>
            <div class="col-md-4"><label class="form-label small">Cargo</label><input name="cargo" value="{{ old('cargo') }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small">Pricing</label>
                <select name="pricing_model" class="form-select form-select-sm">@foreach ($models as $k => $l)<option value="{{ $k }}" @selected($m === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Rate (₦ per km / kg, or the price)</label><input type="number" step="0.01" name="rate" value="{{ old('rate') }}" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><label class="form-label small">Distance (km)</label><input type="number" step="0.01" name="distance_km" value="{{ old('distance_km') }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Weight (kg)</label><input type="number" step="0.01" name="weight_kg" value="{{ old('weight_kg') }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Contract ref</label><input name="contract_ref" value="{{ old('contract_ref') }}" class="form-control form-control-sm"></div>
            <div class="col-12"><label class="form-label small">Notes</label><input name="notes" value="{{ old('notes') }}" class="form-control form-control-sm"></div>
        </div>
        <div class="form-text mt-2">Amount = rate × distance (by distance), rate × weight (by weight), or the rate itself (fixed and contract). Distance is needed for distance pricing, weight for weight pricing, a reference for contracts.</div>
        <button class="btn btn-primary btn-sm mt-2">Save trip</button>
    </form>
</div></div></div>

<div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="{{ route('company.logistics.trips.index', ['company' => $company->slug]) }}" class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-secondary' }}">All</a>
    @foreach ($statuses as $k => $l)<a href="{{ route('company.logistics.trips.index', ['company' => $company->slug, 'status' => $k]) }}" class="btn btn-sm {{ request('status') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $l }}</a>@endforeach
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Trip</th><th>Customer</th><th>Route</th><th>Pricing</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($trips as $t)
            <tr>
                <td class="fw-semibold">{{ $t->trip_number }}<div class="small text-muted fw-normal">{{ $t->trip_date->format('d M Y') }}{{ $t->driver ? ' · ' . $t->driver->name : '' }}</div></td>
                <td>{{ $t->contact->name ?? '—' }}</td>
                <td class="small">{{ $t->origin }} → {{ $t->destination }}<div class="text-muted">{{ $t->cargo }}</div></td>
                <td class="small">{{ $models[$t->pricing_model] ?? $t->pricing_model }}@if ($t->pricing_model === 'distance') · {{ rtrim(rtrim(number_format((float) $t->distance_km, 2), '0'), '.') }} km @elseif ($t->pricing_model === 'weight') · {{ rtrim(rtrim(number_format((float) $t->weight_kg, 2), '0'), '.') }} kg @elseif ($t->contract_ref) · {{ $t->contract_ref }}@endif</td>
                <td class="text-end">{{ formatNaira($t->amount) }}</td>
                <td><span class="badge text-bg-{{ $badge[$t->status] ?? 'secondary' }}">{{ $statuses[$t->status] ?? $t->status }}</span></td>
                <td class="text-end text-nowrap">
                    @if ($t->status === 'delivered')
                        <form method="POST" class="d-inline" action="{{ route('company.logistics.trips.invoice', ['company' => $company->slug, 'trip' => $t->id]) }}">@csrf<button class="btn btn-primary btn-sm">Invoice</button></form>
                    @elseif (in_array($t->status, ['planned', 'in_transit'], true))
                        <form method="POST" class="d-inline-flex gap-1" action="{{ route('company.logistics.trips.status', ['company' => $company->slug, 'trip' => $t->id]) }}">@csrf @method('PUT')
                            <select name="status" class="form-select form-select-sm" style="width:auto">@foreach (['planned' => 'Planned', 'in_transit' => 'In transit', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled'] as $k => $l)<option value="{{ $k }}" @selected($t->status === $k)>{{ $l }}</option>@endforeach</select>
                            <button class="btn btn-outline-secondary btn-sm">Set</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted text-center py-4">No trips yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $trips->links() }}</div>
@endsection
