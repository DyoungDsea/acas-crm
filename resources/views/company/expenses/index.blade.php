@extends('layouts.app')

@section('title', 'Expenses')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="h4 mb-1">Expenses</h1>
        <p class="text-muted small mb-0">{{ $company->name }} · {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }} · Total {{ formatNaira($total, 2) }}</p>
    </div>
    <div class="d-flex gap-2">
        <form class="d-flex gap-2" method="GET">
            <input type="date" class="form-control form-control-sm" name="from" value="{{ $from->toDateString() }}">
            <input type="date" class="form-control form-control-sm" name="to" value="{{ $to->toDateString() }}">
            <button class="btn btn-sm btn-outline-secondary">Apply</button>
        </form>
        <button type="button" class="btn btn-primary" id="addExpenseBtn"><i class="bi bi-plus-lg me-1"></i> Add expense</button>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <table class="table table-hover align-middle w-100" id="expensesTable">
            <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Payee</th><th>Order</th><th>Method</th><th>Amount</th><th class="text-end no-export">Actions</th></tr></thead>
            <tbody>
                @foreach ($expenses as $row)
                <tr class="{{ $row->isVoided() ? 'text-decoration-line-through text-muted' : '' }}">
                    <td>{{ $row->expense_date->format('d M Y') }}</td>
                    <td>{{ $row->category }}</td>
                    <td>{{ $row->description }}@if ($row->reference)<div class="small text-muted">Ref: {{ $row->reference }}</div>@endif</td>
                    <td>{{ $row->payee->name ?? '—' }}</td>
                    <td>{{ $row->order->order_number ?? '—' }}</td>
                    <td>{{ \App\Models\Expense::METHODS[$row->payment_method] ?? '—' }}</td>
                    <td>{{ formatNaira($row->amount, 2) }}</td>
                    <td class="text-end no-export text-nowrap">
                        @if ($row->isVoided())
                            <span class="badge text-bg-secondary" title="{{ $row->void_reason }}">Voided</span>
                        @else
                            @php
                                $payload = [
                                    'id' => $row->id, 'expense_date' => $row->expense_date->toDateString(), 'category' => $row->category,
                                    'description' => $row->description, 'amount' => (float) $row->amount, 'payment_method' => $row->payment_method,
                                    'reference' => $row->reference, 'payee_contact_id' => $row->payee_contact_id, 'order_id' => $row->order_id,
                                ];
                            @endphp
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-edit-expense" data-expense='{{ json_encode($payload) }}'>Edit</button>
                            @if ($canVoid)
                                <button type="button" class="btn btn-sm btn-outline-danger btn-void-expense"
                                    data-url="{{ route('company.expenses.void', ['company' => $company->slug, 'expense' => $row->id]) }}">Void</button>
                            @endif
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="expenseForm" method="POST" action="{{ route('company.expenses.store', ['company' => $company->slug]) }}">
                @csrf
                <input type="hidden" name="_method" id="expenseMethod" value="PUT" disabled>
                <div class="modal-header"><h5 class="modal-title" id="expenseTitle">Add expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    @if ($errors->any())<div class="alert alert-danger small">{{ $errors->first() }}</div>@endif
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control" name="expense_date" id="eDate" max="{{ now()->toDateString() }}" required></div>
                        <div class="col-md-6"><label class="form-label">Amount (₦)</label><input type="number" min="0.01" step="0.01" class="form-control" name="amount" id="eAmount" required></div>
                        <div class="col-md-6"><label class="form-label">Category</label>
                            <input type="text" list="expenseCategories" class="form-control" name="category" id="eCategory" maxlength="100" required>
                            <datalist id="expenseCategories">@foreach ($categories as $cat)<option value="{{ $cat }}">@endforeach</datalist></div>
                        <div class="col-md-6"><label class="form-label">Payment method</label>
                            <select class="form-select" name="payment_method" id="eMethod"><option value="">—</option>@foreach (\App\Models\Expense::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label">Description</label><input type="text" class="form-control" name="description" id="eDesc" maxlength="255" required></div>
                        <div class="col-md-6"><label class="form-label">Paid to (optional)</label>
                            <select class="form-select" name="payee_contact_id" id="ePayee"><option value="">—</option>@foreach ($payees as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label">For order / job (optional)</label>
                            <select class="form-select" name="order_id" id="eOrder"><option value="">—</option>@foreach ($orders as $o)<option value="{{ $o->id }}">{{ $o->order_number }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label">Reference</label><input type="text" class="form-control" name="reference" id="eRef" maxlength="100" placeholder="Receipt or transfer reference"></div>
                    </div>
                    <div class="form-text mt-2">Do not enter the cost of goods bought for resale here: that comes from the unit cost on Stock, and entering it twice would double count.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="voidModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" id="voidForm">@csrf
            <div class="modal-header"><h5 class="modal-title">Void expense</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><label class="form-label">Reason</label><input type="text" class="form-control" name="void_reason" maxlength="255" required></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Void</button></div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    $('#expensesTable').DataTable({ ordering: false, pageLength: 25, language: { emptyTable: 'No expenses in this period' } });
    var modal = new bootstrap.Modal($('#expenseModal')[0]);
    var storeUrl = "{{ route('company.expenses.store', ['company' => $company->slug]) }}";
    var updateUrl = "{{ route('company.expenses.update', ['company' => $company->slug, 'expense' => '__ID__']) }}";

    $('#addExpenseBtn').on('click', function() {
        $('#expenseForm')[0].reset();
        $('#expenseForm').attr('action', storeUrl);
        $('#expenseMethod').prop('disabled', true);
        $('#expenseTitle').text('Add expense');
        $('#eDate').val("{{ now()->toDateString() }}");
        modal.show();
    });
    $('#expensesTable tbody').on('click', '.btn-edit-expense', function() {
        var e = $(this).data('expense');
        $('#expenseForm').attr('action', updateUrl.replace('__ID__', e.id));
        $('#expenseMethod').prop('disabled', false);
        $('#expenseTitle').text('Edit expense');
        $('#eDate').val(e.expense_date); $('#eAmount').val(e.amount); $('#eCategory').val(e.category);
        $('#eMethod').val(e.payment_method || ''); $('#eDesc').val(e.description);
        $('#ePayee').val(e.payee_contact_id || ''); $('#eOrder').val(e.order_id || ''); $('#eRef').val(e.reference || '');
        modal.show();
    });
    $('#expensesTable tbody').on('click', '.btn-void-expense', function() {
        $('#voidForm').attr('action', $(this).data('url'));
        new bootstrap.Modal($('#voidModal')[0]).show();
    });
    @if ($errors->any()) modal.show(); @endif
});
</script>
@endpush
