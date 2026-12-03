@extends('layouts.app')

@section('title', 'Orders')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
<link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">
@endpush

@php
$editingId = old('order_id');
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Orders</h1>
        <p class="text-muted small mb-0">Sales orders for {{ $company->name }}.</p>
    </div>
    <button type="button" class="btn btn-primary" id="addOrderBtn">
        <i class="bi bi-plus-lg me-1"></i> Add order
    </button>
</div>



<div class="card border-0 shadow-sm">
    <div class="card-body">
        {{-- No delete action on this table on purpose — an order is
             financial history, not a draft. Editing is only offered
             once payments exist can't be edited either (guarded
             server-side); the Edit button is simply hidden here.
             Loop variable is $row, not $company. --}}
        <table class="table table-hover align-middle w-100" id="ordersTable">
            <thead>
                <tr>
                    <th>S/N</th>
                    <th>Order #</th>
                    <th>Contact</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Paid</th>
                    <th>Balance</th>
                    <th>Due date</th>
                    <th>Status</th>
                    <th>Delivery</th>
                    <th class="text-end no-export">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="fw-semibold">{{ $row->order_number }}</td>
                    <td>{{ $row->contact->name ?? '—' }}</td>
                    <td>{{ $row->items->count() }}</td>
                    <td>{{ formatNaira($row->total_amount, 2) }}</td>
                    <td>{{ formatNaira($row->amountPaid(), 2) }}</td>
                    <td>{{ formatNaira($row->balanceDue(), 2) }}</td>
                    <td>{{ $row->due_date?->format('d M Y') ?? '—' }}</td>
                    <td>
                        @php
                            $statusClass = match ($row->status) {
                                'paid' => 'text-bg-success-subtle text-success-emphasis',
                                'partially_paid' => 'text-bg-warning-subtle text-warning-emphasis',
                                'void' => 'text-bg-danger-subtle text-danger-emphasis',
                                default => 'text-bg-light border',
                            };
                        @endphp
                        <span class="badge {{ $statusClass }}">{{ ucwords(str_replace('_', ' ', $row->status)) }}</span>
                        @if ($row->isOverdue())
                            <span class="badge text-bg-danger">Overdue</span>
                        @endif
                    </td>
                    <td>
                        @if ($row->delivery)
                            <span class="badge text-bg-light border">{{ ucfirst($row->delivery->method) }}: {{ $row->delivery->label() }}</span>
                        @else — @endif
                    </td>
                    <td class="text-end no-export text-nowrap">
                        @php
                            $invoicePayload = [
                                'number' => $row->order_number,
                                'date' => $row->created_at->format('d M Y'),
                                'due_date' => $row->due_date?->format('d M Y'),
                                'status' => ucwords(str_replace('_', ' ', $row->status)),
                                'customer' => $row->contact?->name,
                                'customer_address' => $row->delivery?->address ?: $row->contact?->address,
                                'customer_phone' => $row->contact?->phone,
                                'delivery' => $row->delivery ? ucfirst($row->delivery->method) : null,
                                'items' => $row->items->map(fn ($i) => [
                                    'description' => $i->description,
                                    'quantity' => (float) $i->quantity,
                                    'unit' => $i->product?->unit,
                                    'unit_price' => (float) $i->unit_price,
                                    'subtotal' => (float) $i->subtotal,
                                ])->values(),
                                'subtotal' => $row->subtotal(),
                                'discount' => (float) $row->discount_amount,
                                'total' => (float) $row->total_amount,
                                'paid' => $row->amountPaid(),
                                'balance' => $row->balanceDue(),
                                'notes' => $row->notes,
                                'tax' => (float) $row->tax_amount,
                                'schedule' => $row->instalments->isEmpty() ? [] : $row->instalmentRows()->map(fn ($r) => [
                                    'label' => $r->instalment->label,
                                    'due' => $r->instalment->due_date->format('d M Y'),
                                    'amount' => (float) $r->instalment->amount,
                                    'paid' => $r->paid,
                                    'status' => $r->state === 'paid' ? 'Paid' : ($r->late ? 'Late' : ($r->state === 'part' ? 'Part paid' : 'Not yet due')),
                                ])->values(),
                            ];
                        @endphp
                        <button type="button" class="btn btn-sm btn-outline-primary btn-invoice"
                            data-invoice='{{ json_encode($invoicePayload) }}'>
                            <i class="bi bi-printer"></i> Invoice
                        </button>
                        @if ($row->status !== 'void' && $row->payments->isEmpty())
                            @php
                                $orderPayload = [
                                    'id' => $row->id,
                                    'order_number' => $row->order_number,
                                    'contact_id' => $row->contact_id,
                                    'discount_amount' => (float) $row->discount_amount,
                                    'due_date' => $row->due_date?->toDateString(),
                                    'notes' => $row->notes,
                                    'delivery_method' => $row->delivery?->method ?? 'delivery',
                                    'delivery_address' => $row->delivery?->address,
                                    'delivery_location' => $row->delivery?->location,
                                    'delivery_date' => $row->delivery?->delivery_date?->toDateString(),
                                    'items' => $row->items->map(fn ($item) => [
                                        'product_id' => $item->product_id,
                                        'description' => $item->description,
                                        'quantity' => $item->quantity,
                                        'unit_price' => $item->unit_price,
                                    ])->values(),
                                ];
                            @endphp
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-edit-order"
                                data-order='{{ json_encode($orderPayload) }}'>
                                <i class="bi bi-pencil"></i> Edit
                            </button>
                        @endif
                        @if ($row->status !== 'void' && ! $row->activePayments()->exists())
                            <form method="POST" class="d-inline cancel-order-form"
                                action="{{ route('company.orders.cancel', ['company' => $company->slug, 'order' => $row->id]) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-number="{{ $row->order_number }}">Cancel</button>
                            </form>
                        @elseif ($row->status !== 'void')
                            <span class="text-muted small">Has payments</span>
                        @endif
                        @if ($row->status !== 'void')
                            @can('returns.manage')
                                <a href="{{ route('company.returns.create', ['company' => $company->slug, 'order' => $row->id]) }}" class="btn btn-sm btn-outline-warning">Return</a>
                            @endcan
                        @endif
                    </td>
                </tr>
                @empty
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="orderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="orderForm" method="POST"
                action="{{ $editingId ? route('company.orders.update', ['company' => $company->slug, 'order' => $editingId]) : route('company.orders.store', ['company' => $company->slug]) }}">
                @csrf
                <input type="hidden" name="_method" id="orderMethod" value="{{ $editingId ? 'PUT' : '' }}">
                <input type="hidden" name="order_id" id="orderIdField" value="{{ $editingId }}">

                <div class="modal-header">
                    <h5 class="modal-title" id="orderModalTitle">{{ $editingId ? 'Edit order' : 'Add order' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <label for="orderContact" class="form-label mb-1">Customer</label>
                            <a href="#" id="toggleNewCustomer" class="small">+ Add new customer</a>
                        </div>
                        <select class="form-select @error('contact_id') is-invalid @enderror" id="orderContact" name="contact_id">
                            <option value="">&mdash; Select &mdash;</option>
                            @foreach ($contacts as $contactOption)
                                <option value="{{ $contactOption->id }}" @selected(old('contact_id') === $contactOption->id)>
                                    {{ $contactOption->name }}{{ $contactOption->location ? ' — '.$contactOption->location : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('contact_id')<div class="invalid-feedback">{{ $message }}</div>@enderror

                        <div id="newCustomerBox" class="border rounded p-3 mt-2 d-none">
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label small mb-1">Type</label>
                                    <select class="form-select form-select-sm" name="new_contact_type" id="newContactType">
                                        <option value="individual" @selected(old('new_contact_type') !== 'corporate')>Individual</option>
                                        <option value="corporate" @selected(old('new_contact_type') === 'corporate')>Corporate</option>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small mb-1">Name</label>
                                    <input type="text" class="form-control form-control-sm @error('new_contact_name') is-invalid @enderror" name="new_contact_name" value="{{ old('new_contact_name') }}">
                                    @error('new_contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6 corporate-only d-none">
                                    <label class="form-label small mb-1">Contact person</label>
                                    <input type="text" class="form-control form-control-sm" name="new_contact_person" value="{{ old('new_contact_person') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-1">Phone</label>
                                    <input type="text" class="form-control form-control-sm" name="new_contact_phone" value="{{ old('new_contact_phone') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-1">Email</label>
                                    <input type="email" class="form-control form-control-sm" name="new_contact_email" value="{{ old('new_contact_email') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-1">Location</label>
                                    <input type="text" class="form-control form-control-sm" name="new_contact_location" value="{{ old('new_contact_location') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <label class="form-label">Line items</label>
                    <table class="table table-sm align-middle" id="orderItemsTable">
                        <thead>
                            <tr>
                                <th style="min-width: 180px;">Product</th>
                                <th>Description</th>
                                <th style="width: 90px;">Qty</th>
                                <th style="width: 130px;">Unit price</th>
                                <th style="width: 130px;">Subtotal</th>
                                <th style="width: 40px;"></th>
                            </tr>
                        </thead>
                        <tbody id="orderItemsBody"></tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="text-end fw-semibold">Subtotal</td>
                                <td class="fw-semibold" id="orderItemsGrandTotal">0.00</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                    @error('items')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

                    <button type="button" class="btn btn-sm btn-outline-primary" id="addOrderItemBtn">
                        <i class="bi bi-plus-lg me-1"></i> Add line
                    </button>

                    <div class="row g-3 mt-2">
                        <div class="col-md-4">
                            <label class="form-label">Discount (₦)</label>
                            <input type="number" min="0" step="0.01" class="form-control @error('discount_amount') is-invalid @enderror" name="discount_amount" id="orderDiscount" value="{{ old('discount_amount', 0) }}">
                            @error('discount_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Due date</label>
                            <input type="date" class="form-control" name="due_date" id="orderDueDate" value="{{ old('due_date') }}">
                            <div class="form-text">{{ $defaultDueDays ? "Blank = today + {$defaultDueDays} days." : 'Blank = no due date.' }}</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Net total</label>
                            <div class="form-control-plaintext fw-semibold" id="orderNetTotal">₦0.00</div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Fulfilment</label>
                            <select class="form-select" name="delivery_method" id="deliveryMethod" required>
                                <option value="delivery" @selected(old('delivery_method', 'delivery') === 'delivery')>Delivery</option>
                                <option value="collection" @selected(old('delivery_method') === 'collection')>Customer collects</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Delivery / collection date</label>
                            <input type="date" class="form-control" name="delivery_date" id="deliveryDate" value="{{ old('delivery_date') }}">
                        </div>
                        <div class="col-md-4 delivery-only">
                            <label class="form-label">Delivery location</label>
                            <input type="text" class="form-control" name="delivery_location" id="deliveryLocation" value="{{ old('delivery_location') }}">
                        </div>
                        <div class="col-12 delivery-only">
                            <label class="form-label">Delivery address</label>
                            <input type="text" class="form-control" name="delivery_address" id="deliveryAddress" value="{{ old('delivery_address') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" rows="2" name="notes" id="orderNotes">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save order</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Invoice</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="invoicePrintArea">
                    @if ($company->receipt_header_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->receipt_header_path) }}" alt="" style="width:100%;margin-bottom:12px;">
                    @else
                        <h4 class="mb-3">{{ $company->name }}</h4>
                    @endif
                    <div class="d-flex justify-content-between mb-3">
                        <div>
                            <div class="fw-bold fs-5">INVOICE <span id="invNumber"></span></div>
                            <div class="small text-muted">Date: <span id="invDate"></span></div>
                            <div class="small text-muted">Due: <span id="invDue"></span></div>
                            <div class="small text-muted">Status: <span id="invStatus"></span></div>
                        </div>
                        <div class="text-end">
                            <div class="small text-muted">Bill to</div>
                            <div class="fw-semibold" id="invCustomer"></div>
                            <div class="small" id="invAddress"></div>
                            <div class="small" id="invPhone"></div>
                        </div>
                    </div>
                    <table class="table table-sm">
                        <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
                        <tbody id="invItems"></tbody>
                        <tfoot>
                            <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end" id="invSubtotal"></td></tr>
                            <tr><td colspan="3" class="text-end">Discount</td><td class="text-end" id="invDiscount"></td></tr>
                            <tr id="invTaxRow" class="d-none"><td colspan="3" class="text-end">VAT</td><td class="text-end" id="invTax"></td></tr>
                            <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end" id="invTotal"></td></tr>
                            <tr><td colspan="3" class="text-end">Paid</td><td class="text-end" id="invPaid"></td></tr>
                            <tr class="fw-bold"><td colspan="3" class="text-end">Balance due</td><td class="text-end" id="invBalance"></td></tr>
                        </tfoot>
                    </table>
                    <div id="invSchedule" class="mb-2"></div>
                    <div class="small mb-2" id="invNotes"></div>
                    @if ($company->invoice_terms)
                        <div class="small border-top pt-2 mt-3">
                            <div class="fw-semibold">Terms and conditions</div>
                            <div style="white-space: pre-line;">{{ $company->invoice_terms }}</div>
                        </div>
                    @endif
                    @if ($company->receipt_footer_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($company->receipt_footer_path) }}" alt="" style="width:100%;margin-top:12px;">
                    @endif
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="printInvoiceBtn"><i class="bi bi-printer me-1"></i> Print</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    // built here, not inside @json(...): Blade can't parse an arrow function with
    // brackets inside a directive and fails with "Unclosed '['"
    $productsData = $products->map(function ($p) use ($tracksStock) {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'unit_price' => $p->unit_price,
            'unit' => $p->unit,
            'available_qty' => $tracksStock ? $p->available_qty : null,
            'is_service' => (bool) $p->is_service,
        ];
    })->values();
@endphp

<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

<script>
    $(function() {
        var columnPrint = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9];
        var printTitle = 'Orders - {{ $company->name }} - {{ date("d M, Y") }}';
        $('#ordersTable').DataTable({
            ordering: false,
            paging: false,
            info: false,
            responsive: true,
            columnDefs: [{ targets: [0], orderable: false }],
            language: { emptyTable: "No orders yet" },
            dom: "<'row mb-3'" +
                "<'col-lg-8 col-md-12 d-flex align-items-center gap-2 text-lg-start text-center mb-2 mb-lg-0'l f>" +
                "<'col-lg-4 col-md-12 text-lg-end text-center mb-2 mb-lg-0'B>" +
                ">" +
                "<'row'<'col-12'tr>>" +
                "<'row mt-3'" +
                "<'col-md-6 col-12 text-md-start text-center'i>" +
                "<'col-md-6 col-12 d-flex justify-content-md-end justify-content-center'p>" +
                ">",
            buttons: [
                { extend: 'print', className: 'btn-info', title: printTitle, exportOptions: { columns: columnPrint } },
                { extend: 'csv', className: 'btn-primary', title: printTitle, exportOptions: { columns: columnPrint } },
                { extend: 'excel', className: 'btn-success', title: printTitle, exportOptions: { columns: columnPrint } },
                { extend: 'pdf', className: 'btn-warning', title: printTitle, exportOptions: { columns: columnPrint } },
            ]
        });

        var products = @json($productsData);
        var isPharmacy = @json($company->type === 'pharmacy');
        var tracksStock = @json($tracksStock);
        var qtyStep = isPharmacy ? '1' : '0.01';
        var qtyMin = isPharmacy ? '1' : '0.01';
        function naira(n) { return '₦' + (parseFloat(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

        var $modalEl = $('#orderModal');
        var modal = new bootstrap.Modal($modalEl[0]);
        var $form = $('#orderForm');
        var storeUrl = "{{ route('company.orders.store', ['company' => $company->slug]) }}";
        var updateUrlTemplate = "{{ route('company.orders.update', ['company' => $company->slug, 'order' => '__ID__']) }}";
        var itemIndex = 0;

        function productOptions(selectedId) {
            var html = '<option value="">Custom / no product</option>';
            products.forEach(function(p) {
                var sel = (selectedId && String(selectedId) === String(p.id)) ? ' selected' : '';
                var unitLabel = p.unit ? ' / ' + p.unit : '';
                var stockLabel = p.is_service ? ' (service)' : tracksStock ? ' (stock: ' + p.available_qty + (p.unit ? ' ' + p.unit : '') + ')' : unitLabel;
                html += '<option value="' + p.id + '" data-price="' + p.unit_price + '" data-name="' + p.name.replace(/"/g, '&quot;') + '"' +
                    (tracksStock && !p.is_service ? ' data-stock="' + p.available_qty + '"' : '') + sel + '>' + p.name + stockLabel + '</option>';
            });
            return html;
        }

        function addItemRow(item) {
            item = item || {};
            var idx = itemIndex++;
            var $row = $(
                '<tr data-idx="' + idx + '">' +
                    '<td><select class="form-select form-select-sm item-product" name="items[' + idx + '][product_id]">' + productOptions(item.product_id) + '</select></td>' +
                    '<td><input type="text" class="form-control form-control-sm item-description" name="items[' + idx + '][description]" required></td>' +
                    '<td><input type="number" min="' + qtyMin + '" step="' + qtyStep + '" class="form-control form-control-sm item-quantity" name="items[' + idx + '][quantity]" value="1" required>' +
                        (tracksStock ? '<div class="item-stock-warning text-danger small mt-1 d-none">Exceeds stock</div>' : '') +
                    '</td>' +
                    '<td><input type="number" min="0" step="0.01" class="form-control form-control-sm item-unit-price" name="items[' + idx + '][unit_price]" value="0.00" required></td>' +
                    '<td class="item-subtotal">0.00</td>' +
                    '<td><button type="button" class="btn btn-sm btn-outline-danger remove-item-btn"><i class="bi bi-trash"></i></button></td>' +
                '</tr>'
            );

            $('#orderItemsBody').append($row);

            $row.find('.item-description').val(item.description || '');
            $row.find('.item-quantity').val(item.quantity || 1);
            $row.find('.item-unit-price').val(item.unit_price != null ? item.unit_price : '0.00');
            recalcRow($row);
        }

        function recalcRow($row) {
            var qty = parseFloat($row.find('.item-quantity').val()) || 0;
            var price = parseFloat($row.find('.item-unit-price').val()) || 0;
            $row.find('.item-subtotal').text((qty * price).toFixed(2));

            if (tracksStock) {
                var stock = $row.find('.item-product option:selected').data('stock');
                var $warning = $row.find('.item-stock-warning');
                if (stock !== undefined && stock !== '' && qty > parseFloat(stock)) {
                    $warning.text('Exceeds stock (' + stock + ' available)').removeClass('d-none');
                } else {
                    $warning.addClass('d-none');
                }
            }

            recalcGrandTotal();
        }

        function recalcGrandTotal() {
            var total = 0;
            $('#orderItemsBody tr').each(function() {
                total += parseFloat($(this).find('.item-subtotal').text()) || 0;
            });
            $('#orderItemsGrandTotal').text(total.toFixed(2));
            var net = Math.max(0, total - (parseFloat($('#orderDiscount').val()) || 0));
            $('#orderNetTotal').text(naira(net));
        }

        function resetItems() {
            $('#orderItemsBody').empty();
            itemIndex = 0;
            recalcGrandTotal();
        }

        function openCreateModal() {
            $form[0].reset();
            $form.attr('action', storeUrl);
            $('#orderMethod').val('');
            $('#orderIdField').val('');
            $('#orderModalTitle').text('Add order');
            resetItems();
            setNewCustomer(false);
            syncDelivery();
            addItemRow();
            modal.show();
        }

        function openEditModal(order) {
            $form.attr('action', updateUrlTemplate.replace('__ID__', order.id));
            $('#orderMethod').val('PUT');
            $('#orderIdField').val(order.id);
            setNewCustomer(false);
            $('#orderContact').val(order.contact_id);
            $('#orderDiscount').val(order.discount_amount || 0);
            $('#orderDueDate').val(order.due_date || '');
            $('#orderNotes').val(order.notes || '');
            $('#deliveryMethod').val(order.delivery_method || 'delivery');
            $('#deliveryAddress').val(order.delivery_address || '');
            $('#deliveryLocation').val(order.delivery_location || '');
            $('#deliveryDate').val(order.delivery_date || '');
            syncDelivery();
            $('#orderModalTitle').text('Edit ' + order.order_number);
            resetItems();
            (order.items && order.items.length ? order.items : [{}]).forEach(addItemRow);
            modal.show();
        }


        // "+ Add new customer": show the box and disable the select (and
        // vice versa) so only one of the two reaches the server.
        function setNewCustomer(on) {
            $('#newCustomerBox').toggleClass('d-none', !on);
            $('#newCustomerBox :input').prop('disabled', !on);
            $('#orderContact').prop('disabled', on).prop('required', !on);
            $('#newCustomerBox input[name=new_contact_name]').prop('required', on);
            $('#toggleNewCustomer').text(on ? 'Pick existing customer' : '+ Add new customer');
            syncCorporate();
        }
        function syncCorporate() {
            $('.corporate-only').toggleClass('d-none', $('#newContactType').val() !== 'corporate');
        }
        function syncDelivery() {
            var isDelivery = $('#deliveryMethod').val() === 'delivery';
            $('.delivery-only').toggleClass('d-none', !isDelivery).find(':input').prop('disabled', !isDelivery);
        }
        $('#toggleNewCustomer').on('click', function(e) {
            e.preventDefault();
            setNewCustomer($('#newCustomerBox').hasClass('d-none'));
        });
        $('#newContactType').on('change', syncCorporate);
        $('#deliveryMethod').on('change', syncDelivery);
        $('#orderDiscount').on('input', recalcGrandTotal);

        // Cancel order (confirm first)
        $('#ordersTable').on('submit', '.cancel-order-form', function(e) {
            var form = this;
            e.preventDefault();
            var number = $(form).find('button').data('number');
            alertify.confirm('Cancel order', 'Cancel ' + number + '? Stock goes back and the delivery is cancelled.', function() {
                form.submit();
            }, function() {});
        });

        // Invoice
        $('#ordersTable tbody').on('click', '.btn-invoice', function() {
            var inv = $(this).data('invoice');
            $('#invNumber').text(inv.number);
            $('#invDate').text(inv.date);
            $('#invDue').text(inv.due_date || '—');
            $('#invStatus').text(inv.status);
            $('#invCustomer').text(inv.customer || '');
            $('#invAddress').text(inv.customer_address || '');
            $('#invPhone').text(inv.customer_phone || '');
            var rows = '';
            inv.items.forEach(function(i) {
                rows += '<tr><td>' + $('<div>').text(i.description).html() + '</td><td class="text-end">' + i.quantity + (i.unit ? ' ' + i.unit : '') +
                    '</td><td class="text-end">' + naira(i.unit_price) + '</td><td class="text-end">' + naira(i.subtotal) + '</td></tr>';
            });
            $('#invItems').html(rows);
            $('#invSubtotal').text(naira(inv.subtotal));
            $('#invDiscount').text(inv.discount ? '−' + naira(inv.discount) : naira(0));
            $('#invTotal').text(naira(inv.total));
            $('#invPaid').text(naira(inv.paid));
            $('#invBalance').text(naira(inv.balance));
            $('#invNotes').text(inv.notes || '');
            $('#invTaxRow').toggleClass('d-none', !inv.tax);
            $('#invTax').text(naira(inv.tax || 0));
            var sch = '';
            if (inv.schedule && inv.schedule.length) {
                sch = '<div class="fw-semibold mb-1">Payment schedule</div><table class="table table-sm"><thead><tr><th>Instalment</th><th>Due</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th>Status</th></tr></thead><tbody>';
                inv.schedule.forEach(function(r) {
                    sch += '<tr><td>' + $('<div>').text(r.label).html() + '</td><td>' + r.due + '</td><td class="text-end">' + naira(r.amount) +
                           '</td><td class="text-end">' + naira(r.paid) + '</td><td>' + r.status + '</td></tr>';
                });
                sch += '</tbody></table>';
            }
            $('#invSchedule').html(sch);
            new bootstrap.Modal($('#invoiceModal')[0]).show();
        });
        $('#printInvoiceBtn').on('click', function() {
            var w = window.open('', '_blank');
            w.document.write('<html><head><title>Invoice</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head><body class="p-4">' + $('#invoicePrintArea').html() + '</body></html>');
            w.document.close();
            w.onload = function() { w.focus(); w.print(); };
        });

        $('#addOrderBtn').on('click', openCreateModal);
        $('#addOrderItemBtn').on('click', function() { addItemRow(); });

        $('#ordersTable tbody').on('click', '.btn-edit-order', function() {
            openEditModal($(this).data('order'));
        });

        $('#orderItemsBody')
            .on('input', '.item-quantity, .item-unit-price', function() {
                recalcRow($(this).closest('tr'));
            })
            .on('change', '.item-product', function() {
                var $opt = $(this).find('option:selected');
                var $row = $(this).closest('tr');
                if ($opt.val()) {
                    $row.find('.item-description').val($opt.data('name'));
                    $row.find('.item-unit-price').val(parseFloat($opt.data('price')).toFixed(2));
                    recalcRow($row);
                }
            })
            .on('click', '.remove-item-btn', function() {
                if ($('#orderItemsBody tr').length > 1) {
                    $(this).closest('tr').remove();
                    recalcGrandTotal();
                }
            });

        @if ($errors->any())
            resetItems();
            @if (old('items'))
                @foreach (old('items') as $oldItem)
                    addItemRow(@json($oldItem));
                @endforeach
            @else
                addItemRow();
            @endif
            @if (old('new_contact_name'))
                setNewCustomer(true);
            @else
                setNewCustomer(false);
            @endif
            syncDelivery();
            recalcGrandTotal();
            modal.show();
        @endif
    });
</script>
@endpush
