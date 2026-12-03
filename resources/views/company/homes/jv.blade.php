@extends('layouts.app')

@section('title', 'Joint ventures')

@section('content')
@php
    $canManage = auth()->user()->can('jv.manage');
    $statuses = \App\Models\JvAgreement::STATUSES;
@endphp

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Joint ventures</h1>
        <p class="text-muted small mb-0">Land development: ACAS provides the land, the developer funds and builds, and the completed units are shared by the agreed ratio.</p>
    </div>
    @if ($canManage)<button type="button" class="btn btn-primary" id="addJvBtn"><i class="bi bi-plus-lg me-1"></i> New agreement</button>@endif
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

@forelse ($agreements as $a)
    @php
        $acasUnits = $a->allocations->where('party', 'acas');
        $devUnits = $a->allocations->where('party', 'developer');
        $acasVal = (float) $acasUnits->sum(fn ($x) => (float) ($x->unit->sale_price ?? 0));
        $devVal = (float) $devUnits->sum(fn ($x) => (float) ($x->unit->sale_price ?? 0));
        $totalVal = $acasVal + $devVal;
        $acasActual = $totalVal > 0 ? round($acasVal / $totalVal * 100, 1) : null;
        $payload = ['id' => $a->id, 'title' => $a->title, 'reference' => $a->reference, 'property_id' => $a->property_id,
            'partner_contact_id' => $a->partner_contact_id, 'acas_percent' => $a->acas_percent, 'developer_percent' => $a->developer_percent,
            'land_description' => $a->land_description, 'development_cost' => $a->development_cost, 'status' => $a->status,
            'signed_on' => optional($a->signed_on)->format('Y-m-d'), 'notes' => $a->notes];
    @endphp
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="h6 mb-0">{{ $a->title }} @if ($a->reference)<span class="text-muted small">· {{ $a->reference }}</span>@endif</div>
                    <div class="small text-muted">{{ $a->property->title ?? 'No estate linked' }} · Developer: {{ $a->partner->name ?? '—' }} · <span class="badge text-bg-light">{{ $statuses[$a->status] ?? $a->status }}</span></div>
                </div>
                @if ($canManage)<button type="button" class="btn btn-sm btn-outline-secondary btn-edit-jv" data-jv="{{ json_encode($payload) }}"><i class="bi bi-pencil"></i> Edit</button>@endif
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-4"><div class="small text-muted">Agreed ratio (ACAS : developer)</div><div class="fw-semibold">{{ rtrim(rtrim($a->acas_percent, '0'), '.') }}% : {{ rtrim(rtrim($a->developer_percent, '0'), '.') }}%</div></div>
                <div class="col-md-4"><div class="small text-muted">Allocated so far</div>
                    <div class="fw-semibold">ACAS {{ $acasUnits->count() }} · Developer {{ $devUnits->count() }}</div>
                    <div class="small text-muted">value {{ formatNaira($acasVal) }} : {{ formatNaira($devVal) }}@if ($acasActual !== null) ({{ $acasActual }}% : {{ round(100 - $acasActual, 1) }}%)@endif</div></div>
                <div class="col-md-4"><div class="small text-muted">Development cost</div><div class="fw-semibold">{{ $a->development_cost !== null ? formatNaira($a->development_cost) : '—' }}</div></div>
            </div>
            @if ($a->land_description)<p class="small mt-2 mb-0">{{ $a->land_description }}</p>@endif

            @if ($a->allocations->isNotEmpty())
                <div class="table-responsive mt-3"><table class="table table-sm mb-0">
                    <thead><tr><th>Unit</th><th>Goes to</th><th class="text-end">Value</th><th>Status</th><th></th></tr></thead><tbody>
                    @foreach ($a->allocations->sortBy(fn ($x) => $x->unit->unit_label) as $al)
                        <tr><td>{{ $al->unit->unit_label }}</td>
                            <td>{{ $al->party === 'acas' ? 'ACAS' : 'Developer' }}</td>
                            <td class="text-end">{{ $al->unit->sale_price !== null ? formatNaira($al->unit->sale_price) : '—' }}</td>
                            <td>{{ \App\Models\PropertyUnit::SALE_STATUSES[$al->unit->sale_status] ?? $al->unit->sale_status }}</td>
                            <td class="text-end">@if ($canManage)
                                <form method="POST" action="{{ route('company.homes.jv.release', ['company' => $company->slug, 'agreement' => $a->id, 'allocation' => $al->id]) }}">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0" onclick="return confirm('Remove this unit from the agreement?')">Remove</button></form>@endif</td></tr>
                    @endforeach</tbody></table></div>
            @endif

            @if ($canManage && ! empty($unallocated[$a->id]) && $unallocated[$a->id]->isNotEmpty())
                <form method="POST" action="{{ route('company.homes.jv.allocate', ['company' => $company->slug, 'agreement' => $a->id]) }}" class="mt-3 border-top pt-3">@csrf
                    <div class="small fw-semibold mb-2">Allocate completed units</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-7"><select name="unit_ids[]" class="form-select form-select-sm" multiple size="4" required>
                            @foreach ($unallocated[$a->id] as $u)<option value="{{ $u->id }}">{{ $u->unit_label }}@if ($u->plot_number) (Plot {{ $u->plot_number }})@endif @if ($u->sale_price !== null)— {{ formatNaira($u->sale_price) }}@endif</option>@endforeach
                        </select><div class="form-text">Hold Ctrl / Cmd to choose several.</div></div>
                        <div class="col-md-3"><select name="party" class="form-select form-select-sm"><option value="acas">To ACAS</option><option value="developer">To the developer</option></select></div>
                        <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Allocate</button></div>
                    </div>
                </form>
            @endif
        </div>
    </div>
@empty
    <div class="card border-0 shadow-sm"><div class="card-body text-muted">No joint-venture agreements yet.</div></div>
@endforelse

@if ($canManage)
<div class="modal fade" id="jvModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
    <form method="POST" id="jvForm" action="{{ route('company.homes.jv.store', ['company' => $company->slug]) }}">@csrf
        <input type="hidden" name="_method" id="jvMethod" value="">
        <div class="modal-header"><h5 class="modal-title" id="jvTitle">New agreement</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row">
                <div class="col-md-8 mb-3"><label class="form-label">Title</label><input type="text" name="title" id="jTitle" class="form-control" required></div>
                <div class="col-md-4 mb-3"><label class="form-label">Reference</label><input type="text" name="reference" id="jRef" class="form-control"></div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3"><label class="form-label">Estate</label><select name="property_id" id="jEstate" class="form-select"><option value="">— None —</option>@foreach ($estates as $e)<option value="{{ $e->id }}">{{ $e->title }}</option>@endforeach</select></div>
                <div class="col-md-6 mb-3"><label class="form-label">Developer</label><select name="partner_contact_id" id="jPartner" class="form-select"><option value="">— None —</option>@foreach ($partners as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
            </div>
            <div class="row">
                <div class="col-md-3 mb-3"><label class="form-label">ACAS share %</label><input type="number" min="0" max="100" step="0.01" name="acas_percent" id="jAcas" class="form-control" required></div>
                <div class="col-md-3 mb-3"><label class="form-label">Developer share %</label><input type="number" min="0" max="100" step="0.01" name="developer_percent" id="jDev" class="form-control" required></div>
                <div class="col-md-3 mb-3"><label class="form-label">Development cost (₦)</label><input type="number" min="0" step="0.01" name="development_cost" id="jCost" class="form-control"></div>
                <div class="col-md-3 mb-3"><label class="form-label">Signed on</label><input type="date" name="signed_on" id="jSigned" class="form-control"></div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3"><label class="form-label">Status</label><select name="status" id="jStatus" class="form-select">@foreach ($statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-8 mb-3"><label class="form-label">Land provided</label><input type="text" name="land_description" id="jLand" class="form-control" placeholder="Location, size, title documents"></div>
            </div>
            <div class="mb-1"><label class="form-label">Notes</label><textarea name="notes" id="jNotes" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save</button></div>
    </form></div></div></div>
@endif
@endsection

@push('scripts')
@if ($canManage)
<script>
(function () {
    var modal = new bootstrap.Modal(document.getElementById('jvModal'));
    var form = document.getElementById('jvForm');
    var storeUrl = @json(route('company.homes.jv.store', ['company' => $company->slug]));
    var updateUrl = @json(route('company.homes.jv.update', ['company' => $company->slug, 'agreement' => '__ID__']));
    function g(id) { return document.getElementById(id); }
    // typing one share fills the other, so they always add up to 100
    g('jAcas').addEventListener('input', function () { if (this.value !== '') g('jDev').value = Math.round((100 - this.value) * 100) / 100; });

    g('addJvBtn').addEventListener('click', function () {
        form.reset(); form.action = storeUrl; g('jvMethod').value = ''; g('jvTitle').textContent = 'New agreement'; modal.show();
    });
    document.querySelectorAll('.btn-edit-jv').forEach(function (b) {
        b.addEventListener('click', function () {
            var a = JSON.parse(b.getAttribute('data-jv'));
            form.reset(); form.action = updateUrl.replace('__ID__', a.id); g('jvMethod').value = 'PUT'; g('jvTitle').textContent = 'Edit agreement';
            g('jTitle').value = a.title; g('jRef').value = a.reference || ''; g('jEstate').value = a.property_id || ''; g('jPartner').value = a.partner_contact_id || '';
            g('jAcas').value = a.acas_percent; g('jDev').value = a.developer_percent; g('jCost').value = a.development_cost || '';
            g('jSigned').value = a.signed_on || ''; g('jStatus').value = a.status; g('jLand').value = a.land_description || ''; g('jNotes').value = a.notes || '';
            modal.show();
        });
    });
})();
</script>
@endif
@endpush
