@extends('layouts.app')

@section('title', 'Service jobs')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
@php
    $tabs = ['open' => 'Open', 'mine' => 'Assigned to me', 'overdue' => 'Overdue', 'closed' => 'Closed'];
    $prioClass = ['low' => 'secondary', 'normal' => 'light text-dark border', 'high' => 'warning text-dark', 'urgent' => 'danger'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Service jobs</h1>
        <p class="text-muted small mb-0">Requests, visits, repairs, installations and tickets for {{ $company->name }}.</p>
    </div>
    <div class="d-flex gap-2">
        @if (! $limited)
            <a href="{{ route('company.service.setup', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">Categories &amp; statuses</a>
        @endif
        <button type="button" class="btn btn-primary" id="addJobBtn"><i class="bi bi-plus-lg me-1"></i> New job</button>
    </div>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ([['Open jobs', $counts['open'], ''], ['Assigned to me', $counts['mine'], ''], ['Overdue', $counts['overdue'], $counts['overdue'] ? 'text-danger' : ''], ['Closed this month', $counts['closed_month'], '']] as [$l, $v, $c])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">{{ $l }}</div><div class="h4 mb-0 {{ $c }}">{{ $v }}</div>
        </div></div></div>
    @endforeach
</div>

<ul class="nav nav-pills mb-3">
    @foreach ($tabs as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $view === $key ? 'active' : '' }}" href="{{ route('company.service.index', ['company' => $company->slug, 'view' => $key]) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-hover align-middle w-100" id="jobsTable">
        <thead><tr><th>S/N</th><th>Job</th><th>Customer</th><th>Category</th><th>Status</th><th>Priority</th><th>Scheduled</th><th>Target</th><th>Assigned</th><th class="text-end no-export">Actions</th></tr></thead>
        <tbody>
        @foreach ($jobs as $j)
            @php
                $payload = [
                    'id' => $j->id, 'number' => $j->job_number, 'title' => $j->title, 'status' => $j->service_status_id,
                    'assigned' => $j->assigned_to, 'priority' => $j->priority,
                    'scheduled' => optional($j->scheduled_date)->format('Y-m-d'), 'target' => optional($j->target_date)->format('Y-m-d'),
                    'chargeable' => (bool) $j->is_chargeable, 'charge' => $j->charge_amount, 'notes' => $j->completion_notes,
                    'description' => $j->description,
                ];
            @endphp
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><strong>{{ $j->job_number }}</strong><br>{{ $j->title }}
                    @if ($j->reference)<div class="text-muted small">Ref: {{ $j->reference }}</div>@endif
                    @if ($j->site)<div class="text-muted small">Site: {{ $j->site->name }}</div>@endif</td>
                <td>{{ $j->contact?->name }}</td>
                <td>{{ $j->category?->name }}</td>
                <td><span class="badge text-bg-{{ $j->status?->is_closed ? 'success' : 'primary' }}">{{ $j->status?->name }}</span></td>
                <td><span class="badge text-bg-{{ $prioClass[$j->priority] ?? 'light' }}">{{ ucfirst($j->priority) }}</span></td>
                <td>{{ $j->scheduled_date?->format('d M Y') ?? '—' }}</td>
                <td data-order="{{ optional($j->target_date)->format('Y-m-d') }}">
                    @if ($j->target_date)<span class="{{ $j->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ $j->target_date->format('d M Y') }}</span>@else — @endif
                </td>
                <td>{{ $j->assignee?->name ?? '—' }}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary job-edit" data-job='@json($payload)'>Update</button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>

{{-- New job --}}
<div class="modal fade" id="jobModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content"
    action="{{ route('company.service.store', ['company' => $company->slug]) }}">
    @csrf
    <div class="modal-header"><h5 class="modal-title">New service job</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label">Customer *</label>
            <select name="contact_id" id="jContact" class="form-select" required><option value="">Select…</option>
                @foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label">Category *</label>
            <select name="service_category_id" class="form-select" required>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Title *</label><input name="title" class="form-control" required maxlength="255" placeholder="e.g. Brake fault, 5kVA installation, soil test"></div>
        <div class="col-12"><label class="form-label">Reported issue / requirements</label><textarea name="description" rows="2" class="form-control" maxlength="3000"></textarea></div>
        <div class="col-md-4"><label class="form-label">Reference</label><input name="reference" class="form-control" maxlength="120" placeholder="Vehicle reg, serial no."></div>
        <div class="col-md-4"><label class="form-label">Farm / site</label>
            <select name="client_site_id" id="jSite" class="form-select"><option value="">—</option></select></div>
        <div class="col-md-4"><label class="form-label">Location</label><input name="location" class="form-control" maxlength="255"></div>
        <div class="col-md-3"><label class="form-label">Priority</label>
            <select name="priority" class="form-select">@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected($k === 'normal')>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Scheduled</label><input type="date" name="scheduled_date" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Target</label><input type="date" name="target_date" class="form-control"></div>
        @if (! $limited)
        <div class="col-md-3"><label class="form-label">Assign to</label>
            <select name="assigned_to" class="form-select"><option value="">—</option>@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-md-4"><div class="form-check mt-4"><input type="checkbox" class="form-check-input" name="is_chargeable" value="1" id="jCharge"><label class="form-check-label" for="jCharge">Chargeable</label></div></div>
        <div class="col-md-4"><label class="form-label">Charge (₦)</label><input type="number" min="0" step="0.01" name="charge_amount" id="jChargeAmt" class="form-control" disabled></div>
        <div class="col-md-4"><label class="form-label">Linked order</label>
            <select name="order_id" id="jOrder" class="form-select"><option value="">—</option></select></div>
        <div class="col-12"><a href="#" id="newSiteLink" class="small">+ Add a farm / site for this customer</a></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Create job</button></div>
</form></div></div>

{{-- Update --}}
<div class="modal fade" id="editModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" id="editForm">
    @csrf @method('PUT')
    <div class="modal-header"><h5 class="modal-title" id="editTitle">Update job</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><div class="small text-muted" id="eDesc"></div></div>
        <div class="col-md-6"><label class="form-label">Status</label>
            <select name="service_status_id" id="eStatus" class="form-select">@foreach ($statuses as $s)<option value="{{ $s->id }}">{{ $s->name }}{{ $s->is_closed ? ' (closes job)' : '' }}</option>@endforeach</select></div>
        @if (! $limited)
        <div class="col-md-6"><label class="form-label">Assigned to</label>
            <select name="assigned_to" id="eAssigned" class="form-select"><option value="">—</option>@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Priority</label>
            <select name="priority" id="ePriority" class="form-select">@foreach ($priorities as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Scheduled</label><input type="date" name="scheduled_date" id="eSched" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Target</label><input type="date" name="target_date" id="eTarget" class="form-control"></div>
        <div class="col-md-6"><div class="form-check mt-2"><input type="checkbox" class="form-check-input" name="is_chargeable" value="1" id="eCharge"><label class="form-check-label" for="eCharge">Chargeable</label></div></div>
        <div class="col-md-6"><label class="form-label">Charge (₦)</label><input type="number" min="0" step="0.01" name="charge_amount" id="eChargeAmt" class="form-control"></div>
        @endif
        <div class="col-12"><label class="form-label">Completion notes <span class="text-muted">(required to close)</span></label><textarea name="completion_notes" id="eNotes" rows="2" class="form-control" maxlength="3000"></textarea></div>
        <div class="col-12"><label class="form-label">Add a note to the history</label><textarea name="note" rows="2" class="form-control" maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>

{{-- New site --}}
<div class="modal fade" id="siteModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content"
    action="{{ route('company.service.sites.store', ['company' => $company->slug]) }}">
    @csrf
    <input type="hidden" name="contact_id" id="sContact">
    <div class="modal-header"><h5 class="modal-title">New farm / site</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label">Name *</label><input name="name" class="form-control" required maxlength="160"></div>
        <div class="col-12"><label class="form-label">Location / address</label><input name="location" class="form-control" maxlength="255"></div>
        <div class="col-md-6"><label class="form-label">Size</label><input type="number" min="0" step="0.01" name="size" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Unit</label><input name="size_unit" class="form-control" maxlength="20" placeholder="hectares, plots"></div>
        <div class="col-12"><label class="form-label">Main activity</label><input name="main_activity" class="form-control" maxlength="160"></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control" maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save site</button></div>
</form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    var sites = @json($sites), orders = @json($orders);
    var updateUrl = "{{ route('company.service.update', ['company' => $company->slug, 'job' => '__ID__']) }}";
    var jobModal = new bootstrap.Modal($('#jobModal')[0]), editModal = new bootstrap.Modal($('#editModal')[0]), siteModal = new bootstrap.Modal($('#siteModal')[0]);

    $('#jobsTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No jobs here' } });
    $('#addJobBtn').on('click', function() { jobModal.show(); });

    // Sites and orders offered are only the selected customer's.
    $('#jContact').on('change', function() {
        var cid = this.value;
        $('#jSite').html('<option value="">—</option>' + sites.filter(function(s) { return s.contact_id === cid; })
            .map(function(s) { return '<option value="' + s.id + '">' + $('<div>').text(s.name).html() + '</option>'; }).join(''));
        $('#jOrder').html('<option value="">—</option>' + orders.filter(function(o) { return o.contact_id === cid; })
            .map(function(o) { return '<option value="' + o.id + '">' + $('<div>').text(o.label).html() + '</option>'; }).join(''));
    });
    $('#jCharge').on('change', function() { $('#jChargeAmt').prop('disabled', !this.checked).prop('required', this.checked); });

    $('#newSiteLink').on('click', function(e) {
        e.preventDefault();
        if (!$('#jContact').val()) { alert('Choose the customer first.'); return; }
        $('#sContact').val($('#jContact').val());
        jobModal.hide(); siteModal.show();
    });

    $(document).on('click', '.job-edit', function() {
        var d = $(this).data('job');
        $('#editForm').attr('action', updateUrl.replace('__ID__', d.id));
        $('#editTitle').text(d.number + ': ' + d.title);
        $('#eDesc').text(d.description || '');
        $('#eStatus').val(d.status); $('#eAssigned').val(d.assigned || ''); $('#ePriority').val(d.priority);
        $('#eSched').val(d.scheduled || ''); $('#eTarget').val(d.target || '');
        $('#eCharge').prop('checked', d.chargeable); $('#eChargeAmt').val(d.charge || '');
        $('#eNotes').val(d.notes || '');
        editModal.show();
    });
});
</script>
@endpush
