@extends('layouts.app')

@section('title', 'Reminders')

@section('content')
@php
    $phone = function ($raw) {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if ($d === '') { return ''; }
        if (str_starts_with($d, '0')) { $d = '234' . substr($d, 1); }
        return $d;
    };
    $tabs = ['payments' => ['Late payments', $payments->where('state', 'late')->count()], 'soon' => ['Due soon', $payments->where('state', 'soon')->count()], 'follow' => ['Follow-ups', $followUps->count()]];
    if ($contracts->count()) { $tabs['contracts'] = ['Contracts to bill', $contracts->count()]; }
    if ($vehicles->count()) { $tabs['vehicles'] = ['Vehicle dates', $vehicles->count()]; }
    if ($jobs->count()) { $tabs['jobs'] = ['Late jobs', $jobs->count()]; }
    $late = $payments->where('state', 'late'); $soon = $payments->where('state', 'soon');
@endphp
<div class="mb-4">
    <h1 class="h4 mb-1">Reminders</h1>
    <p class="text-muted small mb-0">What needs chasing today. Use the call, WhatsApp or email buttons, then log what you did and the date the customer promised to pay.</p>
</div>

@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<ul class="nav nav-pills mb-3 flex-wrap gap-1" role="tablist">
    @foreach ($tabs as $k => [$label, $count])
        <li class="nav-item"><button class="nav-link {{ $loop->first ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#tab-{{ $k }}" type="button">{{ $label }} <span class="badge text-bg-{{ $count ? 'danger' : 'secondary' }}">{{ $count }}</span></button></li>
    @endforeach
</ul>

<div class="tab-content">
@foreach (['payments' => $late, 'soon' => $soon] as $key => $set)
    <div class="tab-pane fade {{ $key === 'payments' ? 'show active' : '' }}" id="tab-{{ $key === 'payments' ? 'payments' : 'soon' }}">
        <div class="card border-0 shadow-sm"><div class="card-body p-0">
        @forelse ($set as $r)
            @php
                $o = $r['order']; $c = $o->contact;
                $msg = "Dear " . ($c->name ?? 'customer') . ", this is a reminder from {$company->name} that invoice {$o->order_number} has an outstanding balance of ₦" . number_format($r['balance'], 2)
                     . ($o->due_date ? ($r['state'] === 'late' ? ", which was due on " : ", which is due on ") . $o->due_date->format('d M Y') : '')
                     . ". Kindly arrange payment or let us know when to expect it. Thank you.";
                $ph = $phone($c->phone ?? '');
                $rid = 'rm' . $loop->index . $key;
            @endphp
            <div class="border-bottom p-3">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold">{{ $c->name ?? '—' }} <span class="text-muted fw-normal small">· {{ $o->order_number }}</span></div>
                        <div class="small {{ $r['state'] === 'late' ? 'text-danger' : 'text-muted' }}">
                            {{ formatNaira($r['balance'], 2) }} outstanding @if ($r['state'] === 'late') · {{ $r['days_late'] }} day(s) late @elseif ($o->due_date) · due {{ $o->due_date->format('d M') }}@endif
                        </div>
                        @if ($r['last'])<div class="small text-muted">Last reminder {{ $r['last']->created_at->diffForHumans() }} ({{ $channels[$r['last']->channel] ?? $r['last']->channel }})@if ($r['last']->promised_date) · promised {{ $r['last']->promised_date->format('d M') }}@if ($r['last']->promised_date->lt(today())) <span class="text-danger">(missed)</span>@endif @endif</div>@endif
                    </div>
                    <div class="d-flex gap-1 align-items-start flex-wrap">
                        @if ($ph)<a class="btn btn-sm btn-outline-secondary" href="tel:+{{ $ph }}">Call</a>
                        <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="https://wa.me/{{ $ph }}?text={{ rawurlencode($msg) }}">WhatsApp</a>@endif
                        @if ($c->email ?? false)<a class="btn btn-sm btn-outline-primary" href="mailto:{{ $c->email }}?subject={{ rawurlencode('Payment reminder ' . $o->order_number) }}&body={{ rawurlencode($msg) }}">Email</a>@endif
                        <button class="btn btn-sm btn-outline-dark" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $rid }}">Log</button>
                    </div>
                </div>
                <div class="collapse mt-2" id="{{ $rid }}">
                    <form method="POST" action="{{ route('company.reminders.log', ['company' => $company->slug, 'order' => $o->id]) }}" class="row g-2">@csrf
                        <div class="col-md-2"><select name="channel" class="form-select form-select-sm">@foreach ($channels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div class="col-md-6"><input name="message" class="form-control form-control-sm" placeholder="What was said" value=""></div>
                        <div class="col-md-2"><input type="date" name="promised_date" min="{{ now()->toDateString() }}" class="form-control form-control-sm" title="Date the customer promised to pay"></div>
                        <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Save</button></div>
                    </form>
                    <div class="small text-muted mt-1">Message to copy: {{ $msg }}</div>
                </div>
            </div>
        @empty
            <div class="p-4 text-muted text-center">Nothing here. 🎉</div>
        @endforelse
        </div></div>
    </div>
@endforeach

    <div class="tab-pane fade" id="tab-follow">
        <div class="card border-0 shadow-sm"><div class="card-body p-0">
        @forelse ($followUps as $d)
            <div class="d-flex justify-content-between border-bottom p-3 flex-wrap gap-2">
                <div><div class="fw-semibold">{{ $d->title }} <span class="text-muted fw-normal small">· {{ $d->contact->name ?? '' }}</span></div>
                    <div class="small {{ $d->follow_up_date->lt(today()) ? 'text-danger' : '' }}">{{ $d->follow_up_date->lt(today()) ? 'Overdue since ' : 'Today · ' }}{{ $d->follow_up_date->format('d M Y') }}@if ($d->next_action) · {{ $d->next_action }}@endif</div></div>
                <div><a class="btn btn-sm btn-outline-secondary" href="{{ route('company.leads.index', ['company' => $company->slug, 'view' => 'overdue']) }}">Open leads</a></div>
            </div>
        @empty
            <div class="p-4 text-muted text-center">No follow-ups due.</div>
        @endforelse
        </div></div>
    </div>

    @if ($contracts->count())
    <div class="tab-pane fade" id="tab-contracts"><div class="card border-0 shadow-sm"><div class="card-body p-0">
        @foreach ($contracts as $c)<div class="border-bottom p-3 small"><span class="fw-semibold">{{ $c->title }}</span> · next billing {{ \Illuminate\Support\Carbon::parse($c->next_billing_date)->format('d M Y') }} · {{ formatNaira($c->amount) }}</div>@endforeach
        <div class="p-3"><a class="btn btn-sm btn-primary" href="{{ route('company.pharma.contracts.index', ['company' => $company->slug]) }}">Open contracts</a></div>
    </div></div></div>
    @endif

    @if ($vehicles->count())
    <div class="tab-pane fade" id="tab-vehicles"><div class="card border-0 shadow-sm"><div class="card-body p-0">
        @foreach ($vehicles as $v)
            @php
                $due = [];
                foreach (['next_service_due' => 'Service', 'insurance_expiry' => 'Insurance', 'roadworthiness_expiry' => 'Roadworthiness'] as $f => $l) {
                    if ($v->{$f} && \Illuminate\Support\Carbon::parse($v->{$f})->lte(today()->addDays(30))) { $due[] = $l . ' ' . \Illuminate\Support\Carbon::parse($v->{$f})->format('d M Y'); }
                }
            @endphp
            <div class="border-bottom p-3 small"><a class="fw-semibold text-decoration-none" href="{{ route('company.fleet.vehicles.show', ['company' => $company->slug, 'vehicle' => $v->id]) }}">{{ $v->make }} {{ $v->model }} {{ $v->registration_number }}</a> · {{ implode(' · ', $due) }}</div>
        @endforeach
    </div></div></div>
    @endif

    @if ($jobs->count())
    <div class="tab-pane fade" id="tab-jobs"><div class="card border-0 shadow-sm"><div class="card-body p-0">
        @foreach ($jobs as $j)<div class="border-bottom p-3 small"><span class="fw-semibold">{{ $j->job_number }}</span> · {{ $j->title }} · target {{ \Illuminate\Support\Carbon::parse($j->target_date)->format('d M Y') }}</div>@endforeach
        <div class="p-3"><a class="btn btn-sm btn-outline-secondary" href="{{ route('company.service.index', ['company' => $company->slug, 'view' => 'overdue']) }}">Open service jobs</a></div>
    </div></div></div>
    @endif
</div>
@endsection
