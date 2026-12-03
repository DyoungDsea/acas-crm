<?php

namespace App\Http\Controllers;

use App\Models\ClientVehicle;
use App\Models\Company;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Vehicle register for the workshop and fleet units: client-owned vehicles
// that T & T manages, and company-owned vehicles that can be leased out.
class ClientVehiclePageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = ClientVehicle::where('company_id', $company->id)->with('owner')->orderBy('make')->orderBy('model');
        if ($request->filled('status') && isset(ClientVehicle::STATUSES[$request->status])) {
            $q->where('status', $request->status);
        }
        if ($request->filled('ownership') && isset(ClientVehicle::OWNERSHIP[$request->ownership])) {
            $q->where('ownership', $request->ownership);
        }
        if ($request->filled('q')) {
            $t = '%'.$request->q.'%';
            $q->where(fn ($w) => $w->where('registration_number', 'like', $t)->orWhere('make', 'like', $t)->orWhere('model', 'like', $t)->orWhere('vin', 'like', $t));
        }

        return view('company.fleet.vehicles', [
            'company' => $company,
            'vehicles' => $q->paginate(30)->withQueryString(),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'statuses' => ClientVehicle::STATUSES, 'ownership' => ClientVehicle::OWNERSHIP,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);
        $data = $this->validated($request, $company);
        $v = ClientVehicle::create($data + ['company_id' => $company->id]);

        return redirect()->route('company.fleet.vehicles.show', ['company' => $company->slug, 'vehicle' => $v->id])->with('status', 'Vehicle added.');
    }

    public function show(Company $company, string $vehicle)
    {
        $this->guard($company);
        $v = ClientVehicle::where('company_id', $company->id)->whereKey($vehicle)->firstOrFail();
        $v->load(['owner', 'jobs' => fn ($q) => $q->with(['status', 'lines'])->latest(), 'leases.contact']);

        return view('company.fleet.vehicle-show', [
            'company' => $company, 'v' => $v,
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'statuses' => ClientVehicle::STATUSES, 'ownership' => ClientVehicle::OWNERSHIP,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, string $vehicle)
    {
        $this->guard($company);
        $v = ClientVehicle::where('company_id', $company->id)->whereKey($vehicle)->firstOrFail();
        $data = $this->validated($request, $company);

        // a vehicle out on lease keeps that status until the lease is ended
        if ($v->status === 'leased' && $data['status'] !== 'leased' && $v->leases()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['status' => 'End the active lease before changing this vehicle\'s status.']);
        }
        $v->update($data);

        return back()->with('status', 'Vehicle updated.');
    }

    private function validated(Request $request, Company $company): array
    {
        $d = $request->validate([
            'ownership' => ['required', Rule::in(array_keys(ClientVehicle::OWNERSHIP))],
            'contact_id' => ['nullable', 'string'],
            'make' => ['required', 'string', 'max:80'],
            'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'min:1950', 'max:2100'],
            'registration_number' => ['nullable', 'string', 'max:30'],
            'vin' => ['nullable', 'string', 'max:40'],
            'colour' => ['nullable', 'string', 'max:40'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'status' => ['required', Rule::in(array_keys(ClientVehicle::STATUSES))],
            'next_service_due' => ['nullable', 'date'],
            'insurance_expiry' => ['nullable', 'date'],
            'roadworthiness_expiry' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        if ($d['ownership'] === 'client') {
            if (empty($d['contact_id'])) {
                throw ValidationException::withMessages(['contact_id' => 'A client-owned vehicle needs its owner.']);
            }
            abort_unless(Contact::where('company_id', $company->id)->whereKey($d['contact_id'])->exists(), 422);
        } else {
            $d['contact_id'] = null;
        }

        return $d;
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'automotive', 404);
    }
}
