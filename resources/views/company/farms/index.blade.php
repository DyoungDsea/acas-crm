@extends('layouts.app')

@section('title', 'Client farms')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Client farms</h1>
        <p class="text-muted small mb-0">@if ($limited)The farms assigned to you.@else Every farm UFDB serves, with its field officer, running costs and performance. A customer can have several farms.@endif</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newF">+ Add farm</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newF"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.farms.store', ['company' => $company->slug]) }}">@csrf
        @include('company.farms._farm-fields', ['farm' => null])
        <button class="btn btn-primary btn-sm mt-3">Save farm</button>
    </form>
</div></div></div>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-5"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Search farm, location or customer"></div>
    @unless ($limited)
    <div class="col-md-4"><select name="officer" class="form-select form-select-sm"><option value="">All field officers</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected(request('officer') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
    @endunless
    <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Filter</button></div>
</form>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Farm</th><th>Customer</th><th>Size</th><th>Crops / livestock</th><th>Field officer</th><th class="text-end">Costs to date</th></tr></thead>
        <tbody>
        @forelse ($farms as $f)
            <tr>
                <td><a href="{{ route('company.farms.show', ['company' => $company->slug, 'farm' => $f->id]) }}" class="fw-semibold text-decoration-none">{{ $f->name }}</a>@if ($f->status === 'inactive') <span class="badge text-bg-secondary">inactive</span>@endif<div class="small text-muted">{{ $f->location }}</div></td>
                <td>{{ $f->contact->name ?? '—' }}</td>
                <td>{{ $f->size ? rtrim(rtrim(number_format((float) $f->size, 2), '0'), '.') . ' ' . $f->size_unit : '—' }}</td>
                <td class="small">{{ collect([$f->crops, $f->livestock])->filter()->implode(' · ') ?: '—' }}</td>
                <td>{{ $f->officer->name ?? '—' }}</td>
                <td class="text-end">{{ formatNaira($f->costs_sum_amount ?? 0) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted text-center py-4">No farms yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $farms->links() }}</div>
@endsection
