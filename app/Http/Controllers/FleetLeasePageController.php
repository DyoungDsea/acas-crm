<?php

namespace App\Http\Controllers;

use App\Models\ClientVehicle;
use App\Models\Company;
use App\Models\Contact;
use App\Models\FleetLease;
use App\Models\Order;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Company-owned vehicles leased to customers, invoiced one period at a time.
class FleetLeasePageController extends Controller
{
    public function index(Company $company)
    {
        $this->guard($company);

        return view('company.fleet.leases', [
            'company' => $company,
            'leases' => FleetLease::where('company_id', $company->id)->with(['vehicle', 'contact'])->orderByRaw("status = 'active' desc")->latest()->paginate(30),
            'vehicles' => ClientVehicle::where('company_id', $company->id)->where('ownership', 'company')->whereIn('status', ['active'])->orderBy('make')->get(),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'frequencies' => FleetLease::FREQUENCIES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $d = $request->validate([
            'client_vehicle_id' => ['required', 'string'],
            'contact_id' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'rate_amount' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'frequency' => ['required', Rule::in(array_keys(FleetLease::FREQUENCIES))],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        abort_unless(Contact::where('company_id', $company->id)->whereKey($d['contact_id'])->exists(), 422);

        DB::transaction(function () use ($company, $d) {
            $v = ClientVehicle::where('company_id', $company->id)->whereKey($d['client_vehicle_id'])->lockForUpdate()->firstOrFail();
            if ($v->ownership !== 'company' || $v->status !== 'active') {
                throw ValidationException::withMessages(['client_vehicle_id' => 'Only an available company-owned vehicle can be leased.']);
            }
            FleetLease::create($d + [
                'company_id' => $company->id, 'deposit' => $d['deposit'] ?? 0,
                'next_billing_date' => $d['start_date'], 'status' => 'active', 'created_by' => auth()->id(),
            ]);
            $v->update(['status' => 'leased']);
        });

        return back()->with('status', 'Lease started. Bill each period from this page.');
    }

    public function bill(Company $company, string $lease)
    {
        $this->guard($company);

        $order = DB::transaction(function () use ($company, $lease) {
            $l = FleetLease::where('company_id', $company->id)->whereKey($lease)->lockForUpdate()->firstOrFail();
            abort_unless($l->status === 'active' && $l->next_billing_date, 422, 'This lease is not active.');
            $l->load('vehicle');

            $start = $l->next_billing_date;
            $next = $l->advance($start);
            if ($l->end_date && $start->gt($l->end_date)) {
                throw ValidationException::withMessages(['lease' => 'The lease period has ended. End the lease instead.']);
            }
            $end = $next->copy()->subDay();
            if ($l->end_date && $end->gt($l->end_date)) {
                $end = $l->end_date->copy();
            }

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $l->contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $l->rate_amount,
                'discount_amount' => 0,
                'notes' => "Lease of {$l->vehicle->label()} · {$start->format('d M Y')} to {$end->format('d M Y')}",
                'created_by' => auth()->id(),
            ]);
            $order->items()->create([
                'description' => "Vehicle lease: {$l->vehicle->label()} ({$start->format('d M')} – {$end->format('d M Y')})",
                'quantity' => 1, 'unit_price' => $l->rate_amount, 'subtotal' => $l->rate_amount,
            ]);
            $l->invoices()->create(['order_id' => $order->id, 'period_start' => $start, 'period_end' => $end]);
            $l->update(['next_billing_date' => $next, 'billed_count' => $l->billed_count + 1]);

            return $order;
        });

        return back()->with('status', "Period billed on order {$order->order_number}.");
    }

    public function end(Company $company, string $lease)
    {
        $this->guard($company);

        DB::transaction(function () use ($company, $lease) {
            $l = FleetLease::where('company_id', $company->id)->whereKey($lease)->lockForUpdate()->firstOrFail();
            abort_unless($l->status === 'active', 422);
            $l->update(['status' => 'ended', 'next_billing_date' => null]);
            ClientVehicle::where('id', $l->client_vehicle_id)->where('status', 'leased')->update(['status' => 'active']);
        });

        return back()->with('status', 'Lease ended and the vehicle is available again.');
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'automotive', 404);
    }
}
