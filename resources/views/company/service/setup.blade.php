@extends('layouts.app')

@section('title', 'Service setup')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Service categories &amp; statuses</h1>
        <p class="text-muted small mb-0">Names are never deleted, only renamed or switched off, so old jobs keep their history.</p>
    </div>
    <a href="{{ route('company.service.index', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">Back to jobs</a>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm"><div class="card-header bg-transparent fw-semibold">Categories</div>
            <div class="card-body">
                @foreach ($categories as $c)
                    <form method="POST" class="d-flex gap-2 mb-2" action="{{ route('company.service.categories.update', ['company' => $company->slug, 'category' => $c->id]) }}">
                        @csrf @method('PUT')
                        <input name="name" value="{{ $c->name }}" class="form-control form-control-sm" required maxlength="120">
                        <div class="form-check pt-1"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($c->is_active) title="Active"></div>
                        <button class="btn btn-sm btn-outline-primary">Save</button>
                    </form>
                @endforeach
                <form method="POST" class="d-flex gap-2 mt-3" action="{{ route('company.service.categories.store', ['company' => $company->slug]) }}">
                    @csrf
                    <input name="name" class="form-control form-control-sm" placeholder="New category" required maxlength="120">
                    <button class="btn btn-sm btn-primary">Add</button>
                </form>
            </div></div>
    </div>
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm"><div class="card-header bg-transparent fw-semibold">Statuses <span class="text-muted small fw-normal">(order · closes job · active)</span></div>
            <div class="card-body">
                @foreach ($statuses as $s)
                    <form method="POST" class="d-flex gap-2 mb-2 align-items-center" action="{{ route('company.service.statuses.update', ['company' => $company->slug, 'status' => $s->id]) }}">
                        @csrf @method('PUT')
                        <input type="number" name="sort_order" value="{{ $s->sort_order }}" class="form-control form-control-sm" style="width:70px" min="0" max="999">
                        <input name="name" value="{{ $s->name }}" class="form-control form-control-sm" required maxlength="120">
                        <div class="form-check"><input type="checkbox" class="form-check-input" name="is_closed" value="1" @checked($s->is_closed) title="Closes the job"></div>
                        <div class="form-check"><input type="checkbox" class="form-check-input" name="is_active" value="1" @checked($s->is_active) title="Active"></div>
                        <button class="btn btn-sm btn-outline-primary">Save</button>
                    </form>
                @endforeach
                <form method="POST" class="d-flex gap-2 mt-3 align-items-center" action="{{ route('company.service.statuses.store', ['company' => $company->slug]) }}">
                    @csrf
                    <input type="number" name="sort_order" class="form-control form-control-sm" style="width:70px" placeholder="#" min="0" max="999">
                    <input name="name" class="form-control form-control-sm" placeholder="New status" required maxlength="120">
                    <div class="form-check"><input type="checkbox" class="form-check-input" name="is_closed" value="1" title="Closes the job"></div>
                    <button class="btn btn-sm btn-primary">Add</button>
                </form>
            </div></div>
    </div>
</div>
@endsection
