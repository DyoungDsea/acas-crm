@extends('layouts.app')

@section('title', 'Shipments')

@section('content')
@php $badge = ['sourcing' => 'secondary', 'ordered' => 'info', 'in_transit' => 'primary', 'at_customs' => 'warning', 'cleared' => 'success', 'delivered' => 'dark']; @endphp
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Shipments</h1>
        <p class="text-muted small mb-0">Import and export shipments, their customs progress and the documents kept for each.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newSh">+ New shipment</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newSh"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.shipments.store', ['company' => $company->slug]) }}">@csrf
        @include('company.kezong._shipment-fields', ['s' => null])
        <button class="btn btn-primary btn-sm mt-3">Create shipment</button>
    </form>
</div></div></div>

<div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="{{ route('company.shipments.index', ['company' => $company->slug]) }}" class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-secondary' }}">All</a>
    @foreach ($statuses as $k => $v)
        <a href="{{ route('company.shipments.index', ['company' => $company->slug, 'status' => $k]) }}" class="btn btn-sm {{ request('status') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $v }}</a>
    @endforeach
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Shipment</th><th>Direction</th><th>PO</th><th>Supplier</th><th>Agent</th><th>ETA</th><th>Docs</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($shipments as $s)
            <tr>
                <td><a href="{{ route('company.shipments.show', ['company' => $company->slug, 'shipment' => $s->id]) }}" class="fw-semibold text-decoration-none">{{ $s->reference }}</a></td>
                <td class="text-capitalize">{{ $s->direction }}</td>
                <td>{{ $s->purchaseOrder->po_number ?? '—' }}</td>
                <td>{{ $s->supplier->name ?? '—' }}</td>
                <td>{{ $s->agent->name ?? '—' }}</td>
                <td>{{ $s->eta?->format('d M Y') ?? '—' }}</td>
                <td>{{ $s->documents->pluck('doc_type')->unique()->count() }}/{{ count(\App\Models\Shipment::DOC_TYPES) - 1 }}</td>
                <td><span class="badge text-bg-{{ $badge[$s->status] ?? 'secondary' }}">{{ $statuses[$s->status] ?? $s->status }}</span></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted text-center py-4">No shipments yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $shipments->links() }}</div>
@endsection
