@extends('layouts.app')

@section('title', 'Leads & follow-ups')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
@php
    $tabs = ['open' => 'Open', 'today' => 'Due today', 'overdue' => 'Overdue', 'won' => 'Won', 'lost' => 'Lost'];
    $route = fn ($v) => route('company.leads.index', ['company' => $company->slug, 'view' => $v]);
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Leads &amp; follow-ups</h1>
        <p class="text-muted small mb-0">Every lead has an owner, a next action and a follow-up date.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addLeadBtn"><i class="bi bi-plus-lg me-1"></i> New lead</button>
</div>

@if (session('status'))
    <div class="alert alert-success py-2">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="text-muted small">Open leads</div><div class="h4 mb-0">{{ $counts['open'] }}</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="text-muted small">Due today</div><div class="h4 mb-0">{{ $counts['today'] }}</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="text-muted small">Overdue</div><div class="h4 mb-0 {{ $counts['overdue'] ? 'text-danger' : '' }}">{{ $counts['overdue'] }}</div></div></div></div>
    <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="text-muted small">Conversion this month</div>
        <div class="h4 mb-0">{{ $counts['rate'] === null ? '—' : $counts['rate'].'%' }}</div>
        <div class="text-muted small">{{ $counts['won'] }} won · {{ $counts['lost'] }} lost</div></div></div></div>
</div>

<ul class="nav nav-pills mb-3">
    @foreach ($tabs as $key => $label)
        <li class="nav-item"><a class="nav-link {{ $view === $key ? 'active' : '' }}" href="{{ $route($key) }}">{{ $label }}</a></li>
    @endforeach
</ul>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <table class="table table-hover align-middle w-100" id="leadsTable">
            <thead>
                <tr>
                    <th>S/N</th><th>Lead</th><th>Stage</th><th>Next action</th><th>Follow-up</th>
                    <th>Value</th><th>Owner</th><th class="text-end no-export">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deals as $d)
                @php
                    $payload = [
                        'id' => $d->id, 'title' => $d->title, 'stage' => $d->pipeline_stage_id, 'owner' => $d->owner_id,
                        'next_action' => $d->next_action, 'follow_up_date' => optional($d->follow_up_date)->format('Y-m-d'),
                        'amount' => (float) $d->amount, 'notes' => $d->notes, 'lost_reason' => $d->lost_reason,
                    ];
                @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        <strong>{{ $d->title }}</strong><br>
                        <span class="text-muted small">{{ $d->contact?->name }}@if ($d->contact?->phone) · {{ $d->contact->phone }}@endif
                        @if ($d->contact?->lead_source) · {{ $d->contact->lead_source }}@endif</span>
                    </td>
                    <td><span class="badge bg-{{ $d->status === 'won' ? 'success' : ($d->status === 'lost' ? 'secondary' : 'primary') }}">{{ $d->stage?->name }}</span></td>
                    <td>{{ $d->next_action ?: ($d->status === 'lost' ? $d->lost_reason : '—') }}</td>
                    <td data-order="{{ optional($d->follow_up_date)->format('Y-m-d') }}">
                        @if ($d->follow_up_date)
                            <span class="{{ $d->isOverdue() ? 'text-danger fw-semibold' : ($d->isDueToday() ? 'text-warning fw-semibold' : '') }}">{{ $d->follow_up_date->format('d M Y') }}</span>
                        @else — @endif
                    </td>
                    <td>{{ formatNaira($d->amount) }}</td>
                    <td>{{ $d->owner?->name ?? '—' }}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary lead-log" data-lead='@json($payload)'>Log</button>
                        <button type="button" class="btn btn-sm btn-outline-primary lead-edit" data-lead='@json($payload)'>Update</button>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <h2 class="h6 mb-3">Leads by source (this month)</h2>
        <table class="table table-sm mb-0">
            <thead><tr><th>Source</th><th class="text-end">Leads</th><th class="text-end">Won</th></tr></thead>
            <tbody>
                @forelse ($bySource as $source => $row)
                    <tr><td>{{ $source }}</td><td class="text-end">{{ $row['leads'] }}</td><td class="text-end">{{ $row['won'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-muted">No leads this month.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- New lead --}}
<div class="modal fade" id="leadModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content"
    action="{{ route('company.leads.store', ['company' => $company->slug]) }}">
    @csrf
    <div class="modal-header"><h5 class="modal-title">New lead</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6">
            <label class="form-label">Existing contact</label>
            <select name="contact_id" id="leadContact" class="form-select">
                <option value="">— new person / company —</option>
                @foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-6 newc"><label class="form-label">Name</label><input name="new_contact_name" class="form-control" maxlength="255"></div>
        <div class="col-md-4 newc"><label class="form-label">Phone</label><input name="new_contact_phone" class="form-control" maxlength="50"></div>
        <div class="col-md-4 newc"><label class="form-label">Email</label><input type="email" name="new_contact_email" class="form-control"></div>
        <div class="col-md-4 newc"><label class="form-label">Location</label><input name="new_contact_location" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Lead source</label>
            <select name="lead_source" class="form-select"><option value="">—</option>@foreach ($sources as $s)<option>{{ $s }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Customer category</label>
            <select name="customer_category" class="form-select"><option value="">—</option>@foreach ($categories as $s)<option>{{ $s }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Estimated value (₦)</label><input type="number" min="0" step="0.01" name="amount" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Interest / title</label><input name="title" class="form-control" maxlength="255" placeholder="e.g. 5kVA solar system"></div>
        <div class="col-md-3"><label class="form-label">Stage</label>
            <select name="pipeline_stage_id" class="form-select">@foreach ($stages as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Owner</label>
            <select name="owner_id" class="form-select">@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($u->id === auth()->id())>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-8"><label class="form-label">Next action *</label><input name="next_action" class="form-control" required maxlength="255" placeholder="e.g. Call to confirm site visit"></div>
        <div class="col-md-4"><label class="form-label">Follow-up date *</label><input type="date" name="follow_up_date" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control" maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save lead</button></div>
</form></div></div>

{{-- Update --}}
<div class="modal fade" id="editModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" id="editForm">
    @csrf @method('PUT')
    <div class="modal-header"><h5 class="modal-title" id="editTitle">Update lead</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label">Stage</label>
            <select name="pipeline_stage_id" id="eStage" class="form-select">@foreach ($stages as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
            <div class="form-text">Choosing a "Won" stage turns the lead into a customer; a "Lost" stage needs a reason.</div></div>
        <div class="col-12"><label class="form-label">Owner</label>
            <select name="owner_id" id="eOwner" class="form-select">@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-8"><label class="form-label">Next action</label><input name="next_action" id="eAction" class="form-control" maxlength="255"></div>
        <div class="col-md-4"><label class="form-label">Follow-up date</label><input type="date" name="follow_up_date" id="eDate" class="form-control"></div>
        <div class="col-12"><label class="form-label">Value (₦)</label><input type="number" min="0" step="0.01" name="amount" id="eAmount" class="form-control"></div>
        <div class="col-12"><label class="form-label">Reason lost</label><input name="lost_reason" id="eLost" class="form-control" maxlength="255"></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" id="eNotes" rows="2" class="form-control" maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>

{{-- Log activity --}}
<div class="modal fade" id="logModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" id="logForm">
    @csrf
    <div class="modal-header"><h5 class="modal-title" id="logTitle">Log activity</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label">Type</label>
            <select name="type" class="form-select">@foreach ($activityTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">What happened *</label><textarea name="description" rows="3" class="form-control" required maxlength="2000"></textarea></div>
        <div class="col-md-8"><label class="form-label">New next action</label><input name="next_action" class="form-control" maxlength="255"></div>
        <div class="col-md-4"><label class="form-label">New follow-up</label><input type="date" name="follow_up_date" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Log</button></div>
</form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    var updateUrl = "{{ route('company.leads.update', ['company' => $company->slug, 'deal' => '__ID__']) }}";
    var logUrl = "{{ route('company.leads.activity', ['company' => $company->slug, 'deal' => '__ID__']) }}";

    $('#leadsTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No leads here' } });

    var leadModal = new bootstrap.Modal($('#leadModal')[0]);
    var editModal = new bootstrap.Modal($('#editModal')[0]);
    var logModal = new bootstrap.Modal($('#logModal')[0]);

    $('#addLeadBtn').on('click', function() { leadModal.show(); });
    $('#leadContact').on('change', function() { $('.newc').toggle(!this.value); });

    $(document).on('click', '.lead-edit', function() {
        var d = $(this).data('lead');
        $('#editForm').attr('action', updateUrl.replace('__ID__', d.id));
        $('#editTitle').text('Update: ' + d.title);
        $('#eStage').val(d.stage); $('#eOwner').val(d.owner);
        $('#eAction').val(d.next_action || ''); $('#eDate').val(d.follow_up_date || '');
        $('#eAmount').val(d.amount); $('#eLost').val(d.lost_reason || ''); $('#eNotes').val(d.notes || '');
        editModal.show();
    });

    $(document).on('click', '.lead-log', function() {
        var d = $(this).data('lead');
        $('#logForm').attr('action', logUrl.replace('__ID__', d.id));
        $('#logTitle').text('Log activity: ' + d.title);
        logModal.show();
    });
});
</script>
@endpush
