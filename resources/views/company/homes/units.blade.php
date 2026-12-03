@extends('layouts.app')

@section('title', 'Sales inventory')

@section('content')
@php
    $cats = \App\Models\PropertyUnit::CATEGORIES;
    $stat = \App\Models\PropertyUnit::SALE_STATUSES;
    $badge = ['available' => 'success', 'reserved' => 'warning', 'sold' => 'primary', 'handed_over' => 'secondary', 'jv_developer' => 'info', 'withdrawn' => 'dark'];
    $canManage = auth()->user()->can('homes.manage');
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Sales inventory</h1>
        <p class="text-muted small mb-0">Plots, units and buildings for sale. Create the estate first on Properties, then add its units here.</p>
    </div>
    @if ($canManage)
        <button type="button" class="btn btn-primary" id="addUnitBtn"><i class="bi bi-plus-lg me-1"></i> Add unit</button>
    @endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach (['available' => 'Available', 'reserved' => 'Reserved', 'sold' => 'Sold', 'handed_over' => 'Handed over'] as $k => $label)
        <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">{{ $label }}</div>
            <div class="h4 mb-0">{{ $cards[$k]['count'] }}</div>
            <div class="small text-muted">{{ formatNaira($cards[$k]['value']) }}</div>
        </div></div></div>
    @endforeach
</div>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-3">
        <select name="estate" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All estates</option>
            @foreach ($estates as $e)<option value="{{ $e->id }}" @selected(($filters['estate'] ?? '') === $e->id)>{{ $e->title }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-3">
        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All statuses</option>
            @foreach ($stat as $k => $label)@continue($k === 'not_for_sale')<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-3">
        <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($cats as $k => $label)<option value="{{ $k }}" @selected(($filters['category'] ?? '') === $k)>{{ $label }}</option>@endforeach
        </select>
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Estate</th><th>Unit / plot</th><th>Size</th><th>Category</th><th class="text-end">Price</th><th>VAT</th><th>Status</th><th>Agent</th><th>Buyer</th><th></th></tr></thead>
            <tbody>
            @forelse ($units as $u)
                @php
                    $payload = ['id' => $u->id, 'property_id' => $u->property_id, 'unit_label' => $u->unit_label, 'plot_number' => $u->plot_number,
                        'size' => $u->size, 'category' => $u->category, 'sale_price' => $u->sale_price, 'vat_exempt' => $u->vat_exempt,
                        'agent_id' => $u->agent_id, 'sale_status' => $u->sale_status,
                        'locked' => in_array($u->sale_status, ['reserved', 'sold', 'handed_over'], true)];
                @endphp
                <tr>
                    <td>{{ $u->property->title ?? '—' }}</td>
                    <td class="fw-semibold">{{ $u->unit_label }}@if ($u->plot_number)<div class="small text-muted">Plot {{ $u->plot_number }}</div>@endif</td>
                    <td>{{ $u->size ?: '—' }}</td>
                    <td>{{ $cats[$u->category] ?? '—' }}</td>
                    <td class="text-end">{{ $u->sale_price !== null ? formatNaira($u->sale_price) : '—' }}</td>
                    <td>{!! $u->vat_exempt ? '<span class="badge text-bg-light">Exempt</span>' : '<span class="badge text-bg-warning-subtle text-warning-emphasis">Taxable</span>' !!}</td>
                    <td><span class="badge text-bg-{{ $badge[$u->sale_status] ?? 'light' }}">{{ $stat[$u->sale_status] ?? $u->sale_status }}</span></td>
                    <td>{{ $u->agent->name ?? '—' }}</td>
                    <td>{{ $u->order->contact->name ?? '—' }}@if ($u->order)<div class="small text-muted">{{ $u->order->order_number }}</div>@endif</td>
                    <td class="text-end">
                        @if ($canManage)
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-edit-unit" data-unit="{{ json_encode($payload) }}"><i class="bi bi-pencil"></i></button>
                            @if ($u->sale_status === 'sold')
                                <form method="POST" action="{{ route('company.homes.units.handover', ['company' => $company->slug, 'unit' => $u->id]) }}" class="d-inline">
                                    @csrf @method('PATCH')
                                    <button class="btn btn-sm btn-outline-success" onclick="return confirm('Mark this unit as handed over to the buyer?')">Handover</button>
                                </form>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-muted">No units yet. Add the estate on Properties, then add its plots and units here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($canManage)
<div class="modal fade" id="unitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="unitForm" method="POST" action="{{ route('company.homes.units.store', ['company' => $company->slug]) }}">
                @csrf
                <input type="hidden" name="_method" id="unitMethod" value="">
                <div class="modal-header"><h5 class="modal-title" id="unitModalTitle">Add unit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3" id="estateRow">
                        <label class="form-label">Estate</label>
                        <select name="property_id" id="uEstate" class="form-select" required>
                            <option value="">— Select —</option>
                            @foreach ($estates as $e)<option value="{{ $e->id }}">{{ $e->title }}</option>@endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Unit / plot label</label><input type="text" name="unit_label" id="uLabel" class="form-control" required placeholder="e.g. Block A, Flat 3"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Plot number</label><input type="text" name="plot_number" id="uPlot" class="form-control"></div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Size</label><input type="text" name="size" id="uSize" class="form-control" placeholder="e.g. 500 sqm"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Category</label>
                            <select name="category" id="uCategory" class="form-select" required>
                                @foreach ($cats as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Sale price (₦)</label><input type="number" min="0" step="0.01" name="sale_price" id="uPrice" class="form-control" required></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Agent</label>
                            <select name="agent_id" id="uAgent" class="form-select"><option value="">— None —</option>
                                @foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input type="hidden" name="vat_exempt" value="0">
                        <input class="form-check-input" type="checkbox" name="vat_exempt" value="1" id="uVat" checked>
                        <label class="form-check-label" for="uVat">VAT-exempt (land and buildings)</label>
                    </div>
                    <div class="mb-1" id="statusRow" style="display:none">
                        <label class="form-label">Availability</label>
                        <select name="sale_status" id="uStatus" class="form-select"><option value="available">Available</option><option value="withdrawn">Withdrawn</option></select>
                    </div>
                    <div class="small text-muted" id="lockedNote" style="display:none">This unit is reserved or sold, so its price and VAT setting are locked.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
@if ($canManage)
<script>
(function () {
    var modalEl = document.getElementById('unitModal');
    var modal = new bootstrap.Modal(modalEl);
    var form = document.getElementById('unitForm');
    var storeUrl = @json(route('company.homes.units.store', ['company' => $company->slug]));
    var updateUrl = @json(route('company.homes.units.update', ['company' => $company->slug, 'unit' => '__ID__']));
    function $(id) { return document.getElementById(id); }

    $('addUnitBtn').addEventListener('click', function () {
        form.reset(); form.action = storeUrl; $('unitMethod').value = '';
        $('unitModalTitle').textContent = 'Add unit';
        $('estateRow').style.display = ''; $('uEstate').required = true;
        $('statusRow').style.display = 'none'; $('lockedNote').style.display = 'none';
        $('uPrice').readOnly = false; $('uVat').disabled = false;
        modal.show();
    });

    document.querySelectorAll('.btn-edit-unit').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var u = JSON.parse(btn.getAttribute('data-unit'));
            form.reset(); form.action = updateUrl.replace('__ID__', u.id); $('unitMethod').value = 'PUT';
            $('unitModalTitle').textContent = 'Edit ' + u.unit_label;
            $('estateRow').style.display = 'none'; $('uEstate').required = false;
            $('uLabel').value = u.unit_label; $('uPlot').value = u.plot_number || ''; $('uSize').value = u.size || '';
            $('uCategory').value = u.category || 'land_sale'; $('uPrice').value = u.sale_price || '';
            $('uAgent').value = u.agent_id || ''; $('uVat').checked = !!u.vat_exempt;
            $('uPrice').readOnly = u.locked; $('uVat').disabled = u.locked;
            $('lockedNote').style.display = u.locked ? '' : 'none';
            var canToggle = (u.sale_status === 'available' || u.sale_status === 'withdrawn');
            $('statusRow').style.display = canToggle ? '' : 'none';
            if (canToggle) { $('uStatus').value = u.sale_status; }
            modal.show();
        });
    });
})();
</script>
@endif
@endpush
