@extends('layouts.app')

@section('title', $sr->request_number)

@section('content')
@php
    $r = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $locked = (bool) ($sr->order_id || $sr->purchase_order_id);
    $closed = in_array($sr->status, ['closed', 'cancelled'], true);
    $invoiceTotal = collect($lines)->sum(fn ($l) => $l['qty'] * $l['price']);
@endphp

<div class="mb-3">
    <a href="{{ route('company.sourcing.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Sourcing requests</a>
    <h1 class="h4 mb-1 mt-1">{{ $sr->request_number }} · {{ $sr->title }}</h1>
    <p class="text-muted small mb-0">{{ $sr->customer->name ?? '' }} · {{ $r($sr->quantity) }} {{ $sr->unit }}@if ($sr->target_price_ngn) · target {{ formatNaira($sr->target_price_ngn) }} each @endif @if ($sr->needed_by) · needed by {{ $sr->needed_by->format('d M Y') }}@endif</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Supplier quotes</div>
            <div class="table-responsive"><table class="table table-sm align-middle">
                <thead><tr><th>Supplier</th><th class="text-end">Price</th><th class="text-end">Rate</th><th class="text-end">₦ / unit</th><th class="text-end">₦ total</th><th>Lead time</th><th></th></tr></thead>
                <tbody>
                @forelse ($sr->quotes as $q)
                    <tr class="{{ $sr->chosen_quote_id === $q->id ? 'table-success' : '' }}">
                        <td>{{ $q->supplier->name ?? '—' }}<div class="small text-muted">{{ $q->origin_country }} @if ($q->valid_until) · valid to {{ $q->valid_until->format('d M') }}@endif</div></td>
                        <td class="text-end">{{ $q->currency }} {{ number_format((float) $q->unit_price, 2) }}</td>
                        <td class="text-end">{{ $q->currency === 'NGN' ? '—' : number_format((float) $q->exchange_rate, 2) }}</td>
                        <td class="text-end">{{ formatNaira($q->unitPriceNgn()) }}</td>
                        <td class="text-end">{{ formatNaira($q->unitPriceNgn() * (float) $sr->quantity) }}</td>
                        <td>{{ $q->lead_time_days !== null ? $q->lead_time_days . ' d' : '—' }}</td>
                        <td class="text-end">
                            @if ($sr->chosen_quote_id === $q->id)<span class="badge text-bg-success">Chosen</span>
                            @elseif (! $locked && ! $closed)
                                <form method="POST" action="{{ route('company.sourcing.choose', ['company' => $company->slug, 'sourcing' => $sr->id, 'quote' => $q->id]) }}">@csrf<button class="btn btn-outline-primary btn-sm">Choose</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted small">No quotes yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>

            @unless ($closed)
            <details class="mt-2"><summary class="small fw-semibold" style="cursor:pointer">+ Add a supplier quote</summary>
                <form method="POST" action="{{ route('company.sourcing.quotes.store', ['company' => $company->slug, 'sourcing' => $sr->id]) }}" class="row g-2 mt-1">@csrf
                    <div class="col-md-4"><label class="form-label small">Supplier</label>
                        <select name="supplier_contact_id" class="form-select form-select-sm" required><option value="">Choose…</option>
                            @foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                        <div class="form-text">Suppliers are contacts of type Vendor or Partner.</div></div>
                    <div class="col-md-2"><label class="form-label small">Currency</label>
                        <select name="currency" class="form-select form-select-sm">@foreach ($currencies as $k => $v)<option value="{{ $k }}">{{ $k }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label small">Unit price</label><input type="number" step="0.01" name="unit_price" class="form-control form-control-sm" required></div>
                    <div class="col-md-3"><label class="form-label small">Rate (blank = today's)</label><input type="number" step="0.000001" name="exchange_rate" class="form-control form-control-sm" placeholder="auto"></div>
                    <div class="col-md-3"><label class="form-label small">Lead time (days)</label><input type="number" name="lead_time_days" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small">Origin country</label><input name="origin_country" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small">Valid until</label><input type="date" name="valid_until" class="form-control form-control-sm"></div>
                    <div class="col-md-3"><label class="form-label small">Notes</label><input name="notes" class="form-control form-control-sm"></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm">Add quote</button></div>
                </form>
            </details>
            @endunless
        </div></div>

        @if ($sr->chosenQuote)
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">What the customer will be billed</div>
            <table class="table table-sm mb-2">
                <tbody>
                @foreach ($lines as $l)
                    <tr><td>{{ $l['description'] }}</td><td class="text-end">{{ $r($l['qty']) }} × {{ formatNaira($l['price'], 2) }}</td><td class="text-end">{{ formatNaira($l['qty'] * $l['price'], 2) }}</td></tr>
                @endforeach
                <tr class="fw-semibold"><td colspan="2">Total</td><td class="text-end">{{ formatNaira($invoiceTotal, 2) }}</td></tr>
                </tbody>
            </table>
            <div class="d-flex gap-2 flex-wrap">
                @if ($sr->order_id)
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('company.orders.index', ['company' => $company->slug]) }}">Customer order {{ $sr->order->order_number ?? '' }}</a>
                @elseif (! $closed)
                    <form method="POST" action="{{ route('company.sourcing.order', ['company' => $company->slug, 'sourcing' => $sr->id]) }}" onsubmit="return confirm('Create the customer order for {{ formatNaira($invoiceTotal, 2) }}?')">@csrf<button class="btn btn-primary btn-sm">Create customer order</button></form>
                @endif
                @if ($sr->purchase_order_id)
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('company.purchase-orders.show', ['company' => $company->slug, 'po' => $sr->purchase_order_id]) }}">Purchase order {{ $sr->purchaseOrder->po_number ?? '' }}</a>
                @elseif (! $closed)
                    <form method="POST" action="{{ route('company.sourcing.po', ['company' => $company->slug, 'sourcing' => $sr->id]) }}">@csrf<button class="btn btn-outline-primary btn-sm">Raise purchase order</button></form>
                @endif
            </div>
        </div></div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Fee &amp; status</div>
            <form method="POST" action="{{ route('company.sourcing.update', ['company' => $company->slug, 'sourcing' => $sr->id]) }}">@csrf @method('PUT')
                <div class="mb-2"><label class="form-label small">Fee</label>
                    <select name="fee_type" class="form-select form-select-sm" @disabled($sr->order_id)>@foreach ($feeTypes as $k => $v)<option value="{{ $k }}" @selected($sr->fee_type === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="mb-2"><label class="form-label small">Value</label><input type="number" step="0.01" min="0" name="fee_value" value="{{ $sr->fee_value }}" class="form-control form-control-sm" @disabled($sr->order_id)></div>
                @if ($sr->order_id)<input type="hidden" name="fee_type" value="{{ $sr->fee_type }}"><input type="hidden" name="fee_value" value="{{ $sr->fee_value }}">@endif
                <div class="mb-2"><label class="form-label small">Status</label>
                    <select name="status" class="form-select form-select-sm">@foreach ($statuses as $k => $v)<option value="{{ $k }}" @selected($sr->status === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label small">Notes</label><textarea name="notes" rows="3" class="form-control form-control-sm">{{ $sr->notes }}</textarea></div>
                <button class="btn btn-primary btn-sm">Save</button>
            </form>
            <hr>
            <div class="small text-muted">
                <div><strong>Fixed</strong>: goods at cost + a separate fee line.</div>
                <div><strong>% of goods</strong>: goods at cost + fee line of that % of the goods.</div>
                <div><strong>Markup</strong>: one goods line at cost plus the markup %.</div>
            </div>
            @if ($sr->description)<hr><div class="small">{{ $sr->description }}</div>@endif
        </div></div>
    </div>
</div>
@endsection
