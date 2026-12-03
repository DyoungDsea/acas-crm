@extends('layouts.app')

@section('title', 'Vehicle leasing')

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Vehicle leasing</h1>
        <p class="text-muted small mb-0">Company-owned vehicles leased to customers. Each billing creates an order for one period; record the payment on the Payments page.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newL">+ New lease</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newL"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.fleet.leases.store', ['company' => $company->slug]) }}">@csrf
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label small">Vehicle (company-owned, available)</label>
                <select name="client_vehicle_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($vehicles as $v)<option value="{{ $v->id }}">{{ $v->label() }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label small">Customer</label>
                <select name="contact_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Starts</label><input type="date" name="start_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><label class="form-label small">Ends (optional)</label><input type="date" name="end_date" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small">Rate per period (₦)</label><input type="number" step="0.01" name="rate_amount" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><label class="form-label small">Billed</label><select name="frequency" class="form-select form-select-sm">@foreach ($frequencies as $k => $l)<option value="{{ $k }}" @selected($k === 'monthly')>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label small">Deposit (₦)</label><input type="number" step="0.01" name="deposit" class="form-control form-control-sm"></div>
            <div class="col-12"><label class="form-label small">Notes</label><input name="notes" class="form-control form-control-sm"></div>
        </div>
        <button class="btn btn-primary btn-sm mt-3">Start lease</button>
    </form>
</div></div></div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Vehicle</th><th>Customer</th><th>Term</th><th class="text-end">Rate</th><th>Next billing</th><th>Billed</th><th></th></tr></thead>
        <tbody>
        @forelse ($leases as $l)
            <tr>
                <td>{{ $l->vehicle?->label() }}</td>
                <td>{{ $l->contact->name ?? '—' }}</td>
                <td class="small">{{ $l->start_date->format('d M Y') }}@if ($l->end_date) – {{ $l->end_date->format('d M Y') }}@endif</td>
                <td class="text-end">{{ formatNaira($l->rate_amount) }} <span class="small text-muted">{{ $l->frequency }}</span></td>
                <td>@if ($l->status === 'active'){{ $l->next_billing_date?->format('d M Y') }}@if ($l->next_billing_date && $l->next_billing_date->lte(today())) <span class="badge text-bg-warning">due</span>@endif @else <span class="badge text-bg-secondary">Ended</span>@endif</td>
                <td>{{ $l->billed_count }}</td>
                <td class="text-end text-nowrap">
                    @if ($l->status === 'active')
                        <form method="POST" class="d-inline" action="{{ route('company.fleet.leases.bill', ['company' => $company->slug, 'lease' => $l->id]) }}">@csrf<button class="btn btn-outline-primary btn-sm">Bill period</button></form>
                        <form method="POST" class="d-inline" action="{{ route('company.fleet.leases.end', ['company' => $company->slug, 'lease' => $l->id]) }}" onsubmit="return confirm('End this lease?')">@csrf<button class="btn btn-outline-danger btn-sm">End</button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted text-center py-4">No leases yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $leases->links() }}</div>
@endsection
