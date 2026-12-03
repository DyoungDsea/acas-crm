@php $v = fn ($k, $d = '') => old($k, $s?->{$k} ?? $d); $dt = fn ($k) => old($k, $s?->{$k}?->toDateString()); @endphp
<div class="row g-2">
    <div class="col-md-2"><label class="form-label small">Direction</label>
        <select name="direction" class="form-select form-select-sm">@foreach (['import' => 'Import', 'export' => 'Export'] as $k => $l)<option value="{{ $k }}" @selected($v('direction', 'import') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Status</label>
        <select name="status" class="form-select form-select-sm">@foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($v('status', 'sourcing') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small">Purchase order</label>
        <select name="purchase_order_id" class="form-select form-select-sm"><option value="">None</option>@foreach ($pos as $p)<option value="{{ $p->id }}" @selected($v('purchase_order_id') === $p->id)>{{ $p->po_number }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Supplier</label>
        <select name="supplier_contact_id" class="form-select form-select-sm"><option value="">None</option>@foreach ($vendors as $c)<option value="{{ $c->id }}" @selected($v('supplier_contact_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label small">Customs agent / forwarder</label>
        <select name="agent_contact_id" class="form-select form-select-sm"><option value="">None</option>@foreach ($vendors as $c)<option value="{{ $c->id }}" @selected($v('agent_contact_id') === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small">Origin country</label><input name="origin_country" value="{{ $v('origin_country') }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Destination</label><input name="destination" value="{{ $v('destination') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">ETA</label><input type="date" name="eta" value="{{ $dt('eta') }}" class="form-control form-control-sm"></div>
    <div class="col-md-2"><label class="form-label small">Arrived on</label><input type="date" name="arrived_on" value="{{ $dt('arrived_on') }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">B/L or airway bill no.</label><input name="bl_number" value="{{ $v('bl_number') }}" class="form-control form-control-sm"></div>
    <div class="col-md-3"><label class="form-label small">Container no.</label><input name="container_no" value="{{ $v('container_no') }}" class="form-control form-control-sm"></div>
    <div class="col-md-4"><label class="form-label small">Customs status</label><input name="customs_status" value="{{ $v('customs_status') }}" class="form-control form-control-sm" placeholder="e.g. assessment, examination, released"></div>
    <div class="col-12"><label class="form-label small">Notes</label><textarea name="notes" rows="2" class="form-control form-control-sm">{{ $v('notes') }}</textarea></div>
</div>
