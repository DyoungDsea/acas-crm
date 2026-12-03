@extends('layouts.app')

@section('title', $note->credit_number)

@section('content')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <a href="{{ route('company.returns.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Returns</a>
        <h1 class="h4 mb-1 mt-1">Credit note {{ $note->credit_number }}</h1>
        <p class="text-muted small mb-0">{{ $note->credit_date->format('d M Y') }} · order {{ $note->order->order_number ?? '' }} · {{ $note->order->contact->name ?? '' }}</p>
    </div>
    <button class="btn btn-outline-secondary btn-sm d-print-none" onclick="window.print()">Print</button>
</div>

@if (session('status'))<div class="alert alert-success py-2 d-print-none">{{ session('status') }}</div>@endif

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-sm align-middle">
        <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Credit per unit</th><th class="text-end">Credit</th><th>Stock</th></tr></thead>
        <tbody>
        @foreach ($note->items as $i)
            <tr><td>{{ $i->orderItem->description ?? '' }}</td><td class="text-end">{{ $n($i->quantity) }}</td><td class="text-end">{{ formatNaira($i->unit_price, 2) }}</td><td class="text-end">{{ formatNaira($i->amount, 2) }}</td><td class="small">{{ $i->restocked ? 'Put back' : '—' }}</td></tr>
        @endforeach
        <tr class="fw-semibold"><td colspan="3">Total credit</td><td class="text-end">{{ formatNaira($note->total_amount, 2) }}</td><td></td></tr>
        </tbody>
    </table>
    @if ($note->reason)<div class="small mb-1"><strong>Reason:</strong> {{ $note->reason }}</div>@endif
    @if ($note->refund_amount > 0)<div class="small"><strong>Refunded:</strong> {{ formatNaira($note->refund_amount, 2) }}@if ($note->refund_method) by {{ $note->refund_method }}@endif @if ($note->refund_reference) · ref {{ $note->refund_reference }}@endif</div>@endif
    <div class="small text-muted mt-2">Prepared by {{ $note->creator->name ?? '—' }}</div>
</div></div>
@endsection
