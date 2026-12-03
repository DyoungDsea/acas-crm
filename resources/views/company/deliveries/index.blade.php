@extends('layouts.app')

@section('title', 'Deliveries')

@push('styles')
<link href="{{ asset('assets/DataTables/datatables.min.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 mb-1">Deliveries</h1>
        <p class="text-muted small mb-0">Fulfilment tracking for {{ $company->name }}.</p>
    </div>
    <div class="btn-group btn-group-sm">
        @foreach ([null => 'All', 'pending' => 'Pending', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $key => $label)
            <a class="btn btn-outline-secondary {{ ($filter ?? null) === $key ? 'active' : '' }}"
               href="{{ route('company.deliveries.index', ['company' => $company->slug] + ($key ? ['status' => $key] : [])) }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <table class="table table-hover align-middle w-100" id="deliveriesTable">
            <thead>
                <tr>
                    <th>S/N</th><th>Order #</th><th>Customer</th><th>Method</th><th>Location</th>
                    <th>Date</th><th>Carrier</th><th>Status</th><th>Order total</th><th class="text-end no-export">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deliveries as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="fw-semibold">{{ $row->order->order_number }}</td>
                    <td>{{ $row->order->contact->name ?? '—' }}</td>
                    <td>{{ ucfirst($row->method) }}</td>
                    <td>{{ $row->location ?: '—' }}</td>
                    <td>{{ $row->delivery_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ $row->carrier ?: '—' }}</td>
                    <td>
                        <span class="badge {{ $row->status === 'cancelled' ? 'text-bg-danger' : ($row->isPending() ? 'text-bg-warning' : 'text-bg-success') }}">{{ $row->label() }}</span>
                    </td>
                    <td>{{ formatNaira($row->order->total_amount, 2) }}</td>
                    <td class="text-end no-export">
                        @if ($row->order->status !== 'void')
                            @php
                                $payload = [
                                    'id' => $row->id,
                                    'order_number' => $row->order->order_number,
                                    'method' => $row->method,
                                    'status' => $row->status,
                                    'statuses' => collect(\App\Models\Delivery::statusesFor($row->method))->mapWithKeys(fn ($s) => [$s => \App\Models\Delivery::LABELS[$s]]),
                                    'carrier' => $row->carrier,
                                    'delivery_date' => $row->delivery_date?->toDateString(),
                                    'address' => $row->address,
                                    'location' => $row->location,
                                    'notes' => $row->notes,
                                    'proof_url' => $row->proof_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($row->proof_path) : null,
                                ];
                            @endphp
                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-delivery" data-delivery='{{ json_encode($payload) }}'>
                                <i class="bi bi-pencil"></i> Update
                            </button>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="deliveryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="deliveryForm" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title" id="deliveryModalTitle">Update delivery</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if ($errors->any())
                        <div class="alert alert-danger small">{{ $errors->first() }}</div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select class="form-select" name="status" id="dStatus" required></select>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Carrier / driver</label><input type="text" class="form-control" name="carrier" id="dCarrier"></div>
                        <div class="col-md-6"><label class="form-label">Date</label><input type="date" class="form-control" name="delivery_date" id="dDate"></div>
                        <div class="col-md-6"><label class="form-label">Location</label><input type="text" class="form-control" name="location" id="dLocation"></div>
                        <div class="col-md-6"><label class="form-label">Address</label><input type="text" class="form-control" name="address" id="dAddress"></div>
                        <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" rows="2" name="notes" id="dNotes"></textarea></div>
                        <div class="col-12">
                            <label class="form-label">Proof of delivery (photo)</label>
                            <input type="file" class="form-control" name="proof" accept="image/*">
                            <div class="mt-2" id="dProof"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/DataTables/datatables.min.js') }}"></script>
<script>
    $(function() {
        $('#deliveriesTable').DataTable({
            ordering: false, paging: false, info: false,
            language: { emptyTable: "No deliveries yet" }
        });

        var modal = new bootstrap.Modal($('#deliveryModal')[0]);
        var urlTemplate = "{{ route('company.deliveries.update', ['company' => $company->slug, 'delivery' => '__ID__']) }}";

        $('#deliveriesTable tbody').on('click', '.btn-edit-delivery', function() {
            var d = $(this).data('delivery');
            $('#deliveryForm').attr('action', urlTemplate.replace('__ID__', d.id));
            $('#deliveryModalTitle').text('Delivery for ' + d.order_number + ' (' + d.method + ')');
            var opts = '';
            $.each(d.statuses, function(key, label) {
                opts += '<option value="' + key + '"' + (key === d.status ? ' selected' : '') + '>' + label + '</option>';
            });
            $('#dStatus').html(opts);
            $('#dCarrier').val(d.carrier || '');
            $('#dDate').val(d.delivery_date || '');
            $('#dLocation').val(d.location || '');
            $('#dAddress').val(d.address || '');
            $('#dNotes').val(d.notes || '');
            $('#dProof').html(d.proof_url ? '<a href="' + d.proof_url + '" target="_blank">View current proof</a>' : '');
            modal.show();
        });
    });
</script>
@endpush
