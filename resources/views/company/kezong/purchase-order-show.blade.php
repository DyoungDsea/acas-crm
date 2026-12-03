@extends('layouts.app')

@section('title', $po->po_number)

@section('content')
@php
    $rate = (float) $po->exchange_rate;
    $goods = $po->goodsTotal();
    $goodsNgn = $po->goodsTotalNgn();
    $costs = $po->costsTotalNgn();
    $badge = ['draft' => 'secondary', 'ordered' => 'info', 'partially_received' => 'warning', 'received' => 'success', 'cancelled' => 'dark'];
    $canReceive = in_array($po->status, ['ordered', 'partially_received'], true);
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp

<div class="mb-3">
    <a href="{{ route('company.purchase-orders.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Purchase orders</a>
    <h1 class="h4 mb-1 mt-1">{{ $po->po_number }} <span class="badge text-bg-{{ $badge[$po->status] ?? 'secondary' }} fs-6">{{ \App\Models\PurchaseOrder::STATUSES[$po->status] ?? $po->status }}</span></h1>
    <p class="text-muted small mb-0">{{ $po->supplier->name ?? '' }} · {{ $po->currency }}@if ($po->currency !== 'NGN') at ₦{{ number_format($rate, 2) }}@endif @if ($po->origin_country) · from {{ $po->origin_country }}@endif @if ($po->expected_on) · expected {{ $po->expected_on->format('d M Y') }}@endif @if ($po->reference) · ref {{ $po->reference }}@endif</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-3">
    @foreach ([
        ['Goods (' . $po->currency . ')', number_format($goods, 2)],
        ['Goods in naira', formatNaira($goodsNgn)],
        ['Landed costs', formatNaira($costs)],
        ['Total landed cost', formatNaira($goodsNgn + $costs)],
        ['Paid to supplier (' . $po->currency . ')', number_format($po->paidTotal(), 2)],
        ['Still owed (' . $po->currency . ')', number_format($po->balance(), 2)],
    ] as [$l, $v])
        <div class="col-6 col-md-2"><div class="card border-0 shadow-sm h-100"><div class="card-body py-2"><div class="text-muted small">{{ $l }}</div><div class="fw-semibold">{{ $v }}</div></div></div></div>
    @endforeach
</div>

<div class="d-flex gap-2 mb-3 flex-wrap">
    @if ($po->status === 'draft')
        <form method="POST" action="{{ route('company.purchase-orders.place', ['company' => $company->slug, 'po' => $po->id]) }}">@csrf<button class="btn btn-primary btn-sm">Mark as ordered</button></form>
    @endif
    @if (in_array($po->status, ['draft', 'ordered'], true))
        <form method="POST" action="{{ route('company.purchase-orders.cancel', ['company' => $company->slug, 'po' => $po->id]) }}" onsubmit="return confirm('Cancel this purchase order?')">@csrf<button class="btn btn-outline-danger btn-sm">Cancel PO</button></form>
    @endif
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Lines</div>
            <form method="POST" action="{{ route('company.purchase-orders.receive', ['company' => $company->slug, 'po' => $po->id]) }}">@csrf
            <div class="table-responsive"><table class="table table-sm align-middle mb-2">
                <thead><tr><th>Item</th><th class="text-end">Ordered</th><th class="text-end">Price</th><th class="text-end">Received</th><th class="text-end">Landed ₦ / unit</th>@if ($canReceive)<th style="width:110px">Receive now</th>@endif</tr></thead>
                <tbody>
                @foreach ($po->items as $i)
                    @php $left = (float) $i->quantity - (float) $i->received_qty; @endphp
                    <tr>
                        <td>{{ $i->description }}<div class="small text-muted">{{ $i->product ? 'Goes to stock: ' . $i->product->name : 'Not stocked (customer goods)' }}</div></td>
                        <td class="text-end">{{ $n($i->quantity) }}</td>
                        <td class="text-end">{{ number_format((float) $i->unit_price, 2) }}</td>
                        <td class="text-end">{{ $n($i->received_qty) }}</td>
                        <td class="text-end">{{ formatNaira($landed[$i->id] ?? 0, 2) }}</td>
                        @if ($canReceive)<td>@if ($left > 0)<input type="number" step="0.01" min="0" max="{{ $left }}" name="qty[{{ $i->id }}]" value="{{ $left }}" class="form-control form-control-sm">@else<span class="small text-muted">Done</span>@endif</td>@endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @if ($canReceive)<button class="btn btn-success btn-sm">Receive goods</button> <span class="small text-muted ms-2">Product lines are added to stock at the landed cost shown.</span>@endif
            </form>
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Shipments</div>
            @forelse ($po->shipments as $s)
                <div class="small border-bottom py-1"><a href="{{ route('company.shipments.show', ['company' => $company->slug, 'shipment' => $s->id]) }}" class="text-decoration-none">{{ $s->reference }}</a> · {{ \App\Models\Shipment::STATUSES[$s->status] ?? $s->status }}@if ($s->eta) · ETA {{ $s->eta->format('d M') }}@endif</div>
            @empty
                <div class="small text-muted">No shipment linked yet. Create one under Shipments and pick this PO.</div>
            @endforelse
        </div></div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Landed costs (₦)</div>
            @foreach ($po->costs as $c)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $costTypes[$c->cost_type] ?? $c->cost_type }}@if ($c->party) · {{ $c->party->name }}@endif @if ($c->note)<span class="text-muted"> — {{ $c->note }}</span>@endif</span>
                    <span>{{ formatNaira($c->amount_ngn, 2) }}</span>
                </div>
            @endforeach
            @unless ($po->status === 'cancelled')
            <form method="POST" action="{{ route('company.purchase-orders.costs.store', ['company' => $company->slug, 'po' => $po->id]) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><select name="cost_type" class="form-select form-select-sm">@foreach ($costTypes as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="col-6"><input type="number" step="0.01" name="amount_ngn" class="form-control form-control-sm" placeholder="Amount ₦" required></div>
                <div class="col-6"><select name="party_contact_id" class="form-select form-select-sm"><option value="">Agent / forwarder (optional)</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-6"><input type="date" name="incurred_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm"></div>
                <div class="col-12"><input name="note" class="form-control form-control-sm" placeholder="Note"></div>
                <div class="col-12"><button class="btn btn-outline-primary btn-sm">Add cost</button></div>
            </form>
            @endunless
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Supplier payments</div>
            @foreach ($po->payments as $p)
                <div class="d-flex justify-content-between small border-bottom py-1">
                    <span>{{ $p->paid_on->format('d M Y') }} · {{ $p->method ?: 'payment' }} @if ($p->reference)<span class="text-muted">· {{ $p->reference }}</span>@endif</span>
                    <span>{{ $po->currency }} {{ number_format((float) $p->amount, 2) }} <span class="text-muted">({{ formatNaira($p->amount_ngn) }})</span></span>
                </div>
            @endforeach
            @unless ($po->status === 'cancelled')
            <form method="POST" action="{{ route('company.purchase-orders.payments.store', ['company' => $company->slug, 'po' => $po->id]) }}" class="row g-2 mt-1">@csrf
                <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount ({{ $po->currency }})" required></div>
                <div class="col-6"><input type="number" step="0.000001" name="exchange_rate" class="form-control form-control-sm" placeholder="Rate paid at" @disabled($po->currency === 'NGN')></div>
                <div class="col-6"><input name="method" class="form-control form-control-sm" placeholder="Method (transfer…)"></div>
                <div class="col-6"><input name="reference" class="form-control form-control-sm" placeholder="Reference"></div>
                <div class="col-6"><input type="date" name="paid_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm"></div>
                <div class="col-6"><button class="btn btn-outline-primary btn-sm w-100">Record payment</button></div>
            </form>
            @endunless
        </div></div>
    </div>
</div>
@endsection
