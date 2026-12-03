@extends('layouts.app')

@section('title', 'Product details')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Product details</h1>
        <p class="text-muted small mb-0">Model, capacity, warranty, reorder level, serial tracking and installation option for each product. Names and prices stay on Products.</p>
    </div>
    <a href="{{ route('company.helion.units.index', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">Serial units</a>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Product</th><th>Model</th><th>kW</th><th>Battery</th><th>Warranty</th><th>Reorder at</th><th>In stock</th><th>Serials</th><th>Installation</th><th></th></tr></thead>
        <tbody>
        @foreach ($products as $p)
            @php $payload = $p->only(['id', 'name', 'model_code', 'capacity_kw', 'battery_type', 'charging_options', 'spec_notes', 'reorder_level', 'warranty_months', 'tracks_serials', 'installation_mode', 'installation_price']); @endphp
            <tr>
                <td>{{ $p->name }}</td><td>{{ $p->model_code ?: '—' }}</td>
                <td>{{ $p->capacity_kw !== null ? $p->capacity_kw + 0 : '—' }}</td><td>{{ $p->battery_type ?: '—' }}</td>
                <td>{{ $p->warranty_months ? $p->warranty_months.' mo' : '—' }}</td>
                <td>{{ $p->reorder_level !== null ? $p->reorder_level + 0 : '—' }}</td>
                <td>{{ isset($inStock[$p->id]) ? $inStock[$p->id] + 0 : 0 }}</td>
                <td>{!! $p->tracks_serials ? '<span class="badge text-bg-success">Tracked</span>' : '—' !!}</td>
                <td>{{ $modes[$p->installation_mode] ?? '—' }}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary edit-btn" data-p='@json($payload)'>Edit</button></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div></div>

<div class="modal fade" id="pModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="POST" class="modal-content" id="pForm">
    @csrf @method('PUT')
    <div class="modal-header"><h5 class="modal-title" id="pTitle">Edit</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label">Model code</label><input name="model_code" id="fModel" class="form-control" maxlength="80"></div>
        <div class="col-md-2"><label class="form-label">Capacity (kW)</label><input type="number" min="0" step="0.01" name="capacity_kw" id="fKw" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Battery type</label><input name="battery_type" id="fBat" class="form-control" maxlength="80"></div>
        <div class="col-md-3"><label class="form-label">Charging</label><input name="charging_options" id="fChg" class="form-control" maxlength="120" placeholder="Grid, solar, both"></div>
        <div class="col-md-3"><label class="form-label">Warranty (months)</label><input type="number" min="0" max="240" name="warranty_months" id="fWar" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Reorder level</label><input type="number" min="0" step="0.01" name="reorder_level" id="fRe" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Installation</label>
            <select name="installation_mode" id="fIns" class="form-select">@foreach ($modes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Installation price (₦)</label><input type="number" min="0" step="0.01" name="installation_price" id="fInsPrice" class="form-control" placeholder="for optional / separate"></div>
        <div class="col-md-3"><div class="form-check mt-4"><input type="checkbox" class="form-check-input" name="tracks_serials" value="1" id="fTrack"><label class="form-check-label" for="fTrack">Track serial numbers</label></div></div>
        <div class="col-12"><label class="form-label">Specification notes</label><textarea name="spec_notes" id="fNotes" rows="2" class="form-control" maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>
@endsection

@push('scripts')
<script>
$(function() {
    var url = "{{ route('company.helion.products.update', ['company' => $company->slug, 'product' => '__ID__']) }}";
    var modal = new bootstrap.Modal($('#pModal')[0]);
    $('.edit-btn').on('click', function() {
        var p = $(this).data('p');
        $('#pForm').attr('action', url.replace('__ID__', p.id));
        $('#pTitle').text(p.name);
        $('#fModel').val(p.model_code || ''); $('#fKw').val(p.capacity_kw || ''); $('#fBat').val(p.battery_type || '');
        $('#fChg').val(p.charging_options || ''); $('#fWar').val(p.warranty_months || ''); $('#fRe').val(p.reorder_level || '');
        $('#fIns').val(p.installation_mode || 'none'); $('#fInsPrice').val(p.installation_price || ''); $('#fTrack').prop('checked', !!p.tracks_serials); $('#fNotes').val(p.spec_notes || '');
        modal.show();
    });
});
</script>
@endpush
