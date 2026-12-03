@extends('layouts.app')

@section('title', 'Serial units & warranty')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
@php
    $tabs = ['in_stock' => 'In stock', 'sold' => 'Sold', 'warranty' => 'Warranty expiring', 'faulty' => 'Faulty', 'all' => 'All'];
    $wBadge = ['active' => 'success', 'expiring' => 'warning text-dark', 'expired' => 'secondary', 'none' => 'light text-dark border'];
    $wLabel = ['active' => 'In warranty', 'expiring' => 'Expiring soon', 'expired' => 'Expired', 'none' => '—'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Serial units &amp; warranty</h1>
        <p class="text-muted small mb-0">Every unit by serial number: where it is, who has it, and whether it is still in warranty.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('company.helion.products.index', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">Product details</a>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#receiveModal"><i class="bi bi-plus-lg me-1"></i> Receive stock</button>
    </div>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ([['In stock', $cards['in_stock'], ''], ['Sold', $cards['sold'], ''], ['Faulty', $cards['faulty'], $cards['faulty'] ? 'text-danger' : ''], ['Warranty expiring (60 days)', $cards['expiring'], $cards['expiring'] ? 'text-warning' : '']] as [$l, $v, $c])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">{{ $l }}</div><div class="h4 mb-0 {{ $c }}">{{ $v }}</div></div></div></div>
    @endforeach
</div>

@if ($low->isNotEmpty())
<div class="alert alert-warning py-2"><strong>Low stock:</strong>
    {{ $low->map(fn ($p) => $p['name'].' ('.rtrim(rtrim(number_format($p['stock'], 2), '0'), '.').' left, reorder at '.rtrim(rtrim(number_format($p['reorder'], 2), '0'), '.').')')->implode(' · ') }}</div>
@endif

@if ($pending->isNotEmpty())
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-transparent fw-semibold">Sold, serial numbers not yet assigned</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Order</th><th>Customer</th><th>Product</th><th class="text-end">Still needs</th><th></th></tr></thead>
        <tbody>
        @foreach ($pending as $r)
            <tr>
                <td>{{ $r['item']->order->order_number }}</td><td>{{ $r['item']->order->contact?->name }}</td>
                <td>{{ $r['item']->product?->name }}</td><td class="text-end">{{ $r['missing'] }}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-primary assign-btn"
                    data-item="{{ $r['item']->id }}" data-product="{{ $r['item']->product_id }}" data-missing="{{ $r['missing'] }}"
                    data-label="{{ $r['item']->order->order_number }} · {{ $r['item']->product?->name }}">Assign serials</button></td>
            </tr>
        @endforeach
        </tbody></table></div>
</div>
@endif

@if ($mismatch->isNotEmpty())
<div class="alert alert-info py-2 small"><strong>Stock and serial list differ for:</strong>
    {{ $mismatch->map(fn ($m) => $m['name'].' (stock '.rtrim(rtrim(number_format($m['stock'], 2), '0'), '.').', serials in stock '.$m['serials'].')')->implode(' · ') }}.
    This is normal while a sale is waiting for its serials; otherwise check for a stock correction made without the serial list.</div>
@endif

<ul class="nav nav-pills mb-3">
    @foreach ($tabs as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $view === $key ? 'active' : '' }}" href="{{ route('company.helion.units.index', ['company' => $company->slug, 'view' => $key]) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-hover align-middle w-100" id="unitsTable">
        <thead><tr><th>S/N</th><th>Serial</th><th>Product</th><th>Status</th><th>Customer / order</th><th>Handover</th><th>Warranty until</th><th>Jobs</th><th class="text-end no-export">Actions</th></tr></thead>
        <tbody>
        @foreach ($units as $u)
            @php $w = $u->warrantyState(); @endphp
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $u->serial }}</strong>@if ($u->notes)<div class="text-muted small">{{ $u->notes }}</div>@endif</td>
                <td>{{ $u->product?->name }}</td>
                <td><span class="badge text-bg-{{ ['in_stock' => 'primary', 'sold' => 'success', 'faulty' => 'danger'][$u->status] ?? 'light' }}">{{ ucwords(str_replace('_', ' ', $u->status)) }}</span></td>
                <td>{{ $u->contact?->name ?? '—' }}@if ($u->orderItem?->order)<div class="text-muted small">{{ $u->orderItem->order->order_number }}</div>@endif</td>
                <td>{{ $u->handover_date?->format('d M Y') ?? '—' }}</td>
                <td data-order="{{ optional($u->warranty_expires_at)->format('Y-m-d') }}">
                    @if ($u->warranty_expires_at){{ $u->warranty_expires_at->format('d M Y') }} <span class="badge text-bg-{{ $wBadge[$w] }}">{{ $wLabel[$w] }}</span>@else — @endif
                </td>
                <td>{{ $jobCounts[$u->serial] ?? 0 }}</td>
                <td class="text-end">
                    @if ($u->status !== 'faulty')
                        <button type="button" class="btn btn-sm btn-outline-danger fault-btn" data-id="{{ $u->id }}" data-serial="{{ $u->serial }}" data-status="faulty">Mark faulty</button>
                    @elseif (! $u->order_item_id)
                        <button type="button" class="btn btn-sm btn-outline-secondary fault-btn" data-id="{{ $u->id }}" data-serial="{{ $u->serial }}" data-status="in_stock">Back in stock</button>
                    @else
                        <button type="button" class="btn btn-sm btn-outline-secondary fault-btn" data-id="{{ $u->id }}" data-serial="{{ $u->serial }}" data-status="sold">Fixed</button>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="form-text">"Jobs" counts service jobs whose Reference is this serial number. Enter the serial in the Reference field when creating a service job.</div>
</div></div>

{{-- Receive --}}
<div class="modal fade" id="receiveModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content" action="{{ route('company.helion.units.receive', ['company' => $company->slug]) }}">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Receive stock with serial numbers</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label">Product *</label>
            <select name="product_id" class="form-select" required><option value="">Select…</option>@foreach ($tracked as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            @if ($tracked->isEmpty())<div class="form-text text-danger">No product tracks serials yet. Switch it on under Product details.</div>@endif</div>
        <div class="col-md-6"><label class="form-label">Supplier</label>
            <select name="vendor_contact_id" class="form-select"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Received on *</label><input type="date" name="received_at" class="form-control" value="{{ now()->toDateString() }}" required></div>
        <div class="col-md-4"><label class="form-label">Cost per unit (₦)</label><input type="number" min="0" step="0.01" name="unit_cost" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Invoice / reference</label><input name="reference" class="form-control" maxlength="100"></div>
        <div class="col-12"><label class="form-label">Serial numbers * <span class="text-muted">(one per line, up to 500; the number of lines is the quantity received)</span></label>
            <textarea name="serials" rows="8" class="form-control font-monospace" required></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Receive</button></div>
</form></div></div>

{{-- Assign --}}
<div class="modal fade" id="assignModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" action="{{ route('company.helion.units.assign', ['company' => $company->slug]) }}">
    @csrf
    <input type="hidden" name="order_item_id" id="aItem">
    <div class="modal-header"><h5 class="modal-title" id="aTitle">Assign serials</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-3"><label class="form-label">Handover date *</label><input type="date" name="handover_date" class="form-control" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required>
            <div class="form-text">Warranty runs from this date.</div></div>
        <label class="form-label">Pick <span id="aNeed"></span> serial number(s)</label>
        <div id="aList" class="border rounded p-2" style="max-height:240px;overflow:auto"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Assign</button></div>
</form></div></div>

{{-- Status --}}
<div class="modal fade" id="statusModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" id="statusForm">
    @csrf @method('PUT')
    <input type="hidden" name="status" id="sStatus">
    <div class="modal-header"><h5 class="modal-title" id="sTitle">Update unit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><label class="form-label">Note <span class="text-muted" id="sHint"></span></label><input name="notes" id="sNotes" class="form-control" maxlength="255"></div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    var available = @json($available);
    var statusUrl = "{{ route('company.helion.units.status', ['company' => $company->slug, 'unit' => '__ID__']) }}";
    var assignModal = new bootstrap.Modal($('#assignModal')[0]), statusModal = new bootstrap.Modal($('#statusModal')[0]);
    $('#unitsTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No units here' } });

    $('.assign-btn').on('click', function() {
        var pid = $(this).data('product'), need = $(this).data('missing');
        $('#aItem').val($(this).data('item'));
        $('#aTitle').text('Assign serials: ' + $(this).data('label'));
        $('#aNeed').text(need);
        var list = available.filter(function(u) { return u.product_id === pid; });
        $('#aList').html(list.length ? list.map(function(u) {
            return '<div class="form-check"><input class="form-check-input a-pick" type="checkbox" name="unit_ids[]" value="' + u.id + '" id="u' + u.id + '"><label class="form-check-label font-monospace" for="u' + u.id + '">' + $('<div>').text(u.serial).html() + '</label></div>';
        }).join('') : '<span class="text-danger">No serial-numbered units in stock for this product.</span>');
        $('#aList').data('max', need);
        assignModal.show();
    });
    $(document).on('change', '.a-pick', function() {
        if ($('.a-pick:checked').length > $('#aList').data('max')) { this.checked = false; }
    });

    $('.fault-btn').on('click', function() {
        var st = $(this).data('status');
        $('#statusForm').attr('action', statusUrl.replace('__ID__', $(this).data('id')));
        $('#sStatus').val(st); $('#sNotes').val('').prop('required', st === 'faulty');
        $('#sTitle').text($(this).data('serial') + ': ' + (st === 'faulty' ? 'mark faulty' : st === 'sold' ? 'back to customer (fixed)' : 'back in stock'));
        $('#sHint').text(st === 'faulty' ? '(what is wrong? required)' : '(optional)');
        statusModal.show();
    });
});
</script>
@endpush
