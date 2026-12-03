<?php

namespace App\Support;

use App\Models\Order;
use App\Models\ServiceContract;
use App\Models\ServiceContractInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Turns a due contract period into an ordinary Order, so payments,
// receipts, instalments and reports all work on it unchanged.
class ContractBilling
{
    // Bill ONE due period. Throws a ValidationException when nothing is due.
    public static function bill(ServiceContract $contract, ?Carbon $asOf = null): Order
    {
        $asOf = ($asOf ?? today())->copy()->startOfDay();

        $order = DB::transaction(function () use ($contract, $asOf) {
            $c = ServiceContract::withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);

            if ($c->status !== 'active') {
                throw ValidationException::withMessages(['contract' => 'Only an active contract can be billed.']);
            }
            if (! $c->next_billing_date || $c->next_billing_date->gt($asOf)) {
                throw ValidationException::withMessages(['contract' => 'Nothing is due on this contract yet.']);
            }

            $start = $c->next_billing_date->copy();
            $end = $c->advance($start)->subDay();

            if ($c->end_date && $start->gt($c->end_date)) {
                return null; // handled below, outside the transaction, so the status change is kept
            }

            $company = $c->company;
            $label = $c->product->name ?? $c->title;

            $order = Order::create([
                'company_id' => $c->company_id,
                'contact_id' => $c->contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $c->amount,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'due_date' => today()->addDays((int) $c->due_days),
                'notes' => "Contract: {$c->title} — {$start->format('d M Y')} to {$end->format('d M Y')}",
                'created_by' => Auth::id() ?? $c->created_by,
            ]);

            $order->items()->create([
                'product_id' => $c->product_id,
                'description' => "{$label} ({$start->format('d M Y')} – {$end->format('d M Y')})",
                'quantity' => 1,
                'unit_price' => $c->amount,
                'subtotal' => $c->amount,
            ]);

            ServiceContractInvoice::create([
                'service_contract_id' => $c->id,
                'order_id' => $order->id,
                'period_start' => $start,
                'period_end' => $end,
            ]);

            $next = $c->advance($start);
            $finished = $c->end_date && $next->gt($c->end_date);

            $c->update([
                'last_billed_at' => now(),
                'billed_count' => $c->billed_count + 1,
                'next_billing_date' => $finished ? null : $next,
                'status' => $finished ? 'ended' : 'active',
            ]);

            return $order;
        });

        if (! $order) {
            ServiceContract::withoutGlobalScopes()->whereKey($contract->id)->update(['status' => 'ended', 'next_billing_date' => null]);

            throw ValidationException::withMessages(['contract' => 'This contract has reached its end date and was closed.']);
        }

        return $order;
    }

    // Bill every due period of the given contracts (used by the scheduled
    // command and the "Bill all due" button). A contract that missed
    // several periods catches up, at most 12 per run. Returns the count.
    public static function billAllDue($contracts, ?Carbon $asOf = null): int
    {
        $count = 0;

        foreach ($contracts as $contract) {
            for ($i = 0; $i < 12; $i++) {
                try {
                    self::bill($contract, $asOf);
                    $count++;
                } catch (ValidationException $e) {
                    break; // nothing more due on this one
                }
            }
        }

        return $count;
    }
}
