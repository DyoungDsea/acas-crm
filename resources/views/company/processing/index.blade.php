@extends('layouts.app')

@section('title', 'Processing')

@section('content')
@php
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $oldOut = old('outputs', [['kind' => 'main'], ['kind' => 'byproduct'], []]);
    $stockMap = $products->mapWithKeys(fn ($p) => [$p->id => (float) ($onHand[$p->id] ?? 0)]);
@endphp
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Processing</h1>
        <p class="text-muted small mb-0">Turn raw stock into finished products (for example paddy into milled, packed rice). The raw stock is used up oldest first, and its cost plus the processing cost passes to the finished goods.</p>
    </div>
    <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#newRun">+ New processing run</button>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="collapse {{ $errors->any() ? 'show' : '' }} mb-3" id="newRun"><div class="card border-0 shadow-sm"><div class="card-body">
    <form method="POST" action="{{ route('company.processing.store', ['company' => $company->slug]) }}">@csrf
        <div class="row g-2 mb-3">
            <div class="col-md-4"><label class="form-label small">Raw product used</label>
                <select name="input_product_id" id="inProduct" class="form-select form-select-sm" required><option value="">Choose…</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('input_product_id') === $p->id)>{{ $p->name }}</option>@endforeach</select>
                <div class="form-text" id="inStock"></div></div>
            <div class="col-md-2"><label class="form-label small">Quantity used</label><input type="number" step="0.01" name="input_quantity" value="{{ old('input_quantity') }}" class="form-control form-control-sm" required></div>
            <div class="col-md-3"><label class="form-label small">Processing cost (₦)</label><input type="number" step="0.01" name="processing_cost" value="{{ old('processing_cost') }}" class="form-control form-control-sm" placeholder="milling, labour, bags"></div>
            <div class="col-md-3"><label class="form-label small">Date</label><input type="date" name="run_date" value="{{ old('run_date', now()->toDateString()) }}" class="form-control form-control-sm" required></div>
        </div>
        <div class="fw-semibold small mb-1">What comes out</div>
        <table class="table table-sm align-middle mb-2">
            <thead><tr><th>Finished product</th><th style="width:140px">Quantity</th><th style="width:170px">Type</th></tr></thead>
            <tbody>
            @foreach ($oldOut as $i => $o)
                <tr>
                    <td><select name="outputs[{{ $i }}][product_id]" class="form-select form-select-sm"><option value="">—</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(($o['product_id'] ?? '') === $p->id)>{{ $p->name }}</option>@endforeach</select></td>
                    <td><input type="number" step="0.01" name="outputs[{{ $i }}][quantity]" value="{{ $o['quantity'] ?? '' }}" class="form-control form-control-sm"></td>
                    <td><select name="outputs[{{ $i }}][kind]" class="form-select form-select-sm"><option value="main" @selected(($o['kind'] ?? 'main') === 'main')>Main product</option><option value="byproduct" @selected(($o['kind'] ?? '') === 'byproduct')>By-product (bran, husk…)</option></select></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="form-text mb-2">Empty rows are ignored. The full cost is shared across the main products by quantity; by-products are added to stock at no cost. Whatever is not listed is treated as loss.</div>
        <textarea name="notes" rows="2" class="form-control form-control-sm mb-2" placeholder="Notes (batch, machine, operator)">{{ old('notes') }}</textarea>
        <button class="btn btn-primary btn-sm">Run processing</button>
    </form>
</div></div></div>

<div class="card border-0 shadow-sm"><div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Run</th><th>Used</th><th class="text-end">Cost in</th><th>Produced</th><th class="text-end">Cost per unit</th></tr></thead>
        <tbody>
        @forelse ($runs as $r)
            <tr>
                <td class="fw-semibold">{{ $r->run_number }}<div class="small text-muted fw-normal">{{ $r->run_date->format('d M Y') }}{{ $r->creator ? ' · ' . $r->creator->name : '' }}</div></td>
                <td>{{ $n($r->input_quantity) }} × {{ $r->input->name ?? '' }}</td>
                <td class="text-end">{{ formatNaira($r->totalCost()) }}<div class="small text-muted">raw {{ formatNaira($r->input_cost) }} + processing {{ formatNaira($r->processing_cost) }}</div></td>
                <td class="small">@foreach ($r->outputs as $o){{ $n($o->quantity) }} × {{ $o->product->name ?? '' }}@if ($o->kind === 'byproduct') <span class="text-muted">(by-product)</span>@endif<br>@endforeach</td>
                <td class="text-end">@foreach ($r->outputs->where('kind', 'main')->unique('unit_cost') as $o){{ formatNaira($o->unit_cost, 2) }}@endforeach</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-muted text-center py-4">No processing runs yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div></div>
<div class="mt-3">{{ $runs->links() }}</div>

<script>
    (function () {
        var stock = @json($stockMap), sel = document.getElementById('inProduct'), out = document.getElementById('inStock');
        function show() { out.textContent = sel.value ? ('In stock: ' + (stock[sel.value] || 0)) : ''; }
        sel.addEventListener('change', show); show();
    })();
</script>
@endsection
