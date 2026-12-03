@extends('layouts.app')

@section('title', $s->reference)

@section('content')
@php
    $have = $s->documents->groupBy('doc_type');
    $checklist = collect($docTypes)->except('other');
@endphp
<div class="mb-3">
    <a href="{{ route('company.shipments.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Shipments</a>
    <h1 class="h4 mb-1 mt-1">{{ $s->reference }} <span class="badge text-bg-secondary fs-6">{{ $statuses[$s->status] ?? $s->status }}</span></h1>
    <p class="text-muted small mb-0 text-capitalize">{{ $s->direction }}@if ($s->purchaseOrder) · <a class="text-decoration-none" href="{{ route('company.purchase-orders.show', ['company' => $company->slug, 'po' => $s->purchase_order_id]) }}">{{ $s->purchaseOrder->po_number }}</a>@endif</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Details</div>
            <form method="POST" action="{{ route('company.shipments.update', ['company' => $company->slug, 'shipment' => $s->id]) }}">@csrf @method('PUT')
                @include('company.kezong._shipment-fields')
                <button class="btn btn-primary btn-sm mt-3">Save</button>
            </form>
        </div></div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Documents</div>
            @foreach ($checklist as $k => $label)
                <div class="border-bottom py-1 small">
                    <div class="d-flex justify-content-between">
                        <span>{{ $label }}</span>
                        @if ($have->has($k))<span class="text-success">✓</span>@else<span class="text-muted">missing</span>@endif
                    </div>
                    @foreach ($have->get($k, collect()) as $d)
                        <div class="d-flex justify-content-between ps-3">
                            <a href="{{ route('company.shipments.docs.download', ['company' => $company->slug, 'shipment' => $s->id, 'doc' => $d->id]) }}" class="text-decoration-none">{{ $d->original_name }}</a>
                            <form method="POST" action="{{ route('company.shipments.docs.destroy', ['company' => $company->slug, 'shipment' => $s->id, 'doc' => $d->id]) }}" onsubmit="return confirm('Remove this file?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">Remove</button></form>
                        </div>
                    @endforeach
                </div>
            @endforeach
            @foreach ($have->get('other', collect()) as $d)
                <div class="d-flex justify-content-between border-bottom py-1 small"><a href="{{ route('company.shipments.docs.download', ['company' => $company->slug, 'shipment' => $s->id, 'doc' => $d->id]) }}" class="text-decoration-none">Other: {{ $d->original_name }}</a>
                    <form method="POST" action="{{ route('company.shipments.docs.destroy', ['company' => $company->slug, 'shipment' => $s->id, 'doc' => $d->id]) }}" onsubmit="return confirm('Remove this file?')">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">Remove</button></form></div>
            @endforeach

            <form method="POST" enctype="multipart/form-data" action="{{ route('company.shipments.docs.store', ['company' => $company->slug, 'shipment' => $s->id]) }}" class="mt-3">@csrf
                <div class="mb-2"><select name="doc_type" class="form-select form-select-sm">@foreach ($docTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div class="mb-2"><input type="file" name="file" class="form-control form-control-sm" required></div>
                <button class="btn btn-outline-primary btn-sm">Upload</button>
                <div class="form-text">PDF, image, Word, Excel or text, up to 15 MB.</div>
            </form>
        </div></div>
    </div>
</div>
@endsection
