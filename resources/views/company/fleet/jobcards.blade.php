@extends('layouts.app')

@section('title', 'Job cards')

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Job cards</h1>
    <p class="text-muted small mb-0">Workshop jobs with their vehicle, parts and labour. Open a job to build the card and bill it. New jobs are created on the Service jobs page.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Job</th><th>Customer</th><th>Vehicle</th><th>Technician</th><th>Status</th><th class="text-end">Parts &amp; labour</th><th>Billed</th></tr></thead>
        <tbody>
        @forelse ($jobs as $j)
            <tr>
                <td><a href="{{ route('company.jobcards.show', ['company' => $company->slug, 'job' => $j->id]) }}" class="fw-semibold text-decoration-none">{{ $j->job_number }}</a><div class="small text-muted">{{ $j->title }}</div></td>
                <td>{{ $j->contact->name ?? '—' }}</td>
                <td>{{ $j->vehicle?->label() ?? '—' }}</td>
                <td>{{ $j->assignee->name ?? '—' }}</td>
                <td>{{ $j->status->name ?? '—' }}</td>
                <td class="text-end">{{ formatNaira($j->lines->sum(fn ($l) => $l->total())) }}</td>
                <td>{{ $j->order_id ? 'Yes' : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted text-center py-4">No jobs yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $jobs->links() }}</div>
@endsection
