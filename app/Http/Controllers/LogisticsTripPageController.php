<?php

namespace App\Http\Controllers;

use App\Models\ClientVehicle;
use App\Models\Company;
use App\Models\Contact;
use App\Models\LogisticsTrip;
use App\Models\Order;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Logistics trips priced by distance, weight, fixed price or contract rate, then invoiced.
class LogisticsTripPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = LogisticsTrip::where('company_id', $company->id)->with(['contact:id,name', 'vehicle', 'driver:id,name'])->latest('trip_date');
        if ($request->filled('status') && isset(LogisticsTrip::STATUSES[$request->status])) {
            $q->where('status', $request->status);
        }

        return view('company.fleet.trips', [
            'company' => $company,
            'trips' => $q->paginate(30)->withQueryString(),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'vehicles' => ClientVehicle::where('company_id', $company->id)->orderBy('make')->get(),
            'drivers' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'models' => LogisticsTrip::MODELS, 'statuses' => LogisticsTrip::STATUSES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $d = $request->validate([
            'contact_id' => ['required', 'string'],
            'client_vehicle_id' => ['nullable', 'string'],
            'driver_id' => ['nullable', 'string'],
            'trip_date' => ['required', 'date'],
            'origin' => ['required', 'string', 'max:160'],
            'destination' => ['required', 'string', 'max:160'],
            'cargo' => ['nullable', 'string', 'max:255'],
            'pricing_model' => ['required', Rule::in(array_keys(LogisticsTrip::MODELS))],
            'distance_km' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'weight_kg' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'rate' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'contract_ref' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        abort_unless(Contact::where('company_id', $company->id)->whereKey($d['contact_id'])->exists(), 422);
        if (! empty($d['client_vehicle_id'])) {
            abort_unless(ClientVehicle::where('company_id', $company->id)->whereKey($d['client_vehicle_id'])->exists(), 422);
        }
        if (! empty($d['driver_id'])) {
            abort_unless(User::where('company_id', $company->id)->whereKey($d['driver_id'])->exists(), 422);
        }
        if ($d['pricing_model'] === 'distance' && empty($d['distance_km'])) {
            throw ValidationException::withMessages(['distance_km' => 'Enter the distance for a trip priced by distance.']);
        }
        if ($d['pricing_model'] === 'weight' && empty($d['weight_kg'])) {
            throw ValidationException::withMessages(['weight_kg' => 'Enter the weight for a trip priced by weight.']);
        }
        if ($d['pricing_model'] === 'contract' && empty($d['contract_ref'])) {
            throw ValidationException::withMessages(['contract_ref' => 'Enter the contract reference.']);
        }

        $amount = LogisticsTrip::price($d['pricing_model'], (float) $d['rate'], $d['distance_km'] ?? null, $d['weight_kg'] ?? null);

        $t = LogisticsTrip::create($d + [
            'company_id' => $company->id,
            'trip_number' => DocumentNumber::trip($company->name),
            'amount' => $amount, 'status' => 'planned', 'created_by' => auth()->id(),
        ]);

        return back()->with('status', "Trip {$t->trip_number} added: ".formatNaira($amount).'.');
    }

    public function status(Request $request, Company $company, string $trip)
    {
        $this->guard($company);
        $t = LogisticsTrip::where('company_id', $company->id)->whereKey($trip)->firstOrFail();
        abort_if(in_array($t->status, ['invoiced'], true), 422, 'An invoiced trip cannot change status.');

        $d = $request->validate(['status' => ['required', Rule::in(['planned', 'in_transit', 'delivered', 'cancelled'])]]);
        $t->update(['status' => $d['status']]);

        return back()->with('status', 'Trip updated.');
    }

    public function invoice(Company $company, string $trip)
    {
        $this->guard($company);

        $order = DB::transaction(function () use ($company, $trip) {
            $t = LogisticsTrip::where('company_id', $company->id)->whereKey($trip)->lockForUpdate()->firstOrFail();
            abort_unless($t->status === 'delivered' && ! $t->order_id, 422, 'Only a delivered, not yet invoiced trip can be invoiced.');

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $t->contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $t->amount,
                'discount_amount' => 0,
                'notes' => "Trip {$t->trip_number}",
                'created_by' => auth()->id(),
            ]);
            $order->items()->create([
                'description' => "Haulage {$t->origin} → {$t->destination} ({$t->trip_date->format('d M Y')})".($t->contract_ref ? " · contract {$t->contract_ref}" : ''),
                'quantity' => 1, 'unit_price' => $t->amount, 'subtotal' => $t->amount,
            ]);
            $t->update(['order_id' => $order->id, 'status' => 'invoiced']);

            return $order;
        });

        return back()->with('status', "Invoiced on order {$order->order_number}.");
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'automotive', 404);
    }
}
