@extends('layouts.app')

@section('title', 'Job card ' . $job->job_number)

@section('content')
@php
    $parts = $job->lines->where('kind', 'part');
    $labour = $job->lines->where('kind', 'labour');
    $partsTotal = $parts->sum(fn ($l) => $l->total());
    $labourTotal = $labour->sum(fn ($l) => $l->total());
    $billed = (bool) $job->order_id;
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $productsData = $products->map(fn ($p) => ['id' => $p->id, 'price' => (float) $p->unit_price])->values();
@endphp
<div class="mb-3">
    <a href="{{ route('company.jobcards.index', ['company' => $company->slug]) }}" class="small text-decoration-none">← Job cards</a>
    <h1 class="h4 mb-1 mt-1">{{ $job->job_number }} · {{ $job->title }}</h1>
    <p class="text-muted small mb-0">{{ $job->contact->name ?? 'No customer' }} · {{ $job->status->name ?? '' }}@if ($job->assignee) · technician {{ $job->assignee->name }}@endif @if ($job->description) · {{ $job->description }}@endif</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">Vehicle</div>
            <form method="POST" action="{{ route('company.jobcards.vehicle', ['company' => $company->slug, 'job' => $job->id]) }}">@csrf
                <select name="client_vehicle_id" class="form-select form-select-sm mb-2"><option value="">— none —</option>
                    @foreach ($vehicles as $v)<option value="{{ $v->id }}" @selected($job->client_vehicle_id === $v->id)>{{ $v->label() }}</option>@endforeach</select>
                <input type="number" name="odometer" value="{{ $job->odometer }}" class="form-control form-control-sm mb-2" placeholder="Odometer in (km)">
                <button class="btn btn-outline-primary btn-sm">Save</button>
            </form>
            @if ($job->vehicle)<a class="small text-decoration-none d-block mt-2" href="{{ route('company.fleet.vehicles.show', ['company' => $company->slug, 'vehicle' => $job->client_vehicle_id]) }}">Open vehicle record</a>@endif
        </div></div>

        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Totals</div>
            <div class="d-flex justify-content-between small"><span>Parts</span><span>{{ formatNaira($partsTotal, 2) }}</span></div>
            <div class="d-flex justify-content-between small"><span>Labour</span><span>{{ formatNaira($labourTotal, 2) }}</span></div>
            <div class="d-flex justify-content-between fw-semibold border-top mt-1 pt-1"><span>Total</span><span>{{ formatNaira($partsTotal + $labourTotal, 2) }}</span></div>
            <div class="mt-3">
                @if ($billed)
                    <span class="badge text-bg-success">Billed</span> <a class="small text-decoration-none" href="{{ route('company.vehicle-transactions.index', ['company' => $company->slug]) }}">Order {{ $job->order->order_number ?? '' }}</a>
                    <div class="small text-muted mt-1">Record the payment on the Payments page.</div>
                @else
                    <form method="POST" action="{{ route('company.jobcards.bill', ['company' => $company->slug, 'job' => $job->id]) }}" onsubmit="return confirm('Bill this job card? Lines can no longer change.')">@csrf<button class="btn btn-primary btn-sm" @disabled($job->lines->isEmpty())>Bill job card</button></form>
                @endif
            </div>
        </div></div>
    </div>

    <div class="col-lg-8">
        @foreach (['Parts' => $parts, 'Labour' => $labour] as $title => $set)
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-semibold mb-2">{{ $title }}</div>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Description</th><th class="text-end">{{ $title === 'Labour' ? 'Hours' : 'Qty' }}</th><th class="text-end">Price</th><th class="text-end">Total</th><th></th></tr></thead>
                <tbody>
                @forelse ($set as $l)
                    <tr><td>{{ $l->description }}</td><td class="text-end">{{ $n($l->quantity) }}</td><td class="text-end">{{ formatNaira($l->unit_price, 2) }}</td><td class="text-end">{{ formatNaira($l->total(), 2) }}</td>
                        <td class="text-end">@unless ($billed)<form method="POST" action="{{ route('company.jobcards.lines.destroy', ['company' => $company->slug, 'job' => $job->id, 'line' => $l->id]) }}">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">Remove</button></form>@endunless</td></tr>
                @empty
                    <tr><td colspan="5" class="text-muted small">None added.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div>
        @endforeach

        @unless ($billed)
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold mb-2">Add a part or labour</div>
            <form method="POST" action="{{ route('company.jobcards.lines.store', ['company' => $company->slug, 'job' => $job->id]) }}" class="row g-2" id="lineForm">@csrf
                <div class="col-md-3"><select name="kind" class="form-select form-select-sm"><option value="part">Part</option><option value="labour">Labour</option></select></div>
                <div class="col-md-5"><select name="product_id" id="lineProduct" class="form-select form-select-sm"><option value="">— from catalogue (optional) —</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-md-4"><input name="description" class="form-control form-control-sm" placeholder="Description"></div>
                <div class="col-md-3"><input type="number" step="0.01" name="quantity" value="1" class="form-control form-control-sm" placeholder="Qty / hours" required></div>
                <div class="col-md-3"><input type="number" step="0.01" name="unit_price" id="linePrice" class="form-control form-control-sm" placeholder="Price (₦)"></div>
                <div class="col-md-3"><button class="btn btn-primary btn-sm w-100">Add</button></div>
            </form>
            <div class="form-text">Picking a catalogue item fills its price. Parts here are billed but do not draw down stock.</div>
        </div></div>
        <script>
            (function () {
                var prices = {};
                @json($productsData).forEach(function (p) { prices[p.id] = p.price; });
                var sel = document.getElementById('lineProduct'), price = document.getElementById('linePrice');
                sel.addEventListener('change', function () { if (prices[sel.value] !== undefined && !price.value) price.value = prices[sel.value]; });
            })();
        </script>
        @endunless
    </div>
</div>
@endsection
