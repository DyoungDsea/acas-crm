@extends('layouts.app')

@section('title', 'Purchase orders')

@section('content')
@php
    $badge = ['draft' => 'secondary', 'ordered' => 'info', 'partially_received' => 'warning', 'received' => 'success', 'cancelled' => 'dark'];
    $oldItems = old('items', [[], [], []]);
@endphp
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Purchase orders</h1>
        <p class="text-muted small mb-0">Orders to suppliers in NGN, USD, CNY, EUR or GBP. Add freight, duty and clearing costs, and goods go into stock at their landed cost when received.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newPo">+ New purchase order</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newPo"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.purchase-orders.store', ['company' => $company->slug]) }}">@csrf
        <div class="row g-2 mb-2">
            <div class="col-md-4"><label class="form-label small">Supplier</label>
                <select name="supplier_contact_id" class="form-select form-select-sm" required><option value="">Choose…</option>
                    @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_contact_id') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Currency</label>
                <select name="currency" class="form-select form-select-sm">@foreach ($currencies as $k => $v)<option value="{{ $k }}" @selected(old('currency', 'USD') === $k)>{{ $k }}{{ $k !== 'NGN' && $rates[$k] ? ' (₦' . number_format($rates[$k], 2) . ')' : '' }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label small">Rate (blank = today's)</label><input type="number" step="0.000001" name="exchange_rate" value="{{ old('exchange_rate') }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Ordered on</label><input type="date" name="ordered_on" value="{{ old('ordered_on') }}" class="form-control form-control-sm"></div>
            <div class="col-md-2"><label class="form-label small">Expected on</label><input type="date" name="expected_on" value="{{ old('expected_on') }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small">Origin country</label><input name="origin_country" value="{{ old('origin_country') }}" class="form-control form-control-sm"></div>
            <div class="col-md-3"><label class="form-label small">Reference</label><input name="reference" value="{{ old('reference') }}" class="form-control form-control-sm"></div>
        </div>
        <table class="table table-sm align-middle mb-2">
            <thead><tr><th style="width:28%">Product (to stock)</th><th>Description</th><th style="width:120px">Qty</th><th style="width:150px">Unit price</th></tr></thead>
            <tbody>
            @foreach ($oldItems as $i => $it)
                <tr>
                    <td><select name="items[{{ $i }}][product_id]" class="form-select form-select-sm"><option value="">— not stocked —</option>
                        @foreach ($products as $p)<option value="{{ $p->id }}" @selected(($it['product_id'] ?? '') === $p->id)>{{ $p->name }}</option>@endforeach</select></td>
                    <td><input name="items[{{ $i }}][description]" value="{{ $it['description'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><input type="number" step="0.01" name="items[{{ $i }}][quantity]" value="{{ $it['quantity'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><input type="number" step="0.01" name="items[{{ $i }}][unit_price]" value="{{ $it['unit_price'] ?? '' }}" class="form-control form-control-sm"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="form-text mb-2">Pick a product to put the goods into stock when received. Leave it empty for goods bought for a customer. Empty rows are ignored.</div>
        <textarea name="notes" rows="2" class="form-control form-control-sm mb-2" placeholder="Notes">{{ old('notes') }}</textarea>
        <button class="btn btn-primary btn-sm">Save as draft</button>
    </form>
</div></div></div>

<div class="mb-3 d-flex gap-2 flex-wrap">
    <a href="{{ route('company.purchase-orders.index', ['company' => $company->slug]) }}" class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-secondary' }}">All</a>
    @foreach ($statuses as $k => $v)
        <a href="{{ route('company.purchase-orders.index', ['company' => $company->slug, 'status' => $k]) }}" class="btn btn-sm {{ request('status') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $v }}</a>
    @endforeach
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>PO</th><th>Supplier</th><th class="text-end">Goods</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Expected</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($orders as $o)
            <tr>
                <td><a href="{{ route('company.purchase-orders.show', ['company' => $company->slug, 'po' => $o->id]) }}" class="fw-semibold text-decoration-none">{{ $o->po_number }}</a></td>
                <td>{{ $o->supplier->name ?? '—' }}</td>
                <td class="text-end">{{ $o->currency }} {{ number_format($o->goodsTotal(), 2) }}</td>
                <td class="text-end">{{ number_format($o->paidTotal(), 2) }}</td>
                <td class="text-end {{ $o->balance() > 0 && $o->status !== 'cancelled' ? 'text-danger' : '' }}">{{ number_format($o->balance(), 2) }}</td>
                <td>{{ $o->expected_on?->format('d M Y') ?? '—' }}</td>
                <td><span class="badge text-bg-{{ $badge[$o->status] ?? 'secondary' }}">{{ $statuses[$o->status] ?? $o->status }}</span></td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted text-center py-4">No purchase orders yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $orders->links() }}</div>
@endsection
