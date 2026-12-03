@extends('layouts.app')

@section('title', $farm->name)

@section('content')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="mb-3">
    <a href="{{ route('company.farms.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Client farms</a>
    <h1 class="h4 mb-1 mt-1">{{ $farm->name }} @if ($farm->status === 'inactive')<span class="badge text-bg-secondary fs-6">inactive</span>@endif</h1>
    <p class="text-muted small mb-0">{{ $farm->contact->name ?? '' }}@if ($farm->location) · {{ $farm->location }}@endif @if ($farm->size) · {{ $n($farm->size) }} {{ $farm->size_unit }}@endif @if ($farm->officer) · officer {{ $farm->officer->name }}@endif</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-3">
    @foreach ([['Running costs', formatNaira($costTotal), ''], ['Revenue recorded', formatNaira($revenue), ''], ['Net', formatNaira($net), $net < 0 ? 'text-danger' : 'text-success'], ['Service jobs', $farm->jobs->count(), '']] as [$l, $v, $c])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="text-muted small">{{ $l }}</div><div class="h5 mb-0 {{ $c }}">{{ $v }}</div></div></div></div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Farm profile</div>
            <form method="POST" action="{{ route('company.farms.update', ['company' => $company->slug, 'farm' => $farm->id]) }}">@csrf @method('PUT')
                @include('company.farms._farm-fields')
                <button class="btn btn-primary btn-sm mt-3">Save</button>
            </form>
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Service jobs on this farm</div>
            @forelse ($farm->jobs as $j)
                <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ $j->job_number }} · {{ $j->title }}</span><span class="text-muted">{{ $j->status->name ?? '' }}</span></div>
            @empty
                <div class="small text-muted">No jobs yet. Create one on Service jobs and pick this farm.</div>
            @endforelse
        </div></div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Running costs</div>
            @if ($costByCategory->isNotEmpty())<div class="small text-muted mb-2">@foreach ($costByCategory as $cat => $sum){{ $categories[$cat] ?? $cat }} {{ formatNaira($sum) }}@if (! $loop->last) · @endif @endforeach</div>@endif
            @foreach ($farm->costs as $c)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $c->spent_on->format('d M Y') }} · {{ $categories[$c->category] ?? $c->category }}@if ($c->description) · {{ $c->description }}@endif</span>
                    <span>{{ formatNaira($c->amount, 2) }}
                        <form method="POST" class="d-inline" action="{{ route('company.farms.costs.destroy', ['company' => $company->slug, 'farm' => $farm->id, 'cost' => $c->id]) }}" onsubmit="return confirm('Remove this cost?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 ms-1">✕</button></form></span>
                </div>
            @endforeach
            <form method="POST" action="{{ route('company.farms.costs.store', ['company' => $company->slug, 'farm' => $farm->id]) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><select name="category" class="form-select form-select-sm">@foreach ($categories as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount ₦" required></div>
                <div class="col-6"><input name="description" class="form-control form-control-sm" placeholder="What for"></div>
                <div class="col-6"><input type="date" name="spent_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                <div class="col-12"><button class="btn btn-outline-primary btn-sm">Add cost</button></div>
            </form>
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Performance</div>
            @foreach ($farm->performance as $p)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $p->recorded_on->format('d M Y') }} · {{ $metrics[$p->metric] ?? $p->metric }}@if ($p->subject) · {{ $p->subject }}@endif @if ($p->note)<span class="text-muted"> — {{ $p->note }}</span>@endif</span>
                    <span>{{ $p->metric === 'revenue' ? formatNaira($p->value, 2) : $n($p->value) . ' ' . $p->unit }}
                        <form method="POST" class="d-inline" action="{{ route('company.farms.performance.destroy', ['company' => $company->slug, 'farm' => $farm->id, 'record' => $p->id]) }}" onsubmit="return confirm('Remove this record?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 ms-1">✕</button></form></span>
                </div>
            @endforeach
            <form method="POST" action="{{ route('company.farms.performance.store', ['company' => $company->slug, 'farm' => $farm->id]) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><select name="metric" class="form-select form-select-sm">@foreach ($metrics as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-6"><input name="subject" class="form-control form-control-sm" placeholder="Crop / livestock"></div>
                <div class="col-4"><input type="number" step="0.01" name="value" class="form-control form-control-sm" placeholder="Value" required></div>
                <div class="col-3"><input name="unit" class="form-control form-control-sm" placeholder="kg, birds"></div>
                <div class="col-5"><input type="date" name="recorded_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                <div class="col-12"><input name="note" class="form-control form-control-sm" placeholder="Note"></div>
                <div class="col-12"><button class="btn btn-outline-primary btn-sm">Add record</button></div>
            </form>
            <div class="form-text">Revenue records feed the Net figure above. Other metrics (yield, mortality, weight) are tracked as history.</div>
        </div></div>
    </div>
</div>
@endsection
