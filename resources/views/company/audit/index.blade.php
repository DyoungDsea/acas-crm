@extends('layouts.app')

@section('title', 'Audit trail')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">Audit trail</h1>
        <p class="text-muted small mb-0">Who created, changed or deleted records. Latest 1,000 entries in the range.</p>
    </div>
    <form class="d-flex gap-2 flex-wrap" method="GET">
        @if (($filters['scope'] ?? null) === 'group')<input type="hidden" name="scope" value="group">@endif
        <input type="date" class="form-control form-control-sm" name="from" value="{{ $from->toDateString() }}">
        <input type="date" class="form-control form-control-sm" name="to" value="{{ $to->toDateString() }}">
        <select class="form-select form-select-sm" name="user" style="width:auto"><option value="">All users</option>
            @foreach ($staff as $s)<option value="{{ $s->id }}" @selected(($filters['user'] ?? '') === $s->id)>{{ $s->name }}</option>@endforeach</select>
        <select class="form-select form-select-sm" name="type" style="width:auto"><option value="">All records</option>
            @foreach ($types as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? '') === $t)>{{ $t }}</option>@endforeach</select>
        <button class="btn btn-sm btn-primary">Apply</button>
    </form>
</div>

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-sm align-middle w-100" id="auditTable">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
            @foreach ($logs as $log)
            <tr>
                <td class="text-nowrap">{{ $log->created_at->format('d M Y H:i') }}</td>
                <td>{{ $log->user->name ?? 'System' }}</td>
                <td><span class="badge {{ $log->event === 'deleted' ? 'text-bg-danger' : ($log->event === 'created' ? 'text-bg-success' : 'text-bg-secondary') }}">{{ ucfirst($log->event) }}</span></td>
                <td>{{ $log->auditable_type }}@if ($log->summary): <span class="fw-semibold">{{ $log->summary }}</span>@endif</td>
                <td class="small">
                    @if ($log->event === 'updated' && $log->changes)
                        @foreach ($log->changes as $field => $pair)
                            <div><span class="text-muted">{{ $field }}:</span> {{ \Illuminate\Support\Str::limit((string) ($pair[0] ?? '—'), 40) }} &rarr; {{ \Illuminate\Support\Str::limit((string) ($pair[1] ?? '—'), 40) }}</div>
                        @endforeach
                    @endif
                </td>
                <td class="small text-muted">{{ $log->ip }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>$(function(){ $('#auditTable').DataTable({ ordering:false, pageLength:50, language:{ emptyTable:'Nothing recorded in this period' } }); });</script>
@endpush
