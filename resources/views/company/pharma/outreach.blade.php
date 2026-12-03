@extends('layouts.app')

@section('title', 'Outreach programmes')

@section('content')
@php
    $canManage = auth()->user()->can('outreach.manage');
    $stat = \App\Models\OutreachProgramme::STATUSES;
    $badge = ['planned' => 'info', 'ongoing' => 'warning', 'completed' => 'success', 'cancelled' => 'secondary'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Outreach programmes</h1>
        <p class="text-muted small mb-0">A sponsor pays; the beneficiaries receive the services. Each programme keeps its own beneficiary list and what each person received.</p>
    </div>
    @if ($canManage)<button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#programmeModal"><i class="bi bi-plus-lg me-1"></i> New programme</button>@endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Programme</th><th>Sponsor</th><th>Date</th><th>Location</th><th class="text-end">Beneficiaries</th><th>Invoice</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($programmes as $p)
            <tr>
                <td class="fw-semibold">{{ $p->title }}</td>
                <td>{{ $p->sponsor->name ?? '—' }}</td>
                <td>{{ $p->programme_date->format('d M Y') }}@if ($p->end_date) – {{ $p->end_date->format('d M Y') }}@endif</td>
                <td>{{ $p->location ?: '—' }}</td>
                <td class="text-end">{{ $p->beneficiaries_count }}@if ($p->target_beneficiaries) <span class="text-muted">/ {{ $p->target_beneficiaries }}</span>@endif</td>
                <td>{{ $p->order->order_number ?? '—' }}</td>
                <td><span class="badge text-bg-{{ $badge[$p->status] ?? 'light' }}">{{ $stat[$p->status] ?? $p->status }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('company.pharma.outreach.show', ['company' => $company->slug, 'programme' => $p->id]) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted">No outreach programmes yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>

@if ($canManage)
<div class="modal fade" id="programmeModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <form method="POST" action="{{ route('company.pharma.outreach.store', ['company' => $company->slug]) }}">@csrf
        <div class="modal-header"><h5 class="modal-title">New outreach programme</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            @include('company.pharma._programme-fields', ['programme' => null, 'contacts' => $contacts, 'stat' => $stat])
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create</button></div>
    </form></div></div></div>
@endif
@endsection
