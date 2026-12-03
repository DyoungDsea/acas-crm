<?php

namespace App\Http\Controllers;

use App\Models\AgentCommission;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PropertyReservation;
use App\Models\PropertyUnit;
use App\Models\Receipt;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Reservation flow for ACAS Homes:
//   provisional (48 h hold, no payment)
//     -> confirmed (fee / deposit paid; holds until sold or cancelled)
//     -> sold (an ordinary Order is created, the fee becomes its first payment)
// A provisional hold that runs out becomes "expired" and the unit goes back
// on sale. Extending a hold needs the homes.extend permission (management).
class HomesReservationPageController extends Controller
{
    public function index(Company $company)
    {
        $this->guard($company);

        PropertyReservation::releaseExpired($company->id);

        $reservations = PropertyReservation::where('company_id', $company->id)
            ->with(['unit.property', 'contact', 'agent'])
            ->orderByRaw("case status when 'provisional' then 1 when 'confirmed' then 2 when 'expired' then 3 else 4 end")
            ->orderBy('expires_at')
            ->get();

        $availableUnits = PropertyUnit::whereHas('property', fn ($q) => $q->where('company_id', $company->id))
            ->where('sale_status', 'available')->whereNotNull('sale_price')
            ->with('property')->orderBy('property_id')->orderBy('unit_label')->get();

        return view('company.homes.reservations', [
            'company' => $company,
            'reservations' => $reservations,
            'availableUnits' => $availableUnits,
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'agents' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'vatRate' => (float) ($company->paymentSetting->vat_rate ?? 0),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    // 48-hour provisional hold. No payment needed.
    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $data = $request->validate([
            'property_unit_id' => ['required', 'string'],
            'contact_id' => ['required', 'string', Rule::exists('contacts', 'id')->where('company_id', $company->id)],
            'agent_id' => ['nullable', 'string', Rule::exists('users', 'id')->where('company_id', $company->id)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($company, $data) {
            $unit = $this->lockUnit($company, $data['property_unit_id']);

            if ($unit->sale_status !== 'available') {
                throw ValidationException::withMessages(['property_unit_id' => "{$unit->unit_label} is not available (" . (PropertyUnit::SALE_STATUSES[$unit->sale_status] ?? $unit->sale_status) . ').']);
            }

            PropertyReservation::create([
                'company_id' => $company->id,
                'property_unit_id' => $unit->id,
                'contact_id' => $data['contact_id'],
                'agent_id' => $data['agent_id'] ?? $unit->agent_id,
                'status' => 'provisional',
                'reserved_at' => now(),
                'expires_at' => now()->addHours(PropertyReservation::HOLD_HOURS),
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $unit->update(['sale_status' => 'reserved']);
        });

        return back()->with('status', 'Reserved for ' . PropertyReservation::HOLD_HOURS . ' hours. Confirm it with a fee before it expires.');
    }

    // Fee / deposit paid: the hold no longer expires.
    public function confirm(Request $request, Company $company, PropertyReservation $reservation)
    {
        $this->own($company, $reservation);

        $data = $request->validate([
            'fee_amount' => ['required', 'numeric', 'gt:0'],
            'fee_method' => ['required', Rule::in(['cash', 'transfer', 'pos', 'cheque'])],
            'fee_reference' => ['nullable', 'string', 'max:255'],
        ]);

        PropertyReservation::releaseExpired($company->id);
        $reservation->refresh();

        if ($reservation->status !== 'provisional') {
            return back()->withErrors(['reservation' => 'Only a provisional hold can be confirmed' . ($reservation->status === 'expired' ? ' — this one expired. Ask management to extend it.' : '.')]);
        }

        $reservation->update($data + ['status' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null]);

        return back()->with('status', 'Reservation confirmed. The unit is held until it is sold or cancelled.');
    }

    // Management only (homes.extend, set on the route). A provisional hold
    // can be extended; an expired one can be reopened if the unit is still free.
    public function extend(Request $request, Company $company, PropertyReservation $reservation)
    {
        $this->own($company, $reservation);

        $data = $request->validate([
            'hours' => ['required', 'integer', 'min:1', 'max:168'],
            'extension_note' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($company, $reservation, $data) {
            $unit = $this->lockUnit($company, $reservation->property_unit_id);
            $reservation = PropertyReservation::lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, ['provisional', 'expired'], true)) {
                throw ValidationException::withMessages(['reservation' => 'Only a provisional or expired hold can be extended.']);
            }

            if ($reservation->status === 'expired' && $unit->sale_status !== 'available') {
                throw ValidationException::withMessages(['reservation' => 'The unit has been taken since this hold expired.']);
            }

            $from = $reservation->status === 'provisional' && $reservation->expires_at && $reservation->expires_at->isFuture()
                ? $reservation->expires_at : now();

            $reservation->update([
                'status' => 'provisional',
                'expires_at' => $from->copy()->addHours((int) $data['hours']),
                'extensions' => $reservation->extensions + 1,
                'extension_note' => $data['extension_note'],
                'extended_by' => Auth::id(),
            ]);

            $unit->update(['sale_status' => 'reserved']);
        });

        return back()->with('status', 'Hold extended.');
    }

    public function cancel(Request $request, Company $company, PropertyReservation $reservation)
    {
        $this->own($company, $reservation);

        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:500']]);

        DB::transaction(function () use ($company, $reservation, $data) {
            $unit = $this->lockUnit($company, $reservation->property_unit_id);
            $reservation = PropertyReservation::lockForUpdate()->findOrFail($reservation->id);

            if (! $reservation->isHolding()) {
                throw ValidationException::withMessages(['reservation' => 'This reservation is already closed.']);
            }

            $reservation->update(['status' => 'cancelled', 'cancel_reason' => $data['cancel_reason'], 'expires_at' => null]);
            $unit->update(['sale_status' => 'available']);
        });

        $note = $reservation->fee_amount > 0 ? ' Any fee already paid is not refunded automatically — settle it with the customer.' : '';

        return back()->with('status', 'Reservation cancelled; the unit is available again.' . $note);
    }

    // Turn a confirmed reservation into the sale: creates the order, credits
    // the reservation fee as its first payment (with a receipt), marks the
    // unit sold and, when an agent and a rate are given, accrues commission.
    public function sell(Request $request, Company $company, PropertyReservation $reservation)
    {
        $this->own($company, $reservation);

        $data = $request->validate([
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'agent_id' => ['nullable', 'string', Rule::exists('users', 'id')->where('company_id', $company->id)],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = DB::transaction(function () use ($company, $reservation, $data) {
            $unit = $this->lockUnit($company, $reservation->property_unit_id);
            $reservation = PropertyReservation::lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== 'confirmed') {
                throw ValidationException::withMessages(['reservation' => 'Confirm the reservation with a fee before selling.']);
            }
            if ($unit->sale_price === null) {
                throw ValidationException::withMessages(['reservation' => 'This unit has no sale price.']);
            }

            $price = (float) $unit->sale_price;
            $discount = round((float) ($data['discount_amount'] ?? 0), 2);
            if ($discount > $price) {
                throw ValidationException::withMessages(['discount_amount' => 'Discount is more than the price.']);
            }

            $net = round($price - $discount, 2);
            // land and buildings are VAT-exempt; anything else uses the company VAT rate
            $tax = $unit->vat_exempt ? 0.0 : round($net * ((float) ($company->paymentSetting->vat_rate ?? 0)) / 100, 2);
            $total = round($net + $tax, 2);
            $fee = (float) $reservation->fee_amount;

            if ($fee > $total) {
                throw ValidationException::withMessages(['reservation' => 'The reservation fee is more than the sale total.']);
            }

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $reservation->contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $total,
                'discount_amount' => $discount,
                'tax_amount' => $tax,
                'due_date' => $data['due_date'] ?? null,
                'notes' => trim(($data['notes'] ?? '') . "\nSale of " . $unit->fullLabel()) ?: null,
                'created_by' => Auth::id(),
            ]);

            $order->items()->create([
                'description' => $unit->fullLabel() . ($unit->size ? ' — ' . $unit->size : ''),
                'quantity' => 1,
                'unit_price' => $price,
                'subtotal' => $price,
            ]);

            if ($fee > 0) {
                $payment = $order->payments()->create([
                    'amount' => $fee,
                    'method' => $reservation->fee_method ?: 'transfer',
                    'reference_note' => trim('Reservation fee ' . $reservation->fee_reference),
                    'received_at' => $reservation->confirmed_at ?? now(),
                    'received_by' => Auth::id(),
                ]);

                Receipt::create([
                    'payment_id' => $payment->id,
                    'receipt_number' => DocumentNumber::receipt($company->name),
                    'issued_by' => Auth::id(),
                    'issued_at' => now(),
                ]);
            }

            $agentId = $data['agent_id'] ?? $reservation->agent_id ?? $unit->agent_id;

            $unit->update(['sale_status' => 'sold', 'order_id' => $order->id, 'agent_id' => $agentId]);
            $reservation->update(['status' => 'sold', 'order_id' => $order->id]);

            $rate = (float) ($data['commission_percent'] ?? 0);
            if ($agentId && $rate > 0) {
                AgentCommission::create([
                    'company_id' => $company->id,
                    'order_id' => $order->id,
                    'agent_id' => $agentId,
                    'property_unit_id' => $unit->id,
                    'rate_percent' => $rate,
                    'base_amount' => $net,
                    'amount' => round($net * $rate / 100, 2),
                    'status' => 'pending',
                ]);
            }

            return $order;
        });

        return redirect()->route('company.homes.reservations.index', ['company' => $company->slug])
            ->with('status', "Sale created: order {$order->order_number}. Set its payment schedule on Instalments and record further payments on Payments.");
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'properties', 404);
    }

    private function own(Company $company, PropertyReservation $reservation): void
    {
        $this->guard($company);
        abort_unless($reservation->company_id === $company->id, 404);
    }

    private function lockUnit(Company $company, string $unitId): PropertyUnit
    {
        $unit = PropertyUnit::lockForUpdate()->with('property')->findOrFail($unitId);
        abort_unless($unit->property && $unit->property->company_id === $company->id, 404);

        return $unit;
    }
}
