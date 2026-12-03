@php $f = fn ($k, $d = '') => old($k, $farm?->{$k} ?? $d); @endphp
<div class="row g-2">
    @unless ($farm)
    <div class="col-md-4"><label class="form-label small">Customer (farm owner)</label>
        <select name="contact_id" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected(old('contact_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    @endunless
    <div class="col-md-4"><label class="form-label small">Farm name</label><input name="name" value="{{ $f('name') }}" class="form-control form-control-sm" required></div>
    <div class="col-md-4"><label class="form-label small">Location</label><input name="location" value="{{ $f('location') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Size</label><input type="number" step="0.01" name="size" value="{{ $f('size') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Unit</label><input name="size_unit" value="{{ $f('size_unit') }}" class="form-control form-control-sm" placeholder="ha, acres"></div>
    <div class="col-md-4"><label class="form-label small">Main activity</label><input name="main_activity" value="{{ $f('main_activity') }}" class="form-control form-control-sm"></div>
    <div class="col-md-4"><label class="form-label small">Crops</label><input name="crops" value="{{ $f('crops') }}" class="form-control form-control-sm" placeholder="maize, cassava"></div>
    <div class="col-md-4"><label class="form-label small">Livestock</label><input name="livestock" value="{{ $f('livestock') }}" class="form-control form-control-sm" placeholder="broilers, catfish"></div>
    @unless ($limited)
    <div class="col-md-4"><label class="form-label small">Field officer</label>
        <select name="assigned_to" class="form-select form-select-sm"><option value="">Unassigned</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($f('assigned_to') === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
    @endunless
    <div class="col-md-2"><label class="form-label small">Status</label>
        <select name="status" class="form-select form-select-sm"><option value="active" @selected($f('status', 'active') === 'active')>Active</option><option value="inactive" @selected($f('status') === 'inactive')>Inactive</option></select></div>
    <div class="col-12"><label class="form-label small">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm">{{ $f('notes') }}</textarea></div>
</div>
