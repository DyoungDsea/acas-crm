@extends('layouts.app')

@section('title', 'Quotations')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Quotations</h1>
        <p class="text-muted small mb-0">Quotations for {{ $company->name }}. Discounts need management approval.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addQuotationBtn"><i class="bi bi-plus-lg me-1"></i> New quotation</button>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <table class="table table-hover align-middle w-100" id="quotationsTable">
            <thead>
                <tr>
                    <th>S/N</th><th>Number</th><th>Customer</th><th>Total</th><th>Valid until</th>
                    <th>Status</th><th>Prepared by</th><th class="text-end no-export">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quotations as $row)
                @php
                    $label = $row->statusLabel();
                    $badge = match (true) {
                        $label === 'Expired', $row->status === 'rejected', $row->status === 'declined' => 'text-bg-danger',
                        in_array($row->status, ['approved', 'accepted', 'converted']) => 'text-bg-success',
                        $row->status === 'pending_approval' => 'text-bg-warning',
                        default => 'text-bg-secondary',
                    };
                    $base = ['company' => $company->slug, 'quotation' => $row->id];
                    $payload = [
                        'id' => $row->id,
                        'contact_id' => $row->contact_id,
                        'title' => $row->title,
                        'valid_until' => $row->valid_until?->toDateString(),
                        'assigned_to' => $row->assigned_to,
                        'discount_amount' => (float) $row->discount_amount,
                        'tax_rate' => (float) $row->tax_rate,
                        'notes' => $row->notes,
                        'items' => $row->items->map(fn ($i) => [
                            'product_id' => $i->product_id, 'description' => $i->description,
                            'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price, 'taxable' => $i->taxable,
                        ])->values(),
                    ];
                    $print = [
                        'number' => $row->quotation_number,
                        'title' => $row->title,
                        'date' => $row->created_at->format('d M Y'),
                        'valid_until' => $row->valid_until?->format('d M Y'),
                        'status' => $label,
                        'customer' => $row->contact?->name,
                        'prepared_by' => $row->creator?->name,
                        'items' => $row->items->map(fn ($i) => [
                            'description' => $i->description, 'quantity' => (float) $i->quantity, 'unit' => $i->product?->unit,
                            'unit_price' => (float) $i->unit_price, 'subtotal' => (float) $i->subtotal, 'taxable' => $i->taxable,
                        ])->values(),
                        'subtotal' => (float) $row->subtotal, 'discount' => (float) $row->discount_amount,
                        'tax_rate' => (float) $row->tax_rate, 'tax' => (float) $row->tax_amount, 'total' => (float) $row->total_amount,
                        'notes' => $row->notes,
                    ];
                @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="fw-semibold">{{ $row->quotation_number }}</td>
                    <td>{{ $row->contact->name ?? '—' }}</td>
                    <td>{{ formatNaira($row->total_amount, 2) }}</td>
                    <td>{{ $row->valid_until?->format('d M Y') ?? '—' }}</td>
                    <td>
                        <span class="badge {{ $badge }}">{{ $label }}</span>
                        @if ($row->status === 'rejected' && $row->approval_note)
                            <div class="small text-muted">{{ $row->approval_note }}</div>
                        @endif
                    </td>
                    <td>{{ $row->creator->name ?? '—' }}</td>
                    <td class="text-end no-export text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary btn-print-quote" data-quote='{{ json_encode($print) }}'><i class="bi bi-printer"></i></button>

                        @if ($row->isEditable())
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-edit-quote" data-quote='{{ json_encode($payload) }}'>Edit</button>
                            @if ($row->status === 'draft')
                                <form method="POST" class="d-inline" action="{{ route('company.quotations.submit', $base) }}">@csrf
                                    <button class="btn btn-sm btn-primary">Submit</button></form>
                            @endif
                        @endif

                        @if ($row->status === 'pending_approval' && $canApprove)
                            <form method="POST" class="d-inline" action="{{ route('company.quotations.approve', $base) }}">@csrf
                                <button class="btn btn-sm btn-success">Approve</button></form>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-reject-quote"
                                data-url="{{ route('company.quotations.reject', $base) }}" data-number="{{ $row->quotation_number }}">Reject</button>
                        @endif

                        @if ($row->status === 'approved')
                            <form method="POST" class="d-inline" action="{{ route('company.quotations.send', $base) }}">@csrf
                                <button class="btn btn-sm btn-outline-primary">Mark sent</button></form>
                        @endif
                        @if (in_array($row->status, ['approved', 'sent']))
                            <form method="POST" class="d-inline" action="{{ route('company.quotations.accept', $base) }}">@csrf
                                <button class="btn btn-sm btn-outline-success">Accepted</button></form>
                        @endif
                        @if (in_array($row->status, ['approved', 'sent', 'accepted']))
                            <form method="POST" class="d-inline" action="{{ route('company.quotations.decline', $base) }}">@csrf
                                <button class="btn btn-sm btn-outline-danger">Declined</button></form>
                        @endif
                        @if ($row->status === 'accepted' && ! $row->isExpired())
                            <button type="button" class="btn btn-sm btn-success btn-convert-quote"
                                data-url="{{ route('company.quotations.convert', $base) }}" data-number="{{ $row->quotation_number }}">Convert to order</button>
                        @endif
                        @if ($row->status === 'converted' && $row->order)
                            <span class="small text-muted">Order {{ $row->order->order_number }}</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Create / edit --}}
<div class="modal fade" id="quotationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form id="quotationForm" method="POST" action="{{ route('company.quotations.store', ['company' => $company->slug]) }}">
                @csrf
                <input type="hidden" name="_method" id="quotationMethod" value="POST" disabled>
                <div class="modal-header">
                    <h5 class="modal-title" id="quotationModalTitle">New quotation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if ($errors->any())
                        <div class="alert alert-danger small"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                    @endif
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Customer / lead</label>
                            <select class="form-select" name="contact_id" id="qContact" required>
                                <option value="">&mdash; Select &mdash;</option>
                                @foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}{{ $c->type === 'lead' ? ' (lead)' : '' }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label">Title (optional)</label><input type="text" class="form-control" name="title" id="qTitle" maxlength="255"></div>
                        <div class="col-md-2"><label class="form-label">Valid until</label><input type="date" class="form-control" name="valid_until" id="qValid"></div>
                        <div class="col-md-2">
                            <label class="form-label">Responsible staff</label>
                            <select class="form-select" name="assigned_to" id="qStaff">
                                <option value="">&mdash;</option>
                                @foreach ($staff as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </div>
                    </div>

                    <table class="table table-sm align-middle" id="qItems">
                        <thead><tr><th style="width:26%">Product</th><th>Description</th><th style="width:9%">Qty</th><th style="width:13%">Unit price</th><th style="width:7%">VAT?</th><th style="width:12%" class="text-end">Amount</th><th style="width:4%"></th></tr></thead>
                        <tbody></tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary mb-3" id="qAddLine"><i class="bi bi-plus-lg"></i> Add line</button>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Discount (₦)</label>
                            <input type="number" min="0" step="0.01" class="form-control" name="discount_amount" id="qDiscount" value="0">
                            <div class="form-text">{{ $discountLimit > 0 ? "Up to {$discountLimit}% needs no approval." : 'Any discount needs management approval.' }}</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">VAT rate (%)</label>
                            <input type="number" min="0" max="100" step="0.01" class="form-control" name="tax_rate" id="qRate" value="{{ $vatRate }}">
                            <div class="form-text">Applies to lines ticked VAT.</div>
                        </div>
                        <div class="col-md-5 text-end">
                            <div class="small text-muted">Subtotal <span id="qSub">₦0.00</span></div>
                            <div class="small text-muted">VAT <span id="qTax">₦0.00</span></div>
                            <div class="fs-5 fw-semibold">Total <span id="qTotal">₦0.00</span></div>
                        </div>
                        <div class="col-12"><label class="form-label">Notes / terms for this quotation</label><textarea class="form-control" rows="2" name="notes" id="qNotes"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save draft</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Reject --}}
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" id="rejectForm">@csrf
            <div class="modal-header"><h5 class="modal-title" id="rejectTitle">Reject quotation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><label class="form-label">Reason</label><textarea class="form-control" name="approval_note" rows="3" required maxlength="1000"></textarea></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Reject</button></div>
        </form>
    </div></div>
</div>

{{-- Convert --}}
<div class="modal fade" id="convertModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="POST" id="convertForm">@csrf
            <div class="modal-header"><h5 class="modal-title" id="convertTitle">Convert to order</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted">Creates an order with these lines. Stock is taken now if this company tracks stock.</p>
                <div class="mb-3"><label class="form-label">Fulfilment</label>
                    <select class="form-select" name="delivery_method">
                        <option value="delivery">Delivery</option><option value="collection">Customer collects</option><option value="none">No delivery record (service / property)</option>
                    </select></div>
                <div class="mb-0"><label class="form-label">Payment due date</label><input type="date" class="form-control" name="due_date"><div class="form-text">Blank uses the company's default due days.</div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Create order</button></div>
        </form>
    </div></div>
</div>

{{-- Print --}}
<div class="modal fade" id="printModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Quotation</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div id="printArea">
            @if ($company->receipt_header_path)
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->receipt_header_path) }}" alt="" style="width:100%;margin-bottom:12px;">
            @else
                <h4 class="mb-3">{{ $company->name }}</h4>
            @endif
            <div class="d-flex justify-content-between mb-3">
                <div><div class="fw-bold fs-5">QUOTATION <span id="pNumber"></span></div><div class="small" id="pTitle"></div>
                    <div class="small text-muted">Date: <span id="pDate"></span> · Valid until: <span id="pValid"></span></div></div>
                <div class="text-end"><div class="small text-muted">Prepared for</div><div class="fw-semibold" id="pCustomer"></div><div class="small text-muted">By <span id="pBy"></span></div></div>
            </div>
            <table class="table table-sm"><thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
                <tbody id="pItems"></tbody>
                <tfoot>
                    <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end" id="pSub"></td></tr>
                    <tr><td colspan="3" class="text-end">Discount</td><td class="text-end" id="pDisc"></td></tr>
                    <tr><td colspan="3" class="text-end">VAT (<span id="pRate"></span>%)</td><td class="text-end" id="pTax"></td></tr>
                    <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end" id="pTotal"></td></tr>
                </tfoot></table>
            <div class="small mb-2" id="pNotes" style="white-space:pre-line"></div>
            @if ($company->invoice_terms)
                <div class="small border-top pt-2 mt-3"><div class="fw-semibold">Terms and conditions</div><div style="white-space:pre-line">{{ $company->invoice_terms }}</div></div>
            @endif
            @if ($company->receipt_footer_path)
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->receipt_footer_path) }}" alt="" style="width:100%;margin-top:12px;">
            @endif
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="printBtn"><i class="bi bi-printer me-1"></i> Print</button></div>
    </div></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
$(function() {
    var products = @json($products);
    var vatDefault = @json($vatRate);
    var storeUrl = "{{ route('company.quotations.store', ['company' => $company->slug]) }}";
    var updateUrl = "{{ route('company.quotations.update', ['company' => $company->slug, 'quotation' => '__ID__']) }}";
    function naira(n) { return '₦' + (parseFloat(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }

    $('#quotationsTable').DataTable({ ordering: false, pageLength: 25, language: { emptyTable: 'No quotations yet' } });
    var qModal = new bootstrap.Modal($('#quotationModal')[0]);

    var productOptions = '<option value="">Custom item</option>' + products.map(function(p) {
        return '<option value="' + p.id + '" data-price="' + p.unit_price + '" data-name="' + esc(p.name) + '" data-ins-mode="' + (p.installation_mode || 'none') + '" data-ins-price="' + (p.installation_price || 0) + '">' + esc(p.name) + (p.unit ? ' / ' + esc(p.unit) : '') + '</option>';
    }).join('');

    function addLine(l) {
        l = l || {};
        var tr = $('<tr>' +
            '<td><select class="form-select form-select-sm q-product">' + productOptions + '</select></td>' +
            '<td><input type="text" class="form-control form-control-sm q-desc" required maxlength="255"><div class="q-ins small mt-1"></div></td>' +
            '<td><input type="number" min="0.01" step="0.01" class="form-control form-control-sm q-qty" required></td>' +
            '<td><input type="number" min="0" step="0.01" class="form-control form-control-sm q-price" required></td>' +
            '<td class="text-center"><input type="checkbox" class="form-check-input q-tax" value="1"></td>' +
            '<td class="text-end q-line">₦0.00</td>' +
            '<td><button type="button" class="btn btn-sm btn-outline-danger q-del">&times;</button></td></tr>');
        tr.find('.q-product').val(l.product_id || '');
        tr.find('.q-desc').val(l.description || '');
        tr.find('.q-qty').val(l.quantity || 1);
        tr.find('.q-price').val(l.unit_price || '');
        tr.find('.q-tax').prop('checked', l.taxable === undefined ? true : !!l.taxable);
        $('#qItems tbody').append(tr);
        reindex(); recalc();
    }

    // Names are rewritten on every change so rows stay 0..n-1 after deletes.
    function reindex() {
        $('#qItems tbody tr').each(function(i) {
            $(this).find('.q-product').attr('name', 'items[' + i + '][product_id]');
            $(this).find('.q-desc').attr('name', 'items[' + i + '][description]');
            $(this).find('.q-qty').attr('name', 'items[' + i + '][quantity]');
            $(this).find('.q-price').attr('name', 'items[' + i + '][unit_price]');
            $(this).find('.q-tax').attr('name', 'items[' + i + '][taxable]');
        });
    }

    function recalc() {
        var sub = 0, taxable = 0;
        $('#qItems tbody tr').each(function() {
            var line = (parseFloat($(this).find('.q-qty').val()) || 0) * (parseFloat($(this).find('.q-price').val()) || 0);
            $(this).find('.q-line').text(naira(line));
            sub += line;
            if ($(this).find('.q-tax').is(':checked')) taxable += line;
        });
        var disc = Math.min(parseFloat($('#qDiscount').val()) || 0, sub);
        var factor = sub > 0 ? (sub - disc) / sub : 1;
        var tax = taxable * factor * (parseFloat($('#qRate').val()) || 0) / 100;
        $('#qSub').text(naira(sub)); $('#qTax').text(naira(tax)); $('#qTotal').text(naira(sub - disc + tax));
    }

    $('#qItems').on('change', '.q-product', function() {
        var opt = $(this).find(':selected'), tr = $(this).closest('tr');
        var $hint = tr.find('.q-ins').empty();
        if (opt.val()) {
            tr.find('.q-desc').val(opt.data('name')); tr.find('.q-price').val(opt.data('price'));
            // installation: included in the price, or offered as an extra line
            var mode = opt.data('ins-mode'), price = parseFloat(opt.data('ins-price')) || 0;
            if (mode === 'included') {
                $hint.append('<span class="text-success">Installation is included in this price.</span>');
            } else if ((mode === 'optional' || mode === 'separate') && price > 0) {
                $('<a href="#" class="q-add-ins">+ Add installation (' + naira(price) + ')</a>').data({ name: opt.data('name'), price: price }).appendTo($hint);
            } else if (mode === 'optional' || mode === 'separate') {
                $hint.append('<span class="text-muted">Installation is ' + mode + ' (no price set; add a custom line).</span>');
            }
        }
        recalc();
    });
    // one click adds an "Installation — <product>" line, same quantity as the product line
    $('#qItems').on('click', '.q-add-ins', function(e) {
        e.preventDefault();
        var tr = $(this).closest('tr'), d = $(this).data();
        addLine({ description: 'Installation — ' + d.name, quantity: tr.find('.q-qty').val() || 1, unit_price: d.price, taxable: true });
        $(this).replaceWith('<span class="text-success">Installation line added.</span>');
    });
    $('#qItems').on('input change', '.q-qty, .q-price, .q-tax', recalc);
    $('#qItems').on('click', '.q-del', function() { if ($('#qItems tbody tr').length > 1) { $(this).closest('tr').remove(); reindex(); recalc(); } });
    $('#qDiscount, #qRate').on('input', recalc);
    $('#qAddLine').on('click', function() { addLine(); });

    function openForm(q) {
        $('#quotationForm')[0].reset();
        $('#qItems tbody').empty();
        if (q) {
            $('#quotationForm').attr('action', updateUrl.replace('__ID__', q.id));
            $('#quotationMethod').val('PUT').prop('disabled', false);
            $('#quotationModalTitle').text('Edit quotation');
            $('#qContact').val(q.contact_id); $('#qTitle').val(q.title); $('#qValid').val(q.valid_until);
            $('#qStaff').val(q.assigned_to || ''); $('#qDiscount').val(q.discount_amount); $('#qRate').val(q.tax_rate); $('#qNotes').val(q.notes);
            q.items.forEach(addLine);
        } else {
            $('#quotationForm').attr('action', storeUrl);
            $('#quotationMethod').prop('disabled', true);
            $('#quotationModalTitle').text('New quotation');
            $('#qDiscount').val(0); $('#qRate').val(vatDefault);
            addLine();
        }
        recalc(); qModal.show();
    }
    $('#addQuotationBtn').on('click', function() { openForm(null); });
    $('#quotationsTable tbody').on('click', '.btn-edit-quote', function() { openForm($(this).data('quote')); });

    $('#quotationsTable tbody').on('click', '.btn-reject-quote', function() {
        $('#rejectForm').attr('action', $(this).data('url'));
        $('#rejectTitle').text('Reject ' + $(this).data('number'));
        new bootstrap.Modal($('#rejectModal')[0]).show();
    });
    $('#quotationsTable tbody').on('click', '.btn-convert-quote', function() {
        $('#convertForm').attr('action', $(this).data('url'));
        $('#convertTitle').text('Convert ' + $(this).data('number') + ' to an order');
        new bootstrap.Modal($('#convertModal')[0]).show();
    });

    $('#quotationsTable tbody').on('click', '.btn-print-quote', function() {
        var q = $(this).data('quote');
        $('#pNumber').text(q.number); $('#pTitle').text(q.title || ''); $('#pDate').text(q.date); $('#pValid').text(q.valid_until || '—');
        $('#pCustomer').text(q.customer || ''); $('#pBy').text(q.prepared_by || '');
        $('#pItems').html(q.items.map(function(i) {
            return '<tr><td>' + esc(i.description) + '</td><td class="text-end">' + i.quantity + (i.unit ? ' ' + esc(i.unit) : '') +
                '</td><td class="text-end">' + naira(i.unit_price) + '</td><td class="text-end">' + naira(i.subtotal) + '</td></tr>';
        }).join(''));
        $('#pSub').text(naira(q.subtotal)); $('#pDisc').text(q.discount ? '−' + naira(q.discount) : naira(0));
        $('#pRate').text(q.tax_rate); $('#pTax').text(naira(q.tax)); $('#pTotal').text(naira(q.total)); $('#pNotes').text(q.notes || '');
        new bootstrap.Modal($('#printModal')[0]).show();
    });
    $('#printBtn').on('click', function() {
        var w = window.open('', '_blank');
        w.document.write('<html><head><title>Quotation</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head><body class="p-4">' + $('#printArea').html() + '</body></html>');
        w.document.close(); w.onload = function() { w.focus(); w.print(); };
    });

    @if ($errors->any())
        addLine(); qModal.show();
    @endif
});
</script>
@endpush
