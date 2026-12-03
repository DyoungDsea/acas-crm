@extends('layouts.app')

@section('title', 'Reservations')

@section('content')
@php
    $canManage = auth()->user()->can('homes.manage');
    $canExtend = auth()->user()->can('homes.extend');
    $badge = ['provisional' => 'warning', 'confirmed' => 'success', 'sold' => 'primary', 'expired' => 'secondary', 'cancelled' => 'dark'];
    $label = ['provisional' => 'Provisional (48 h)', 'confirmed' => 'Confirmed', 'sold' => 'Sold', 'expired' => 'Expired', 'cancelled' => 'Cancelled'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Reservations</h1>
        <p class="text-muted small mb-0">A provisional hold lasts {{ \App\Models\PropertyReservation::HOLD_HOURS }} hours with no payment. Confirm it with a fee to keep the unit; then sell it.</p>
    </div>
    @if ($canManage)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#reserveModal"><i class="bi bi-plus-lg me-1"></i> Reserve a unit</button>
    @endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Unit</th><th>Buyer</th><th>Agent</th><th>Status</th><th>Hold</th><th class="text-end">Fee</th><th></th></tr></thead>
            <tbody>
            @forelse ($reservations as $r)
                <tr>
                    <td class="fw-semibold">{{ $r->unit->property->title ?? '' }} · {{ $r->unit->unit_label }}
                        <div class="small text-muted">{{ $r->unit->sale_price !== null ? formatNaira($r->unit->sale_price) : '' }}</div></td>
                    <td>{{ $r->contact->name ?? '—' }}</td>
                    <td>{{ $r->agent->name ?? '—' }}</td>
                    <td><span class="badge text-bg-{{ $badge[$r->status] ?? 'light' }}">{{ $label[$r->status] ?? $r->status }}</span>
                        @if ($r->extensions)<div class="small text-muted">extended {{ $r->extensions }}×</div>@endif</td>
                    <td class="small">
                        @if ($r->status === 'provisional' && $r->expires_at)
                            <span class="{{ now()->diffInHours($r->expires_at, false) < 6 ? 'text-danger' : '' }}">expires {{ $r->expires_at->diffForHumans() }}</span>
                            <div class="text-muted">{{ $r->expires_at->format('d M, H:i') }}</div>
                        @elseif ($r->status === 'confirmed')
                            held since {{ optional($r->confirmed_at)->format('d M Y') }}
                        @elseif ($r->status === 'sold' && $r->order)
                            {{ $r->order->order_number }}
                        @elseif ($r->status === 'cancelled')
                            <span class="text-muted">{{ $r->cancel_reason }}</span>
                        @else — @endif
                    </td>
                    <td class="text-end">{{ $r->fee_amount > 0 ? formatNaira($r->fee_amount, 2) : '—' }}</td>
                    <td class="text-end text-nowrap">
                        @if ($canManage && $r->status === 'provisional')
                            <button class="btn btn-sm btn-success btn-confirm" data-id="{{ $r->id }}" data-name="{{ $r->unit->unit_label }}">Confirm</button>
                        @endif
                        @if ($canManage && $r->status === 'confirmed')
                            <button class="btn btn-sm btn-primary btn-sell" data-id="{{ $r->id }}" data-name="{{ $r->unit->unit_label }}"
                                data-price="{{ $r->unit->sale_price }}" data-exempt="{{ $r->unit->vat_exempt ? 1 : 0 }}" data-fee="{{ $r->fee_amount }}" data-agent="{{ $r->agent_id }}">Sell</button>
                        @endif
                        @if ($canExtend && in_array($r->status, ['provisional', 'expired'], true))
                            <button class="btn btn-sm btn-outline-secondary btn-extend" data-id="{{ $r->id }}" data-name="{{ $r->unit->unit_label }}">Extend</button>
                        @endif
                        @if ($canManage && in_array($r->status, ['provisional', 'confirmed'], true))
                            <button class="btn btn-sm btn-outline-danger btn-cancel" data-id="{{ $r->id }}" data-name="{{ $r->unit->unit_label }}" data-fee="{{ $r->fee_amount }}">Cancel</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted">No reservations yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($canManage)
{{-- Reserve --}}
<div class="modal fade" id="reserveModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" action="{{ route('company.homes.reservations.store', ['company' => $company->slug]) }}">@csrf
        <div class="modal-header"><h5 class="modal-title">Reserve a unit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="mb-3"><label class="form-label">Unit</label>
                <select name="property_unit_id" class="form-select" required>
                    <option value="">— Select an available unit —</option>
                    @foreach ($availableUnits as $u)<option value="{{ $u->id }}" @selected(old('property_unit_id') === $u->id)>{{ $u->property->title }} · {{ $u->unit_label }} — {{ formatNaira($u->sale_price) }}</option>@endforeach
                </select></div>
            <div class="mb-3"><label class="form-label">Buyer</label>
                <select name="contact_id" class="form-select" required><option value="">— Select a contact —</option>
                    @foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select></div>
            <div class="mb-3"><label class="form-label">Agent</label>
                <select name="agent_id" class="form-select"><option value="">— None —</option>
                    @foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                </select></div>
            <div class="mb-1"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Hold for {{ \App\Models\PropertyReservation::HOLD_HOURS }} hours</button></div>
    </form></div></div></div>

{{-- Confirm with fee --}}
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="confirmForm" action="">@csrf @method('PATCH')
        <div class="modal-header"><h5 class="modal-title" id="confirmTitle">Confirm reservation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row"><div class="col-md-6 mb-3"><label class="form-label">Fee / deposit (₦)</label><input type="number" min="0.01" step="0.01" name="fee_amount" class="form-control" required></div>
            <div class="col-md-6 mb-3"><label class="form-label">Method</label><select name="fee_method" class="form-select"><option value="transfer">Transfer</option><option value="cash">Cash</option><option value="pos">POS</option><option value="cheque">Cheque</option></select></div></div>
            <div class="mb-1"><label class="form-label">Reference</label><input type="text" name="fee_reference" class="form-control"></div>
            <div class="form-text mt-2">The fee becomes the first payment (with a receipt) when the unit is sold.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-success">Confirm</button></div>
    </form></div></div></div>

{{-- Sell --}}
<div class="modal fade" id="sellModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="sellForm" action="">@csrf
        <div class="modal-header"><h5 class="modal-title" id="sellTitle">Sell</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="alert alert-light border py-2 small" id="sellSummary"></div>
            <div class="row"><div class="col-md-6 mb-3"><label class="form-label">Discount (₦)</label><input type="number" min="0" step="0.01" name="discount_amount" class="form-control" value="0"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Balance due by</label><input type="date" name="due_date" class="form-control"></div></div>
            <div class="row"><div class="col-md-8 mb-3"><label class="form-label">Agent</label>
                <select name="agent_id" id="sellAgent" class="form-select"><option value="">— None —</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div class="col-md-4 mb-3"><label class="form-label">Commission %</label><input type="number" min="0" max="100" step="0.01" name="commission_percent" class="form-control" placeholder="0"></div></div>
            <div class="mb-1"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-primary">Create sale</button></div>
    </form></div></div></div>

{{-- Cancel --}}
<div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="cancelForm" action="">@csrf @method('PATCH')
        <div class="modal-header"><h5 class="modal-title" id="cancelTitle">Cancel reservation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="alert alert-warning py-2 small d-none" id="cancelFeeNote">A fee was paid on this reservation. It is not refunded automatically; settle it with the customer.</div>
            <label class="form-label">Reason</label><textarea name="cancel_reason" class="form-control" rows="2" required></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-danger">Cancel reservation</button></div>
    </form></div></div></div>
@endif

@if ($canExtend)
<div class="modal fade" id="extendModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" id="extendForm" action="">@csrf @method('PATCH')
        <div class="modal-header"><h5 class="modal-title" id="extendTitle">Extend hold</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="mb-3"><label class="form-label">Extra hours</label><input type="number" name="hours" min="1" max="168" value="24" class="form-control" required></div>
            <div class="mb-1"><label class="form-label">Reason (required)</label><textarea name="extension_note" class="form-control" rows="2" required></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-primary">Extend</button></div>
    </form></div></div></div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var base = @json(url($company->slug . '/homes/reservations'));
    var vat = {{ (float) $vatRate }};
    function money(n) { return '₦' + Number(n || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function wire(id, setup) {
        document.querySelectorAll('.' + id.cls).forEach(function (b) {
            b.addEventListener('click', function () { setup(b); new bootstrap.Modal(document.getElementById(id.modal)).show(); });
        });
    }
    wire({ cls: 'btn-confirm', modal: 'confirmModal' }, function (b) {
        document.getElementById('confirmForm').action = base + '/' + b.dataset.id + '/confirm';
        document.getElementById('confirmTitle').textContent = 'Confirm ' + b.dataset.name;
    });
    wire({ cls: 'btn-extend', modal: 'extendModal' }, function (b) {
        document.getElementById('extendForm').action = base + '/' + b.dataset.id + '/extend';
        document.getElementById('extendTitle').textContent = 'Extend hold on ' + b.dataset.name;
    });
    wire({ cls: 'btn-cancel', modal: 'cancelModal' }, function (b) {
        document.getElementById('cancelForm').action = base + '/' + b.dataset.id + '/cancel';
        document.getElementById('cancelTitle').textContent = 'Cancel ' + b.dataset.name;
        document.getElementById('cancelFeeNote').classList.toggle('d-none', !(parseFloat(b.dataset.fee) > 0));
    });
    wire({ cls: 'btn-sell', modal: 'sellModal' }, function (b) {
        document.getElementById('sellForm').action = base + '/' + b.dataset.id + '/sell';
        document.getElementById('sellTitle').textContent = 'Sell ' + b.dataset.name;
        document.getElementById('sellAgent').value = b.dataset.agent || '';
        var price = parseFloat(b.dataset.price) || 0, fee = parseFloat(b.dataset.fee) || 0, exempt = b.dataset.exempt === '1';
        document.getElementById('sellSummary').innerHTML = 'Price ' + money(price) + (exempt ? ' (VAT-exempt)' : ' + VAT ' + vat + '%') +
            '<br>Reservation fee credited as first payment: ' + money(fee);
    });
})();
</script>
@endpush
