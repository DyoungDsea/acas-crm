@extends('layouts.app')

@section('title', 'Sourcing requests')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Sourcing requests</h1>
        <p class="text-muted small mb-0">Customers ask Kezong to source goods. Collect supplier quotes, choose one, then invoice the customer and order from the supplier.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newReq">+ New request</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newReq"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.sourcing.store', ['company' => $company->slug]) }}">@csrf
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label small">Customer</label>
                <select name="customer_contact_id" class="form-select form-select-sm" required>
                    <option value="">Choose…</option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_contact_id') === $c->id)>{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="col-md-5"><label class="form-label small">What is needed</label>
                <input name="title" value="{{ old('title') }}" class="form-control form-control-sm" required maxlength="200" placeholder="e.g. 20 ft solar inverter, 5 kVA"></div>
            <div class="col-md-3"><label class="form-label small">Existing product (optional)</label>
                <select name="product_id" class="form-select form-select-sm"><option value="">None</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select></div>
            <div class="col-md-2"><label class="form-label small">Quantity</label><input type="number" step="0.01" name="quantity" value="{{ old('quantity', 1) }}" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><label class="form-label small">Unit</label><input name="unit" value="{{ old('unit') }}" class="form-control form-control-sm" placeholder="pcs, kg…"></div>
            <div class="col-md-3"><label class="form-label small">Customer's target price (₦ / unit)</label><input type="number" step="0.01" name="target_price_ngn" value="{{ old('target_price_ngn') }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Needed by</label><input type="date" name="needed_by" value="{{ old('needed_by') }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small">Kezong fee</label>
                <select name="fee_type" class="form-select form-select-sm">@foreach ($feeTypes as $k => $v)<option value="{{ $k }}" @selected(old('fee_type') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Fee value</label><input type="number" step="0.01" min="0" name="fee_value" value="{{ old('fee_value') }}" class="form-control form-control-sm" placeholder="₦ or %"></div>
            <div class="col-12"><label class="form-label small">Details</label><textarea name="description" rows="2" class="form-control form-control-sm">{{ old('description') }}</textarea></div>
        </div>
        <button class="btn btn-primary btn-sm mt-3">Create request</button>
    </form>
</div></div></div>

<div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="{{ route('company.sourcing.index', ['company' => $company->slug]) }}" class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-secondary' }}">All</a>
    @foreach ($statuses as $k => $v)
        <a href="{{ route('company.sourcing.index', ['company' => $company->slug, 'status' => $k]) }}" class="btn btn-sm {{ request('status') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $v }}</a>
    @endforeach
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Number</th><th>Customer</th><th>Request</th><th class="text-end">Qty</th><th>Needed by</th><th>Chosen supplier</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($requests as $r)
            <tr>
                <td><a href="{{ route('company.sourcing.show', ['company' => $company->slug, 'sourcing' => $r->id]) }}" class="fw-semibold text-decoration-none">{{ $r->request_number }}</a></td>
                <td>{{ $r->customer->name ?? '—' }}</td>
                <td>{{ $r->title }}</td>
                <td class="text-end">{{ rtrim(rtrim(number_format((float) $r->quantity, 2), '0'), '.') }} {{ $r->unit }}</td>
                <td>{{ $r->needed_by?->format('d M Y') ?? '—' }}</td>
                <td>{{ $r->chosenQuote?->supplier?->name ?? '—' }}</td>
                <td><span class="badge text-bg-secondary">{{ $statuses[$r->status] ?? $r->status }}</span></td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted text-center py-4">No sourcing requests yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $requests->links() }}</div>
@endsection
