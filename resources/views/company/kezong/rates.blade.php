@extends('layouts.app')

@section('title', 'Exchange rates')

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Exchange rates</h1>
    <p class="text-muted small mb-0">Naira per 1 unit of foreign currency. New quotes and purchase orders use the latest rate dated today or earlier; you can still type a different rate on a quote or PO.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ($current as $cur => $rate)
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $cur }} today</div>
            <div class="h5 mb-0">@if ($rate)₦{{ number_format($rate, 2) }}@else<span class="text-danger small">not set</span>@endif</div>
        </div></div></div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Add a rate</div>
            <form method="POST" action="{{ route('company.fx.store', ['company' => $company->slug]) }}">@csrf
                <div class="mb-2"><label class="form-label small">Currency</label>
                    <select name="currency" class="form-select form-select-sm" required>
                        @foreach ($currencies as $k => $v)<option value="{{ $k }}">{{ $k }} · {{ $v }}</option>@endforeach
                    </select></div>
                <div class="mb-2"><label class="form-label small">Naira per 1 unit</label>
                    <input type="number" step="0.000001" min="0" name="rate_to_ngn" class="form-control form-control-sm" required></div>
                <div class="mb-3"><label class="form-label small">Effective from</label>
                    <input type="date" name="effective_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                <button class="btn btn-primary btn-sm">Save rate</button>
            </form>
        </div></div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">History</div>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date</th><th>Currency</th><th class="text-end">₦ per unit</th><th></th></tr></thead>
                <tbody>
                @forelse ($rates as $r)
                    <tr>
                        <td>{{ $r->effective_on->format('d M Y') }}</td><td>{{ $r->currency }}</td>
                        <td class="text-end">{{ number_format((float) $r->rate_to_ngn, 2) }}</td>
                        <td class="text-end"><form method="POST" action="{{ route('company.fx.destroy', ['company' => $company->slug, 'rate' => $r->id]) }}" onsubmit="return confirm('Remove this rate?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">Remove</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted small">No rates yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</div>
@endsection
