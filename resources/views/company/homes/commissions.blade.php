@extends('layouts.app')

@section('title', 'Agent commissions')

@section('content')
@php
    $canManage = auth()->user()->can('commissions.manage');
    $badge = ['pending' => 'warning', 'approved' => 'info', 'paid' => 'success', 'cancelled' => 'secondary'];
@endphp

<div class="mb-4">
    <h1 class="h4 mb-1">Agent commissions</h1>
    <p class="text-muted small mb-0">Accrued when a sale is created with an agent and a commission rate. Approve, then mark as paid once finance has paid the agent.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

@if ($byAgent->isNotEmpty())
<div class="row g-3 mb-4">
    @foreach ($byAgent as $a)
        <div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold">{{ $a['name'] }}</div>
            <div class="small text-muted">{{ $a['sales'] }} sale(s)</div>
            <div class="mt-1">Owed <strong>{{ formatNaira($a['owed'], 2) }}</strong></div>
            <div class="small text-muted">Paid {{ formatNaira($a['paid'], 2) }}</div>
        </div></div></div>
    @endforeach
</div>
@endif

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-3"><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All statuses</option>
        @foreach (\App\Models\AgentCommission::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><select name="agent" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All agents</option>
        @foreach ($agents as $a)<option value="{{ $a->id }}" @selected(($filters['agent'] ?? '') === $a->id)>{{ $a->name }}</option>@endforeach</select></div>
</form>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Date</th><th>Agent</th><th>Sale</th><th class="text-end">Base</th><th class="text-end">Rate</th><th class="text-end">Commission</th><th class="text-end">Customer has paid</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $c)
            @php $paidPct = $c->order && (float) $c->order->total_amount > 0 ? round($c->order->amountPaid() / (float) $c->order->total_amount * 100) : 0; @endphp
            <tr>
                <td>{{ $c->created_at->format('d M Y') }}</td>
                <td>{{ $c->agent->name ?? '—' }}</td>
                <td>{{ $c->order->order_number ?? '—' }}<div class="small text-muted">{{ $c->order->contact->name ?? '' }} · {{ $c->unit->unit_label ?? '' }}</div></td>
                <td class="text-end">{{ formatNaira($c->base_amount) }}</td>
                <td class="text-end">{{ rtrim(rtrim($c->rate_percent, '0'), '.') }}%</td>
                <td class="text-end fw-semibold">{{ formatNaira($c->amount, 2) }}</td>
                <td class="text-end">{{ $paidPct }}%</td>
                <td><span class="badge text-bg-{{ $badge[$c->status] ?? 'light' }}">{{ \App\Models\AgentCommission::STATUSES[$c->status] ?? $c->status }}</span></td>
                <td class="text-end text-nowrap">
                    @if ($canManage)
                        @if ($c->status === 'pending')
                            <form method="POST" class="d-inline" action="{{ route('company.homes.commissions.approve', ['company' => $company->slug, 'commission' => $c->id]) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-success">Approve</button></form>
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-rate" data-id="{{ $c->id }}" data-rate="{{ $c->rate_percent }}">Rate</button>
                        @elseif ($c->status === 'approved')
                            <form method="POST" class="d-inline" action="{{ route('company.homes.commissions.pay', ['company' => $company->slug, 'commission' => $c->id]) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-success" onclick="return confirm('Mark this commission as paid?')">Mark paid</button></form>
                        @endif
                        @if (in_array($c->status, ['pending', 'approved'], true))
                            <button type="button" class="btn btn-sm btn-outline-danger btn-cancel-c" data-id="{{ $c->id }}">Cancel</button>
                        @endif
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-muted">No commissions yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>

@if ($canManage)
<div class="modal fade" id="rateModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-sm"><div class="modal-content">
    <form method="POST" id="rateForm" action="">@csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title">Change rate</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><label class="form-label">Commission %</label><input type="number" min="0" max="100" step="0.01" name="rate_percent" id="rateInput" class="form-control" required></div>
        <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
    </form></div></div></div>
<div class="modal fade" id="cancelCModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="cancelCForm" action="">@csrf @method('PATCH')
        <div class="modal-header"><h5 class="modal-title">Cancel commission</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><label class="form-label">Reason</label><textarea name="notes" class="form-control" rows="2" required></textarea></div>
        <div class="modal-footer"><button class="btn btn-danger">Cancel commission</button></div>
    </form></div></div></div>
@endif
@endsection

@push('scripts')
@if ($canManage)
<script>
(function () {
    var base = @json(url($company->slug . '/homes/commissions'));
    document.querySelectorAll('.btn-rate').forEach(function (b) { b.addEventListener('click', function () {
        document.getElementById('rateForm').action = base + '/' + b.dataset.id; document.getElementById('rateInput').value = b.dataset.rate;
        new bootstrap.Modal(document.getElementById('rateModal')).show(); }); });
    document.querySelectorAll('.btn-cancel-c').forEach(function (b) { b.addEventListener('click', function () {
        document.getElementById('cancelCForm').action = base + '/' + b.dataset.id + '/cancel';
        new bootstrap.Modal(document.getElementById('cancelCModal')).show(); }); });
})();
</script>
@endif
@endpush
