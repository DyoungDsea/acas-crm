@extends('layouts.app')

@section('title', 'Returns & credit notes')

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Returns &amp; credit notes</h1>
    <p class="text-muted small mb-0">Goods a customer sent back. Start a return from the order (Orders page, "Return" button).</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Credit note</th><th>Order</th><th>Customer</th><th>Reason</th><th class="text-end">Credit</th><th class="text-end">Refunded</th></tr></thead>
        <tbody>
        @forelse ($notes as $n)
            <tr>
                <td><a href="{{ route('company.returns.show', ['company' => $company->slug, 'note' => $n->id]) }}" class="fw-semibold text-decoration-none">{{ $n->credit_number }}</a><div class="small text-muted">{{ $n->credit_date->format('d M Y') }}</div></td>
                <td>{{ $n->order->order_number ?? '—' }}</td>
                <td>{{ $n->order->contact->name ?? '—' }}</td>
                <td class="small">{{ $n->reason }}</td>
                <td class="text-end">{{ formatNaira($n->total_amount, 2) }}</td>
                <td class="text-end">{{ $n->refund_amount > 0 ? formatNaira($n->refund_amount, 2) : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted text-center py-4">No returns yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $notes->links() }}</div>
@endsection
