@extends('layouts.app')

@section('title', 'Service contracts')

@section('content')
@php
    $canManage = auth()->user()->can('contracts.manage');
    $freq = \App\Models\ServiceContract::FREQUENCIES;
    $badge = ['active' => 'success', 'paused' => 'warning', 'ended' => 'secondary'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Service contracts</h1>
        <p class="text-muted small mb-0">Recurring services and fixed-term contracts. Each billing period becomes an ordinary invoice; record payments on Payments.</p>
    </div>
    @if ($canManage)
        <div class="d-flex gap-2">
            @if ($cards['due'] > 0)
                <form method="POST" action="{{ route('company.pharma.contracts.bill-due', ['company' => $company->slug]) }}">@csrf
                    <button class="btn btn-outline-primary" onclick="return confirm('Create invoices for every contract that is due?')">Bill all due ({{ $cards['due'] }})</button>
                </form>
            @endif
            <button type="button" class="btn btn-primary" id="addContractBtn"><i class="bi bi-plus-lg me-1"></i> New contract</button>
        </div>
    @endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ([['Active contracts', $cards['active'], ''], ['Due now', $cards['due'], $cards['due'] ? 'text-danger' : ''], ['Due now (amount)', formatNaira($cards['due_amount']), $cards['due'] ? 'text-danger' : ''], ['To bill in 30 days', formatNaira($cards['next30']), '']] as [$l, $v, $c])
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">{{ $l }}</div><div class="h5 mb-0 {{ $c }}">{{ $v }}</div></div></div></div>
    @endforeach
</div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Contract</th><th>Customer</th><th class="text-end">Amount</th><th>Every</th><th>Next invoice</th><th>Ends</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($contracts as $c)
            @php
                $due = $c->isDue();
                $payload = ['id' => $c->id, 'contact_id' => $c->contact_id, 'product_id' => $c->product_id, 'title' => $c->title, 'contract_type' => $c->contract_type,
                    'amount' => $c->amount, 'frequency' => $c->frequency, 'start_date' => $c->start_date->format('Y-m-d'), 'end_date' => optional($c->end_date)->format('Y-m-d'),
                    'due_days' => $c->due_days, 'auto_bill' => $c->auto_bill, 'notes' => $c->notes, 'billed' => $c->billed_count > 0];
            @endphp
            <tr>
                <td class="fw-semibold">{{ $c->title }}
                    <div class="small text-muted">{{ \App\Models\ServiceContract::TYPES[$c->contract_type] ?? '' }}@if ($c->product) · {{ $c->product->name }}@endif · {{ $c->billed_count }} invoice(s)@if ($c->auto_bill) · auto @endif</div></td>
                <td>{{ $c->contact->name ?? '—' }}</td>
                <td class="text-end">{{ formatNaira($c->amount, 2) }}</td>
                <td>{{ $freq[$c->frequency] ?? $c->frequency }}</td>
                <td class="{{ $due ? 'text-danger fw-semibold' : '' }}">{{ $c->next_billing_date ? $c->next_billing_date->format('d M Y') : '—' }}@if ($due)<div class="small">due</div>@endif</td>
                <td>{{ $c->end_date ? $c->end_date->format('d M Y') : 'open' }}</td>
                <td><span class="badge text-bg-{{ $badge[$c->status] ?? 'light' }}">{{ \App\Models\ServiceContract::STATUSES[$c->status] ?? $c->status }}</span></td>
                <td class="text-end text-nowrap">
                    @if ($canManage && $c->status !== 'ended')
                        @if ($due)
                            <form method="POST" class="d-inline" action="{{ route('company.pharma.contracts.bill', ['company' => $company->slug, 'contract' => $c->id]) }}">@csrf<button class="btn btn-sm btn-primary">Bill now</button></form>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-edit-contract" data-contract="{{ json_encode($payload) }}"><i class="bi bi-pencil"></i></button>
                        <form method="POST" class="d-inline" action="{{ route('company.pharma.contracts.status', ['company' => $company->slug, 'contract' => $c->id]) }}">@csrf @method('PATCH')
                            @if ($c->status === 'active')<input type="hidden" name="status" value="paused"><button class="btn btn-sm btn-outline-warning">Pause</button>
                            @else<input type="hidden" name="status" value="active"><button class="btn btn-sm btn-outline-success">Resume</button>@endif
                        </form>
                        <form method="POST" class="d-inline" action="{{ route('company.pharma.contracts.status', ['company' => $company->slug, 'contract' => $c->id]) }}">@csrf @method('PATCH')
                            <input type="hidden" name="status" value="ended"><button class="btn btn-sm btn-outline-danger" onclick="return confirm('End this contract? It cannot be restarted.')">End</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-muted">No contracts yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>

@if ($canManage)
<div class="modal fade" id="contractModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form method="POST" id="contractForm" action="{{ route('company.pharma.contracts.store', ['company' => $company->slug]) }}">@csrf
        <input type="hidden" name="_method" id="cMethod" value="">
        <div class="modal-header"><h5 class="modal-title" id="cTitle">New contract</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row">
                <div class="col-md-6 mb-3"><label class="form-label">Customer</label>
                    <select name="contact_id" id="cContact" class="form-select" required><option value="">— Select —</option>@foreach ($contacts as $x)<option value="{{ $x->id }}">{{ $x->name }}</option>@endforeach</select></div>
                <div class="col-md-6 mb-3"><label class="form-label">Service</label>
                    <select name="product_id" id="cProduct" class="form-select"><option value="">— Custom —</option>@foreach ($services as $s)<option value="{{ $s->id }}" data-price="{{ $s->unit_price }}" data-name="{{ $s->name }}" data-kind="{{ $s->service_kind }}">{{ $s->name }}</option>@endforeach</select></div>
            </div>
            <div class="row">
                <div class="col-md-8 mb-3"><label class="form-label">Title</label><input type="text" name="title" id="cName" class="form-control" required placeholder="e.g. School wellness programme 2027"></div>
                <div class="col-md-4 mb-3"><label class="form-label">Type</label>
                    <select name="contract_type" id="cType" class="form-select">@foreach (\App\Models\ServiceContract::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3"><label class="form-label">Amount per invoice (₦)</label><input type="number" min="0.01" step="0.01" name="amount" id="cAmount" class="form-control" required></div>
                <div class="col-md-4 mb-3"><label class="form-label">Invoice every</label>
                    <select name="frequency" id="cFreq" class="form-select">@foreach ($freq as $k => $l)<option value="{{ $k }}" @selected($k === 'monthly')>{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-4 mb-3"><label class="form-label">Payment due after (days)</label><input type="number" min="0" max="365" name="due_days" id="cDue" class="form-control" value="14" required></div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3"><label class="form-label">First invoice / start date</label><input type="date" name="start_date" id="cStart" class="form-control" required></div>
                <div class="col-md-6 mb-3"><label class="form-label">End date <span class="text-muted" id="cEndHint">(optional)</span></label><input type="date" name="end_date" id="cEnd" class="form-control"></div>
            </div>
            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="auto_bill" value="1" id="cAuto"><label class="form-check-label" for="cAuto">Create invoices automatically when due (needs the daily schedule to be set up)</label></div>
            <div class="mb-1"><label class="form-label">Notes</label><textarea name="notes" id="cNotes" class="form-control" rows="2"></textarea></div>
            <div class="small text-muted mt-2" id="cLocked" style="display:none">Invoices have been raised, so the customer and start date can no longer change.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form></div></div></div>
@endif
@endsection

@push('scripts')
@if ($canManage)
<script>
(function () {
    var modal = new bootstrap.Modal(document.getElementById('contractModal'));
    var form = document.getElementById('contractForm');
    var storeUrl = @json(route('company.pharma.contracts.store', ['company' => $company->slug]));
    var updateUrl = @json(route('company.pharma.contracts.update', ['company' => $company->slug, 'contract' => '__ID__']));
    function g(id) { return document.getElementById(id); }

    function endHint() { g('cEnd').required = g('cType').value === 'contract'; g('cEndHint').textContent = g('cType').value === 'contract' ? '(required)' : '(optional)'; }
    g('cType').addEventListener('change', endHint);

    // picking a catalogue service fills the title, price and type
    g('cProduct').addEventListener('change', function () {
        var o = this.options[this.selectedIndex];
        if (!o.value) { return; }
        if (!g('cName').value) { g('cName').value = o.dataset.name; }
        g('cAmount').value = o.dataset.price;
        if (o.dataset.kind === 'contract' || o.dataset.kind === 'recurring') { g('cType').value = o.dataset.kind; endHint(); }
    });

    function lock(on) { g('cContact').disabled = on; g('cStart').readOnly = on; g('cLocked').style.display = on ? '' : 'none'; }

    g('addContractBtn').addEventListener('click', function () {
        form.reset(); form.action = storeUrl; g('cMethod').value = ''; g('cTitle').textContent = 'New contract'; lock(false); endHint(); modal.show();
    });
    document.querySelectorAll('.btn-edit-contract').forEach(function (b) {
        b.addEventListener('click', function () {
            var c = JSON.parse(b.getAttribute('data-contract'));
            form.reset(); form.action = updateUrl.replace('__ID__', c.id); g('cMethod').value = 'PUT'; g('cTitle').textContent = 'Edit contract';
            g('cContact').value = c.contact_id; g('cProduct').value = c.product_id || ''; g('cName').value = c.title; g('cType').value = c.contract_type;
            g('cAmount').value = c.amount; g('cFreq').value = c.frequency; g('cDue').value = c.due_days; g('cStart').value = c.start_date; g('cEnd').value = c.end_date || '';
            g('cAuto').checked = !!c.auto_bill; g('cNotes').value = c.notes || '';
            lock(c.billed); endHint(); modal.show();
        });
    });
    // a disabled select is not submitted, so enable it again just before sending
    form.addEventListener('submit', function () { g('cContact').disabled = false; });
})();
</script>
@endif
@endpush
