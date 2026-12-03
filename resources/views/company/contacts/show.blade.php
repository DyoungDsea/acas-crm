@extends('layouts.app')

@section('title', $contact->name)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">{{ $contact->name }}
            @if ($contact->customer_type === 'corporate')<span class="badge text-bg-info-subtle text-info-emphasis">Corporate</span>@endif
        </h1>
        <p class="text-muted small mb-0">
            {{ $contact->phone ?: 'No phone' }} · {{ $contact->email ?: 'No email' }}
            @if ($contact->contact_person) · Contact: {{ $contact->contact_person }} @endif
            @if ($contact->location) · {{ $contact->location }} @endif
        </p>
    </div>
    <a href="{{ route('company.contacts.index', ['company' => $company->slug]) }}" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Contacts
    </a>
</div>


@if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
@if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

<div class="row g-3 mb-4">
    @foreach ([['Orders', $orders->where('status', '!=', 'void')->count()], ['Total billed', formatNaira($totalBilled, 2)], ['Paid', formatNaira($totalPaid, 2)], ['Outstanding', formatNaira($totalOutstanding, 2)]] as [$label, $value])
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-5 fw-semibold">{{ $value }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-transparent fw-semibold">Order history</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr><th>Order #</th><th>Date</th><th>Items</th><th>Total</th><th>Paid</th><th>Balance</th><th>Due</th><th>Status</th><th>Delivery</th></tr>
            </thead>
            <tbody>
                @forelse ($orders as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row->order_number }}</td>
                        <td>{{ $row->created_at->format('d M Y') }}</td>
                        <td>{{ $row->items->count() }}</td>
                        <td>{{ formatNaira($row->total_amount, 2) }}</td>
                        <td>{{ formatNaira($row->amountPaid(), 2) }}</td>
                        <td>{{ formatNaira($row->balanceDue(), 2) }}</td>
                        <td>{{ $row->due_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge text-bg-light border">{{ ucwords(str_replace('_', ' ', $row->status)) }}</span>
                            @if ($row->isOverdue())<span class="badge text-bg-danger">Overdue</span>@endif
                        </td>
                        <td>{{ $row->delivery ? $row->delivery->label() : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No orders for this customer yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Timeline</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#logModal">Log call / email / meeting</button>
            </div>
            <ul class="list-group list-group-flush">
                @forelse ($timeline as $t)
                    <li class="list-group-item d-flex gap-3">
                        <i class="bi {{ $t['icon'] }} text-muted fs-5"></i>
                        <div>
                            <div class="fw-semibold">{{ $t['title'] }}</div>
                            @if ($t['detail'])<div class="small">{{ $t['detail'] }}</div>@endif
                            <div class="text-muted small">{{ $t['at']->format('d M Y, H:i') }}@if ($t['by']) · {{ $t['by'] }}@endif</div>
                        </div>
                    </li>
                @empty
                    <li class="list-group-item text-muted">Nothing recorded yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Documents</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#docModal">Upload</button>
            </div>
            <ul class="list-group list-group-flush">
                @forelse ($documents as $d)
                    <li class="list-group-item">
                        <a href="{{ route('company.documents.download', ['company' => $company->slug, 'document' => $d->id]) }}">{{ $d->original_name }}</a>
                        <div class="text-muted small">{{ $d->categoryLabel() }} · {{ $d->humanSize() }} · {{ $d->created_at->format('d M Y') }}@if ($d->uploader) · {{ $d->uploader->name }}@endif</div>
                        @if ($d->note)<div class="small">{{ $d->note }}</div>@endif
                    </li>
                @empty
                    <li class="list-group-item text-muted">No documents yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

<div class="modal fade" id="logModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content"
    action="{{ route('company.contacts.timeline.store', ['company' => $company->slug, 'contact' => $contact->id]) }}">
    @csrf
    <div class="modal-header"><h5 class="modal-title">Log activity</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-6"><label class="form-label">Type</label>
            <select name="type" class="form-select">@foreach ($activityTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label">When</label><input type="datetime-local" name="occurred_at" class="form-control" max="{{ now()->format('Y-m-d\TH:i') }}"></div>
        <div class="col-12"><label class="form-label">What happened *</label><textarea name="description" rows="3" class="form-control" required maxlength="2000"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>

<div class="modal fade" id="docModal" tabindex="-1"><div class="modal-dialog"><form method="POST" class="modal-content" enctype="multipart/form-data"
    action="{{ route('company.documents.store', ['company' => $company->slug]) }}">
    @csrf
    <input type="hidden" name="attach_to" value="contact"><input type="hidden" name="attach_id" value="{{ $contact->id }}">
    <div class="modal-header"><h5 class="modal-title">Upload document</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label">File * (PDF, image, Word, Excel; max 10 MB)</label><input type="file" name="file" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Category</label>
            <select name="category" class="form-select">@foreach ($docCategories as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="255"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Upload</button></div>
</form></div></div>
@endsection
