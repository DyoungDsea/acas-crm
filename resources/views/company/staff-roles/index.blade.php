@extends('layouts.app')

@section('title', 'Staff roles')

@section('content')
<div class="mb-4">
    <h1 class="h4 mb-1">Staff roles</h1>
    <p class="text-muted small mb-0">Choose what each person can see and do in {{ $company->name }}.</p>
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Name</th><th>Email</th><th>Current role</th><th style="width:34%">Change to</th></tr></thead>
        <tbody>
            @foreach ($users as $u)
            @php $current = $u->roles->first()?->name; @endphp
            <tr>
                <td class="fw-semibold">{{ $u->name }}@if (! $u->is_active) <span class="badge text-bg-secondary">Disabled</span>@endif</td>
                <td>{{ $u->email }}</td>
                <td>{{ $labels[$current] ?? ($current ?: 'None') }}</td>
                <td>
                    @if ($u->id === auth()->id() || $current === 'company_admin')
                        <span class="text-muted small">{{ $u->id === auth()->id() ? 'Your own role cannot be changed here' : 'Changed on the Staff page' }}</span>
                    @else
                        <form method="POST" class="d-flex gap-2" action="{{ route('company.staff-roles.update', ['company' => $company->slug, 'user' => $u->id]) }}">
                            @csrf @method('PUT')
                            <select class="form-select form-select-sm" name="role">
                                @foreach ($assignable as $role)<option value="{{ $role }}" @selected($current === $role)>{{ $labels[$role] }}</option>@endforeach
                            </select>
                            <button class="btn btn-sm btn-primary">Save</button>
                        </form>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div></div>

<div class="card border-0 shadow-sm mt-4"><div class="card-body small">
    <div class="fw-semibold mb-2">What each role can do</div>
    <ul class="mb-0">
        <li><b>System Administrator</b>: everything, including staff and settings.</li>
        <li><b>Management</b>: everything except staff and settings; approves quotations and discounts.</li>
        <li><b>Sales Manager</b>: customers, deals, orders, quotations (cannot approve discounts), deliveries, sales reports.</li>
        <li><b>Sales Representative</b>: the same without reports or deliveries, and only sees their own customers, orders and quotations.</li>
        <li><b>Inventory / Store Officer</b>: products, stock and deliveries.</li>
        <li><b>Finance Officer</b>: payments, receipts, expenses and reports.</li>
        <li><b>Technical / After-Sales Officer</b>: service work, deliveries, viewing stock and customers.</li>
        <li><b>Supervisor</b>: broad operational access to customers, orders, quotations and service jobs.</li>
        <li><b>Field Officer</b>: only their assigned customers and service jobs.</li>
    </ul>
</div></div>
@endsection
