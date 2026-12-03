@extends('layouts.app')

@section('title', 'Ticket targets')

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Ticket targets</h1>
    <p class="text-muted small mb-0">How quickly a job of each priority should be resolved. A new job saved without a target date gets its due time from here.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="card border-0 shadow-sm" style="max-width: 560px"><div class="card-body">
    <form method="POST" action="{{ route('company.service.targets.update', ['company' => $company->slug]) }}">@csrf @method('PUT')
        <table class="table table-sm align-middle mb-3">
            <thead><tr><th>Priority</th><th style="width:200px">Resolve within (hours)</th><th class="text-muted small">That is</th></tr></thead>
            <tbody>
            @foreach ($priorities as $key => $label)
                @php $h = $hours[$key] ?? null; @endphp
                <tr>
                    <td class="fw-semibold">{{ $label }}</td>
                    <td><input type="number" min="1" max="8760" name="hours[{{ $key }}]" value="{{ old('hours.' . $key, $h) }}" class="form-control form-control-sm" placeholder="no target"></td>
                    <td class="small text-muted">@if ($h){{ $h >= 24 ? round($h / 24, 1) . ' day(s)' : $h . ' hour(s)' }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="form-text mb-3">Leave a priority empty for no automatic target. Existing jobs keep the dates they already have.</div>
        <button class="btn btn-primary">Save targets</button>
    </form>
</div></div>
@endsection
