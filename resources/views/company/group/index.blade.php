@extends('layouts.app')

@section('title', 'Group overview')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">{{ $company->name }} — units</h1>
        <p class="text-muted small mb-0">This month, per unit.</p>
    </div>
    <a class="btn btn-primary" href="{{ route('company.reports.index', ['company' => $company->slug, 'scope' => 'group']) }}">Consolidated reports</a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Unit</th><th>Orders</th><th>Sales</th><th>Paid</th><th>Owed</th><th></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r['unit']->name }}</td>
                        <td>{{ $r['orders'] }}</td>
                        <td>{{ formatNaira($r['sales'], 2) }}</td>
                        <td>{{ formatNaira($r['paid'], 2) }}</td>
                        <td>{{ formatNaira($r['owed'], 2) }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('company.dashboard', ['company' => $r['unit']->slug]) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">No units yet. Create companies and set their parent to {{ $company->name }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
