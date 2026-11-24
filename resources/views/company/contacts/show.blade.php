@extends('layouts.app')

@section('title', $contact->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">{{ $contact->name }}
            @if ($contact->customer_type === 'corporate')<span class="badge text-bg-info-subtle text-info-emphasis">Corporate</span>@endif
        </h1>
        <p class="text-muted small mb-0">
            {{ $contact->phone ?: 'No phone' }} · {{ $contact->email ?: 'No email' }}
            @if ($contact->contact_person) · Contact: {{ $contact->contact_person }} @endif
            @if ($contact->location) · {{ $contact->location }} @endif
        </p>
    </div>
    <a href="{{ route('company.contacts.index', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Contacts
    </a>
</div>

<div class="row g-3 mb-4">
    @foreach ([['Orders', $orders->where('status', '!=', 'void')->count()], ['Total billed', formatNaira($totalBilled, 2)], ['Paid', formatNaira($totalPaid, 2)], ['Outstanding', formatNaira($totalOutstanding, 2)]] as [$label, $value])
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-5 fw-semibold">{{ $value }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent fw-semibold">Order history</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr><th>Order #</th><th>Date</th><th>Items</th><th>Total</th><th>Paid</th><th>Balance</th><th>Due</th><th>Status</th><th>Delivery</th></tr>
            </thead>
            <tbody>
                @forelse ($orders as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row->order_number }}</td>
                        <td>{{ $row->created_at->format('d M Y') }}</td>
                        <td>{{ $row->items->count() }}</td>
                        <td>{{ formatNaira($row->total_amount, 2) }}</td>
                        <td>{{ formatNaira($row->amountPaid(), 2) }}</td>
                        <td>{{ formatNaira($row->balanceDue(), 2) }}</td>
                        <td>{{ $row->due_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge text-bg-light border">{{ ucwords(str_replace('_', ' ', $row->status)) }}</span>
                            @if ($row->isOverdue())<span class="badge text-bg-danger">Overdue</span>@endif
                        </td>
                        <td>{{ $row->delivery ? $row->delivery->label() : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No orders for this customer yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
