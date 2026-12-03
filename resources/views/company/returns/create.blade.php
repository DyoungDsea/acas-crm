@extends('layouts.app')

@section('title', 'Return for ' . $order->order_number)

@section('content')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="mb-3">
    <a href="{{ route('company.orders.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Orders</a>
    <h1 class="h4 mb-1 mt-1">Return against {{ $order->order_number }}</h1>
    <p class="text-muted small mb-0">{{ $order->contact->name ?? '' }} · order total {{ formatNaira($order->total_amount, 2) }} · paid {{ formatNaira($paid, 2) }}</p>
</div>

@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

@if ($hasInstalments)
    <div class="alert alert-warning">This order has an instalment schedule. Cancel or change the schedule first, then return the goods.</div>
@endif

<form method="POST" action="{{ route('company.returns.store', ['company' => $company->slug, 'order' => $order->id]) }}">@csrf
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Item</th><th class="text-end">Sold</th><th class="text-end">Can return</th><th class="text-end">Credit per unit</th><th style="width:130px">Return qty</th><th>Put back in stock</th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            @php $i = $r['item']; @endphp
            <tr>
                <td>{{ $i->description }}</td>
                <td class="text-end">{{ $n($i->quantity) }}</td>
                <td class="text-end">{{ $n($r['left']) }}</td>
                <td class="text-end">{{ formatNaira($r['net_price'], 2) }}</td>
                <td>@if ($r['left'] > 0)<input type="number" step="0.01" min="0" max="{{ $r['left'] }}" name="lines[{{ $i->id }}][qty]" value="{{ old('lines.' . $i->id . '.qty') }}" class="form-control form-control-sm">@else<span class="small text-muted">All returned</span>@endif</td>
                <td>@if ($r['stocked'] && $r['left'] > 0)
                    <input type="hidden" name="lines[{{ $i->id }}][restock]" value="0">
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="lines[{{ $i->id }}][restock]" value="1" id="rs{{ $i->id }}" @checked(old('lines.' . $i->id . '.restock', ! $pharmacy))><label class="form-check-label small" for="rs{{ $i->id }}">Restock</label></div>
                @else<span class="small text-muted">—</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="form-text mt-2">The credit is what the customer actually paid for the item, after any order discount and tax.@if ($pharmacy) Returned medicines are not restocked unless you tick Restock; only do that when the goods are sealed and in date.@endif Goods with serial numbers (solar equipment) must also be handled on the Serial units page.</div>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="row g-2">
        <div class="col-md-3"><label class="form-label small">Date</label><input type="date" name="credit_date" value="{{ old('credit_date', now()->toDateString()) }}" class="form-control form-control-sm" required></div>
        <div class="col-md-9"><label class="form-label small">Reason</label><input name="reason" value="{{ old('reason') }}" class="form-control form-control-sm" placeholder="Damaged, wrong item, customer changed mind…"></div>
        <div class="col-12"><div class="fw-semibold small mt-2">Refund (only if money is being handed back)</div></div>
        <div class="col-md-3"><label class="form-label small">Amount refunded (₦)</label><input type="number" step="0.01" min="0" name="refund_amount" value="{{ old('refund_amount') }}" class="form-control form-control-sm"></div>
        <div class="col-md-3"><label class="form-label small">Method</label><input name="refund_method" value="{{ old('refund_method') }}" class="form-control form-control-sm" placeholder="cash, transfer"></div>
        <div class="col-md-6"><label class="form-label small">Reference</label><input name="refund_reference" value="{{ old('refund_reference') }}" class="form-control form-control-sm"></div>
    </div>
    <div class="form-text mt-2">If the customer has not paid in full, the credit simply lowers what they owe. A refund can only be up to what they have paid beyond the new total.</div>
</div></div>

<button class="btn btn-primary" @disabled($hasInstalments)>Create credit note</button>
</form>
@endsection
