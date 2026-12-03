@extends('layouts.app')

@section('title', 'Company Settings')

@section('content')
@php
    $suggestedTerms = [
        'terms' => \App\Support\DefaultTerms::invoice((string) $company->name, $company->type),
        'receipt' => \App\Support\DefaultTerms::receipt((string) $company->name, $company->type),
    ];
@endphp
<div class="mb-4">
    <h1 class="h4 mb-1">Company Settings</h1>
    <p class="text-muted small mb-0">{{ $company->name }} — payment rules, contact details and receipt letterhead.</p>
</div>

<form method="POST" enctype="multipart/form-data" action="{{ route('company.settings.update', ['company' => $company->slug]) }}">
    @csrf
    @method('PUT')

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-3">Company details</h2>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label">Name</label>
                    <input type="text" class="form-control" value="{{ $company->name }}" disabled>
                    <div class="form-text">Contact a super admin to change the name, slug, or type.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Slug</label>
                    <input type="text" class="form-control" value="{{ $company->slug }}" disabled>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Type</label>
                    <input type="text" class="form-control" value="{{ $company->type ? ucfirst(str_replace('_', ' ', $company->type)) : '—' }}" disabled>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="companyPhone" class="form-label">Phone</label>
                    <input type="text" class="form-control @error('phone') is-invalid @enderror"
                        id="companyPhone" name="phone" value="{{ old('phone', $company->phone) }}">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label for="companyEmail" class="form-label">Email</label>
                    <input type="email" class="form-control @error('email') is-invalid @enderror"
                        id="companyEmail" name="email" value="{{ old('email', $company->email) }}">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label for="companyAddress" class="form-label">Address</label>
                    <input type="text" class="form-control @error('address') is-invalid @enderror"
                        id="companyAddress" name="address" value="{{ old('address', $company->address) }}">
                    @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1">Payment rules</h2>
            <p class="text-muted small mb-3">Controls what staff can do when logging a payment against an order.</p>

            {{-- Hidden fallback before each checkbox — a checkbox
                 sends nothing at all when unchecked, so without this
                 the field would be missing entirely rather than
                 false, and 'required' validation would fail. --}}
            <div class="form-check form-switch mb-3">
                <input type="hidden" name="require_full_payment" value="0">
                <input type="checkbox" class="form-check-input" role="switch" id="requireFullPayment"
                    name="require_full_payment" value="1"
                    @checked(old('require_full_payment', $settings->require_full_payment))>
                <label class="form-check-label" for="requireFullPayment">Require full payment</label>
                <div class="form-text">Orders must be paid in full in one payment — partial payments are refused regardless of the setting below.</div>
            </div>

            <div class="form-check form-switch mb-3">
                <input type="hidden" name="allow_partial_payments" value="0">
                <input type="checkbox" class="form-check-input" role="switch" id="allowPartialPayments"
                    name="allow_partial_payments" value="1"
                    @checked(old('allow_partial_payments', $settings->allow_partial_payments))>
                <label class="form-check-label" for="allowPartialPayments">Allow partial payments</label>
                <div class="form-text">Staff can log a payment smaller than the order total, leaving the balance for later.</div>
            </div>

            <div class="mb-1" style="max-width: 260px;">
                <label for="minimumPartialPercent" class="form-label">Minimum partial payment</label>
                <div class="input-group">
                    <input type="number" min="1" max="100" class="form-control @error('minimum_partial_percent') is-invalid @enderror"
                        id="minimumPartialPercent" name="minimum_partial_percent"
                        value="{{ old('minimum_partial_percent', $settings->minimum_partial_percent) }}">
                    <span class="input-group-text">% of order total</span>
                    @error('minimum_partial_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-text">Leave blank to allow any partial amount, however small.</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6 mb-1">Receipt letterhead</h2>
            <p class="text-muted small mb-3">
                Printed on every receipt for {{ $company->name }}. Upload the banner artwork from your letterhead
                (PNG or JPG, up to 2 MB). With a header image, the plain-text company name and address are left off the receipt.
            </p>

            <div class="row g-4 mb-3">
                @foreach (['header' => 'Header banner', 'footer' => 'Footer banner'] as $slot => $label)
                @php
                    $path = $company->{"receipt_{$slot}_path"};
                @endphp
                <div class="col-lg-6">
                    <label for="receipt_{{ $slot }}" class="form-label">{{ $label }}</label>
                    @if ($path)
                        <div class="border rounded p-2 mb-2 bg-white">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($path) }}" alt="{{ $label }}" class="img-fluid">
                        </div>
                    @endif
                    <input type="file" accept="image/png,image/jpeg,image/webp"
                        class="form-control @error("receipt_{$slot}") is-invalid @enderror"
                        id="receipt_{{ $slot }}" name="receipt_{{ $slot }}">
                    @error("receipt_{$slot}")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if ($path)
                        <div class="form-check mt-2">
                            <input type="checkbox" class="form-check-input" id="remove_receipt_{{ $slot }}"
                                name="remove_receipt_{{ $slot }}" value="1">
                            <label class="form-check-label small" for="remove_receipt_{{ $slot }}">Remove current {{ strtolower($label) }}</label>
                        </div>
                    @endif
                </div>
                @endforeach
            </div>

            <div class="mb-1">
                <div class="d-flex justify-content-between align-items-center">
                    <label for="receiptNote" class="form-label mb-1">Receipt note <span class="text-muted fw-normal">(optional)</span></label>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="loadSuggestedReceipt">Load suggested wording</button>
                </div>
                <textarea class="form-control @error('receipt_note') is-invalid @enderror" id="receiptNote" name="receipt_note"
                    rows="2" maxlength="500" placeholder="e.g. Goods sold are not returnable. Thank you for your patronage.">{{ old('receipt_note', $company->receipt_note) }}</textarea>
                @error('receipt_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent fw-semibold">Invoices</div>
        <div class="card-body">
            <div class="mb-3">
                <label for="defaultDueDays" class="form-label">Default payment due (days after order)</label>
                <input type="number" min="1" max="365" class="form-control @error('default_due_days') is-invalid @enderror"
                    id="defaultDueDays" name="default_due_days" style="max-width: 160px;"
                    value="{{ old('default_due_days', $settings->default_due_days) }}">
                <div class="form-text">Used when an order is saved without a due date. Leave blank for no default.</div>
                @error('default_due_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="vatRate" class="form-label">Default VAT rate (%)</label>
                    <input type="number" min="0" max="100" step="0.01" class="form-control" id="vatRate" name="vat_rate"
                        value="{{ old('vat_rate', $settings->vat_rate ?? 7.5) }}">
                    <div class="form-text">Offered on new quotations. Each line can be marked not taxable (e.g. land and building sales).</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="discountLimit" class="form-label">Discount allowed without approval (%)</label>
                    <input type="number" min="0" max="100" step="0.01" class="form-control" id="discountLimit" name="discount_limit_percent"
                        value="{{ old('discount_limit_percent', $settings->discount_limit_percent ?? 0) }}">
                    <div class="form-text">0 = every discount needs management approval.</div>
                </div>
            </div>
            <div class="mb-0">
                <div class="d-flex justify-content-between align-items-center">
                    <label for="invoiceTerms" class="form-label mb-1">Terms and conditions</label>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="loadSuggestedTerms">Load suggested wording</button>
                </div>
                <textarea class="form-control @error('invoice_terms') is-invalid @enderror" id="invoiceTerms" name="invoice_terms"
                    rows="12" maxlength="5000" placeholder="Type or paste the wording here.">{{ old('invoice_terms', $company->invoice_terms) }}</textarea>
                @error('invoice_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Printed on quotations and invoices. Edit it freely, one clause per line. The suggested wording is general and should be reviewed by ACAS before it is relied on.</div>
                <script type="application/json" id="suggestedTermsData">@json($suggestedTerms)</script>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">Save settings</button>
</form>
@endsection

@push('scripts')
<script>
    $(function () {
        // suggested wording for terms and the receipt note; asks before replacing what is there
        var sug = {};
        try { sug = JSON.parse(document.getElementById('suggestedTermsData').textContent); } catch (e) {}
        function load(btn, field, text) {
            if (!text) return;
            var cur = $.trim($(field).val());
            if (cur && cur !== $.trim(text) && !window.confirm('Replace the wording now in this box with the suggested wording?')) return;
            $(field).val(text).trigger('input');
        }
        $('#loadSuggestedTerms').on('click', function () { load(this, '#invoiceTerms', sug.terms); });
        $('#loadSuggestedReceipt').on('click', function () { load(this, '#receiptNote', sug.receipt); });

        // Partial-payment controls don't matter once full payment is
        // required — grey them out rather than leaving a confusing,
        // contradictory-looking combination on screen.
        function syncPartialControls() {
            var fullRequired = $('#requireFullPayment').is(':checked');
            $('#allowPartialPayments').prop('disabled', fullRequired);
            $('#minimumPartialPercent').prop('disabled', fullRequired);
        }

        $('#requireFullPayment').on('change', syncPartialControls);
        syncPartialControls();
    });
</script>
@endpush
