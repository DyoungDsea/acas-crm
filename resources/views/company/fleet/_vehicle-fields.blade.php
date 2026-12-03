@php $f = fn ($k, $d = '') => old($k, $v?->{$k} ?? $d); $dt = fn ($k) => old($k, $v?->{$k}?->toDateString()); @endphp
<div class="row g-2">
    <div class="col-md-3"><label class="form-label small">Ownership</label>
        <select name="ownership" class="form-select form-select-sm">@foreach ($ownership as $k => $l)<option value="{{ $k }}" @selected($f('ownership', 'client') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-5"><label class="form-label small">Owner (client-owned only)</label>
        <select name="contact_id" class="form-select form-select-sm"><option value="">—</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected($f('contact_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small">Status</label>
        <select name="status" class="form-select form-select-sm">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($f('status', 'active') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Make</label><input name="make" value="{{ $f('make') }}" class="form-control form-control-sm" required></div>
    <div class="col-md-3"><label class="form-label small">Model</label><input name="model" value="{{ $f('model') }}" class="form-control form-control-sm" required></div>
    <div class="col-md-2"><label class="form-label small">Year</label><input type="number" name="year" value="{{ $f('year') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Colour</label><input name="colour" value="{{ $f('colour') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Odometer (km)</label><input type="number" name="odometer" value="{{ $f('odometer') }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Registration no.</label><input name="registration_number" value="{{ $f('registration_number') }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Chassis / VIN</label><input name="vin" value="{{ $f('vin') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Next service</label><input type="date" name="next_service_due" value="{{ $dt('next_service_due') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Insurance expiry</label><input type="date" name="insurance_expiry" value="{{ $dt('insurance_expiry') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Roadworthiness</label><input type="date" name="roadworthiness_expiry" value="{{ $dt('roadworthiness_expiry') }}" class="form-control form-control-sm"></div>
    <div class="col-12"><label class="form-label small">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm">{{ $f('notes') }}</textarea></div>
</div>
