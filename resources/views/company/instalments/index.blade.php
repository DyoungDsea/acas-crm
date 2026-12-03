@extends('layouts.app')

@section('title', 'Instalments')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
@php $tabs = ['late' => 'Late', 'week' => 'Due in 7 days', 'upcoming' => 'Upcoming', 'all' => 'All']; @endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Instalments</h1>
        <p class="text-muted small mb-0">Payment schedules on orders. Payments are recorded on Payments as usual and cover the earliest instalment first.</p>
    </div>
    <div class="d-flex gap-2">
        @if ($canSetup)<button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#plansModal">Payment plans</button>@endif
        <button type="button" class="btn btn-primary" id="addScheduleBtn"><i class="bi bi-plus-lg me-1"></i> Set schedule</button>
    </div>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ([['Outstanding in schedules', formatNaira($cards['outstanding']), ''], ['Late amount', formatNaira($cards['late_amount']), $cards['late_amount'] > 0 ? 'text-danger' : ''],
        ['Customers late', $cards['late_customers'], $cards['late_customers'] ? 'text-danger' : ''], ['Due in 7 days', formatNaira($cards['week_amount']), '']] as [$l, $v, $c])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">{{ $l }}</div><div class="h5 mb-0 {{ $c }}">{{ $v }}</div>
        </div></div></div>
    @endforeach
</div>

<ul class="nav nav-pills mb-3">
    @foreach ($tabs as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $view === $key ? 'active' : '' }}" href="{{ route('company.instalments.index', ['company' => $company->slug, 'view' => $key]) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-hover align-middle w-100" id="instTable">
        <thead><tr><th>S/N</th><th>Customer</th><th>Order</th><th>Instalment</th><th>Due</th><th>Amount</th><th>Paid</th><th>Outstanding</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $r->order->contact?->name }}</td>
                <td>{{ $r->order->order_number }}</td>
                <td>{{ $r->instalment->label }}</td>
                <td data-order="{{ $r->instalment->due_date->format('Y-m-d') }}">{{ $r->instalment->due_date->format('d M Y') }}</td>
                <td>{{ formatNaira($r->instalment->amount, 2) }}</td>
                <td>{{ formatNaira($r->paid, 2) }}</td>
                <td>{{ formatNaira($r->outstanding, 2) }}</td>
                <td>
                    @if ($r->state === 'paid')<span class="badge text-bg-success">Paid</span>
                    @elseif ($r->late)<span class="badge text-bg-danger">Late{{ $r->state === 'part' ? ' · part paid' : '' }}</span>
                    @elseif ($r->state === 'part')<span class="badge text-bg-warning">Part paid</span>
                    @else<span class="badge text-bg-light border">Not yet due</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>

{{-- Set / change schedule --}}
<div class="modal fade" id="scheduleModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content"
    action="{{ route('company.instalments.store', ['company' => $company->slug]) }}" id="scheduleForm">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Set instalment schedule</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label">Order *</label>
                <select name="order_id" id="sOrder" class="form-select" required><option value="">Select…</option>
                    @foreach ($orders as $o)<option value="{{ $o['id'] }}" data-total="{{ $o['total'] }}" data-has="{{ $o['has'] ? 1 : 0 }}">{{ $o['label'] }}{{ $o['has'] ? ' (has schedule)' : '' }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Plan</label>
                <select id="sPlan" class="form-select"><option value="">Custom</option>@foreach ($plans->where('is_active', true) as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">First payment</label><input type="date" id="sStart" class="form-control" value="{{ now()->toDateString() }}"></div>
            <div class="col-12"><button type="button" class="btn btn-sm btn-outline-secondary" id="genBtn">Generate from plan</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="addRowBtn">Add row</button></div>
        </div>
        <table class="table table-sm align-middle" id="rowsTable">
            <thead><tr><th>Label</th><th>Due date</th><th>Amount (₦)</th><th></th></tr></thead><tbody></tbody>
            <tfoot><tr><th colspan="2" class="text-end">Total</th><th id="rowsTotal">₦0.00</th><th></th></tr>
                   <tr><th colspan="2" class="text-end text-muted">Order total</th><th id="orderTotal" class="text-muted">—</th><th></th></tr></tfoot>
        </table>
        <div id="reasonWrap" class="d-none"><label class="form-label">Reason for changing the existing schedule *</label><input name="reason" id="sReason" class="form-control" maxlength="255"></div>
        <div class="form-text">Custom or changed schedules should be agreed with management first.</div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save schedule</button></div>
</form></div></div>

@if ($canSetup)
<div class="modal fade" id="plansModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Payment plans</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <p class="text-muted small">A plan is a deposit percentage then equal payments at a monthly interval. Editing a plan does not change schedules already set.</p>
        @foreach ($plans as $p)
            <form method="POST" class="row g-2 mb-2 align-items-center" action="{{ route('company.instalments.plans.update', ['company' => $company->slug, 'plan' => $p->id]) }}">
                @csrf @method('PUT')
                <div class="col-md-4"><input name="name" value="{{ $p->name }}" class="form-control form-control-sm" required></div>
                <div class="col-md-2"><input type="number" name="deposit_percent" value="{{ $p->deposit_percent + 0 }}" min="0" max="100" step="0.01" class="form-control form-control-sm" title="Deposit %"></div>
                <div class="col-md-2"><input type="number" name="instalments" value="{{ $p->instalments }}" min="1" max="60" class="form-control form-control-sm" title="Number of payments"></div>
                <div class="col-md-2"><input type="number" name="interval_months" value="{{ $p->interval_months }}" min="1" max="12" class="form-control form-control-sm" title="Months apart"></div>
                <div class="col-md-1"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($p->is_active) title="Active"></div>
                <div class="col-md-1"><button class="btn btn-sm btn-outline-primary">Save</button></div>
            </form>
        @endforeach
        <hr>
        <form method="POST" class="row g-2 align-items-center" action="{{ route('company.instalments.plans.store', ['company' => $company->slug]) }}">
            @csrf
            <div class="col-md-4"><input name="name" class="form-control form-control-sm" placeholder="Plan name" required></div>
            <div class="col-md-2"><input type="number" name="deposit_percent" class="form-control form-control-sm" placeholder="Deposit %" min="0" max="100" step="0.01" required></div>
            <div class="col-md-2"><input type="number" name="instalments" class="form-control form-control-sm" placeholder="Payments" min="1" max="60" required></div>
            <div class="col-md-2"><input type="number" name="interval_months" class="form-control form-control-sm" placeholder="Months apart" min="1" max="12" value="1" required></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary">Add plan</button></div>
        </form>
        <div class="form-text mt-2">Columns: name · deposit % · number of payments after the deposit · months apart · active.</div>
    </div>
</div></div></div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    var previewUrl = "{{ route('company.instalments.preview', ['company' => $company->slug]) }}";
    var modal = new bootstrap.Modal($('#scheduleModal')[0]);
    function naira(n) { return '₦' + (parseFloat(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    $('#instTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'Nothing here' } });

    function reindex() {
        $('#rowsTable tbody tr').each(function(i) {
            $(this).find('.r-label').attr('name', 'rows[' + i + '][label]');
            $(this).find('.r-date').attr('name', 'rows[' + i + '][due_date]');
            $(this).find('.r-amt').attr('name', 'rows[' + i + '][amount]');
        });
        var sum = 0; $('.r-amt').each(function() { sum += parseFloat(this.value) || 0; });
        $('#rowsTotal').text(naira(sum));
        var t = parseFloat($('#sOrder option:selected').data('total'));
        $('#orderTotal').text(isNaN(t) ? '—' : naira(t));
        $('#rowsTotal').toggleClass('text-danger', !isNaN(t) && Math.abs(sum - t) > 0.009);
    }
    function addRow(r) {
        r = r || {};
        var tr = $('<tr><td><input class="form-control form-control-sm r-label" required maxlength="80"></td>' +
            '<td><input type="date" class="form-control form-control-sm r-date" required></td>' +
            '<td><input type="number" min="0.01" step="0.01" class="form-control form-control-sm r-amt" required></td>' +
            '<td><button type="button" class="btn btn-sm btn-outline-danger r-del">&times;</button></td></tr>');
        tr.find('.r-label').val(r.label || ''); tr.find('.r-date').val(r.due_date || ''); tr.find('.r-amt').val(r.amount || '');
        $('#rowsTable tbody').append(tr); reindex();
    }

    $('#addScheduleBtn').on('click', function() { $('#rowsTable tbody').empty(); reindex(); modal.show(); });
    $('#addRowBtn').on('click', function() { addRow(); });
    $(document).on('click', '.r-del', function() { $(this).closest('tr').remove(); reindex(); });
    $(document).on('input', '.r-amt', reindex);
    $('#sOrder').on('change', function() {
        $('#reasonWrap').toggleClass('d-none', $(this).find(':selected').data('has') != 1);
        $('#sReason').prop('required', $(this).find(':selected').data('has') == 1);
        reindex();
    });

    $('#genBtn').on('click', function() {
        if (!$('#sOrder').val() || !$('#sPlan').val()) { alert('Choose an order and a plan first.'); return; }
        $.getJSON(previewUrl, { order_id: $('#sOrder').val(), plan_id: $('#sPlan').val(), start_date: $('#sStart').val() }, function(res) {
            $('#rowsTable tbody').empty();
            res.rows.forEach(addRow);
        }).fail(function() { alert('Could not generate the schedule.'); });
    });
});
</script>
@endpush
