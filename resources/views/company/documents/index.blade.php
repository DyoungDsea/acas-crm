@extends('layouts.app')

@section('title', 'Documents')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Documents</h1>
    <p class="text-muted small mb-0">Everything uploaded for {{ $company->name }}. To add one, open the customer, lead, order or quotation.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif

<form class="row g-2 mb-3" method="GET">
    <div class="col-md-3">
        <select name="category" class="form-select" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $l }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-4"><input name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Search file name"></div>
    <div class="col-md-2"><button class="btn btn-outline-secondary">Search</button></div>
</form>

<div class="card border-0 shadow-sm"><div class="card-body">
    <table class="table table-hover align-middle w-100" id="docsTable">
        <thead><tr><th>S/N</th><th>File</th><th>Category</th><th>Attached to</th><th>Size</th><th>Uploaded</th><th>By</th></tr></thead>
        <tbody>
        @foreach ($documents as $d)
            @php
                $rec = $d->documentable;
                $label = match (true) {
                    $rec instanceof \App\Models\Contact => 'Customer: '.$rec->name,
                    $rec instanceof \App\Models\Deal => 'Lead: '.$rec->title,
                    $rec instanceof \App\Models\Order => 'Order '.$rec->order_number,
                    $rec instanceof \App\Models\Quotation => 'Quotation '.$rec->quotation_number,
                    default => '—',
                };
            @endphp
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td><a href="{{ route('company.documents.download', ['company' => $company->slug, 'document' => $d->id]) }}">{{ $d->original_name }}</a>
                    @if ($d->note)<div class="text-muted small">{{ $d->note }}</div>@endif</td>
                <td>{{ $d->categoryLabel() }}</td>
                <td>{{ $label }}</td>
                <td>{{ $d->humanSize() }}</td>
                <td data-order="{{ $d->created_at->format('Y-m-d H:i') }}">{{ $d->created_at->format('d M Y') }}</td>
                <td>{{ $d->uploader?->name ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>$(function() { $('#docsTable').DataTable({ order: [], pageLength: 25, language: { emptyTable: 'No documents yet' } }); });</script>
@endpush
