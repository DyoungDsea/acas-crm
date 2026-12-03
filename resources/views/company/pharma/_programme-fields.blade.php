{{-- Shared by the "new programme" and "edit programme" forms. $programme is null when creating. --}}
<div class="mb-3"><label class="form-label">Title</label>
    <input type="text" name="title" class="form-control" required value="{{ old('title', $programme->title ?? '') }}" placeholder="e.g. Community nutrition week"></div>
<div class="mb-3"><label class="form-label">Sponsor (who pays)</label>
    <select name="sponsor_contact_id" class="form-select"><option value="">— None yet —</option>
        @foreach ($contacts as $c)<option value="{{ $c->id }}" @selected(old('sponsor_contact_id', $programme->sponsor_contact_id ?? '') === $c->id)>{{ $c->name }}</option>@endforeach
    </select></div>
<div class="row">
    <div class="col-md-6 mb-3"><label class="form-label">Starts</label><input type="date" name="programme_date" class="form-control" required value="{{ old('programme_date', optional($programme->programme_date ?? null)->format('Y-m-d')) }}"></div>
    <div class="col-md-6 mb-3"><label class="form-label">Ends</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date', optional($programme->end_date ?? null)->format('Y-m-d')) }}"></div>
</div>
<div class="row">
    <div class="col-md-8 mb-3"><label class="form-label">Location</label><input type="text" name="location" class="form-control" value="{{ old('location', $programme->location ?? '') }}"></div>
    <div class="col-md-4 mb-3"><label class="form-label">Target people</label><input type="number" min="0" name="target_beneficiaries" class="form-control" value="{{ old('target_beneficiaries', $programme->target_beneficiaries ?? '') }}"></div>
</div>
<div class="mb-3"><label class="form-label">Status</label>
    <select name="status" class="form-select">@foreach ($stat as $k => $l)<option value="{{ $k }}" @selected(old('status', $programme->status ?? 'planned') === $k)>{{ $l }}</option>@endforeach</select></div>
<div class="mb-1"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2">{{ old('notes', $programme->notes ?? '') }}</textarea></div>
