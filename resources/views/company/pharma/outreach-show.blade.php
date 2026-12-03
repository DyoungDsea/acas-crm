@extends('layouts.app')

@section('title', $programme->title)

@section('content')
@php
    $canManage = auth()->user()->can('outreach.manage');
    $stat = \App\Models\OutreachProgramme::STATUSES;
    $people = $programme->beneficiaries;
    $served = $people->filter(fn ($b) => $b->services->isNotEmpty())->count();
@endphp

<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <a href="{{ route('company.pharma.outreach.index', ['company' => $company->slug]) }}" class="small text-muted text-decoration-none"><i class="bi bi-arrow-left"></i> All programmes</a>
        <h1 class="h4 mb-1">{{ $programme->title }} <span class="badge text-bg-light fs-6">{{ $stat[$programme->status] ?? $programme->status }}</span></h1>
        <p class="text-muted small mb-0">
            Sponsor: <strong>{{ $programme->sponsor->name ?? 'not set' }}</strong> · {{ $programme->programme_date->format('d M Y') }}@if ($programme->end_date) – {{ $programme->end_date->format('d M Y') }}@endif
            @if ($programme->location) · {{ $programme->location }}@endif
        </p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="{{ route('company.pharma.outreach.export', ['company' => $company->slug, 'programme' => $programme->id]) }}"><i class="bi bi-download me-1"></i> Beneficiaries (CSV)</a>
        @if ($canManage)<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editProgrammeModal"><i class="bi bi-pencil me-1"></i> Edit</button>@endif
    </div>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Beneficiaries</div><div class="h5 mb-0">{{ $people->count() }}@if ($programme->target_beneficiaries) <span class="text-muted fs-6">/ {{ $programme->target_beneficiaries }}</span>@endif</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Received a service</div><div class="h5 mb-0">{{ $served }}</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Value of services</div><div class="h5 mb-0">{{ formatNaira($invoiceTotal) }}</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Sponsor invoice</div>
        <div class="h5 mb-0">{{ $programme->order->order_number ?? '—' }}</div></div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Services delivered</div>
            @forelse ($totals as $t)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $t->product->name ?? '—' }} <span class="text-muted">({{ $t->people }} people)</span></span>
                    <span>×{{ rtrim(rtrim((string) $t->qty, '0'), '.') }}</span>
                </div>
            @empty
                <div class="text-muted small">Nothing recorded yet.</div>
            @endforelse

            @if ($canManage)
                @if (! $programme->order_id)
                    <form method="POST" action="{{ route('company.pharma.outreach.invoice', ['company' => $company->slug, 'programme' => $programme->id]) }}" class="mt-3">@csrf
                        <button class="btn btn-primary w-100" @disabled($totals->isEmpty() || ! $programme->sponsor_contact_id)
                            onclick="return confirm('Create one invoice for the sponsor from these services?')">Invoice sponsor ({{ formatNaira($invoiceTotal) }})</button>
                        @if (! $programme->sponsor_contact_id)<div class="form-text">Set the sponsor first (Edit).</div>@endif
                    </form>
                @else
                    <div class="small text-muted mt-3">Invoiced as {{ $programme->order->order_number }}. Record the sponsor's payments on Payments.</div>
                @endif
            @endif
        </div></div>

        @if ($canManage)
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Add beneficiaries</div>
            <form method="POST" action="{{ route('company.pharma.outreach.beneficiaries.store', ['company' => $company->slug, 'programme' => $programme->id]) }}">@csrf
                <textarea name="lines" class="form-control" rows="6" required placeholder="One person per line:&#10;Name, phone, age, gender (m/f), location&#10;Amina Bello, 0803..., 34, f, Karshi&#10;Musa Ali"></textarea>
                <div class="form-text">Only the name is required. Paste a list from a spreadsheet (tab-separated also works).</div>
                <button class="btn btn-outline-primary w-100 mt-2">Add to list</button>
            </form>
        </div></div>
        @endif
    </div>

    <div class="col-lg-8">
        <form method="POST" action="{{ route('company.pharma.outreach.services.store', ['company' => $company->slug, 'programme' => $programme->id]) }}">@csrf
        <div class="card border-0 shadow-sm">
            @if ($canManage)
            <div class="card-body border-bottom">
                <div class="small fw-semibold mb-2">Record a service for the people ticked below</div>
                <div class="row g-2">
                    <div class="col-md-5"><select name="product_id" class="form-select form-select-sm" required><option value="">— Service —</option>@foreach ($services as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ formatNaira($s->unit_price) }})</option>@endforeach</select></div>
                    <div class="col-md-2"><input type="number" name="quantity" min="0.01" step="0.01" value="1" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><input type="date" name="given_on" class="form-control form-control-sm" value="{{ today()->format('Y-m-d') }}"></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Record</button></div>
                </div>
                @if ($services->isEmpty())<div class="small text-danger mt-1">No services in the catalogue yet. Tick "This is a service" on a product first.</div>@endif
            </div>
            @endif
            <div class="table-responsive" style="max-height: 560px">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr>@if ($canManage)<th style="width:32px"><input type="checkbox" id="checkAll"></th>@endif<th>Name</th><th>Phone</th><th>Age/Sex</th><th>Services received</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($people as $b)
                        <tr>
                            @if ($canManage)<td><input type="checkbox" class="pick" name="beneficiary_ids[]" value="{{ $b->id }}"></td>@endif
                            <td class="fw-semibold">{{ $b->name }}@if ($b->location)<div class="small text-muted">{{ $b->location }}</div>@endif</td>
                            <td>{{ $b->phone ?: '—' }}</td>
                            <td>{{ $b->age ?: '—' }}{{ $b->gender ? ' / ' . strtoupper(substr($b->gender, 0, 1)) : '' }}</td>
                            <td class="small">
                                @forelse ($b->services as $s)
                                    <span class="badge text-bg-light border">{{ $s->product->name ?? '' }} ×{{ rtrim(rtrim((string) $s->quantity, '0'), '.') }}</span>
                                @empty <span class="text-muted">—</span> @endforelse
                            </td>
                            <td class="text-end">@if ($canManage)
                                <button type="submit" class="btn btn-link btn-sm text-danger p-0" formmethod="POST" formnovalidate
                                    formaction="{{ route('company.pharma.outreach.beneficiaries.remove', ['company' => $company->slug, 'programme' => $programme->id, 'beneficiary' => $b->id]) }}"
                                    onclick="if (!confirm('Remove {{ addslashes($b->name) }} and what they received?')) { return false; } document.getElementById('delMethod').disabled = false;">Remove</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">No beneficiaries yet. Paste the list on the left.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <input type="hidden" name="_method" value="DELETE" id="delMethod" disabled>
        </form>
    </div>
</div>

@if ($canManage)
<div class="modal fade" id="editProgrammeModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" action="{{ route('company.pharma.outreach.update', ['company' => $company->slug, 'programme' => $programme->id]) }}">@csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title">Edit programme</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">@include('company.pharma._programme-fields', ['programme' => $programme, 'contacts' => $contacts, 'stat' => $stat])</div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form></div></div></div>
@endif
@endsection

@push('scripts')
<script>
    var all = document.getElementById('checkAll');
    if (all) { all.addEventListener('change', function () { document.querySelectorAll('.pick').forEach(function (c) { c.checked = all.checked; }); }); }
</script>
@endpush
