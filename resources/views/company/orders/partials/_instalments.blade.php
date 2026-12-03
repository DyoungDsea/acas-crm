{{-- Include on the order page and invoice:
     @include('company.orders.partials.instalments', ['order' => $order])
     Needs $order->instalments loaded (or it will lazy-load). --}}
@if ($order->instalments->isNotEmpty())
<div class="mt-3">
    <div class="fw-semibold mb-1">Payment schedule</div>
    <table class="table table-sm mb-0">
        <thead><tr><th>#</th><th>Instalment</th><th>Due</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($order->instalmentRows() as $r)
            <tr>
                <td>{{ $r->instalment->sequence }}</td>
                <td>{{ $r->instalment->label }}</td>
                <td>{{ $r->instalment->due_date->format('d M Y') }}</td>
                <td class="text-end">{{ formatNaira($r->instalment->amount, 2) }}</td>
                <td class="text-end">{{ formatNaira($r->paid, 2) }}</td>
                <td>{{ $r->state === 'paid' ? 'Paid' : ($r->late ? 'Late' : ($r->state === 'part' ? 'Part paid' : 'Not yet due')) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
