<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\JvAgreement;
use App\Models\JvAllocation;
use App\Models\Property;
use App\Models\PropertyUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Joint-venture land development: ACAS provides the land, the developer
// funds and builds, and the completed units are shared by the agreed
// ratio. The ratio is typed per agreement. Units are allocated to a side;
// units allocated to the developer are taken off ACAS's sale list
// (sale_status = jv_developer) so they cannot be reserved or sold by ACAS.
class HomesJvPageController extends Controller
{
    public function index(Company $company)
    {
        $this->guard($company);

        $agreements = JvAgreement::where('company_id', $company->id)
            ->with(['property', 'partner', 'allocations.unit'])
            ->latest()->get();

        // completed units of each estate that are not yet allocated
        $unallocated = [];
        foreach ($agreements as $a) {
            if (! $a->property_id) {
                continue;
            }
            $unallocated[$a->id] = PropertyUnit::where('property_id', $a->property_id)
                ->whereDoesntHave('jvAllocation')
                ->whereIn('sale_status', ['available', 'not_for_sale'])
                ->orderBy('unit_label')->get(['id', 'unit_label', 'plot_number', 'sale_price']);
        }

        return view('company.homes.jv', [
            'company' => $company,
            'agreements' => $agreements,
            'unallocated' => $unallocated,
            'estates' => Property::where('company_id', $company->id)->orderBy('title')->get(['id', 'title']),
            'partners' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        JvAgreement::create($this->validated($request, $company) + ['company_id' => $company->id, 'created_by' => Auth::id()]);

        return back()->with('status', 'JV agreement saved.');
    }

    public function update(Request $request, Company $company, JvAgreement $agreement)
    {
        $this->own($company, $agreement);

        $agreement->update($this->validated($request, $company));

        return back()->with('status', 'JV agreement updated.');
    }

    // Give completed units to ACAS or to the developer.
    public function allocate(Request $request, Company $company, JvAgreement $agreement)
    {
        $this->own($company, $agreement);

        $data = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['string'],
            'party' => ['required', Rule::in(['acas', 'developer'])],
        ]);

        DB::transaction(function () use ($agreement, $data) {
            $units = PropertyUnit::lockForUpdate()
                ->where('property_id', $agreement->property_id)
                ->whereIn('id', $data['unit_ids'])->get();

            if ($units->count() !== count(array_unique($data['unit_ids']))) {
                throw ValidationException::withMessages(['unit_ids' => 'Some units do not belong to this estate.']);
            }

            foreach ($units as $unit) {
                if (JvAllocation::where('property_unit_id', $unit->id)->exists()) {
                    throw ValidationException::withMessages(['unit_ids' => "{$unit->unit_label} is already allocated."]);
                }
                if (! in_array($unit->sale_status, ['available', 'not_for_sale'], true)) {
                    throw ValidationException::withMessages(['unit_ids' => "{$unit->unit_label} is {$unit->sale_status} and cannot be allocated."]);
                }

                JvAllocation::create(['jv_agreement_id' => $agreement->id, 'property_unit_id' => $unit->id, 'party' => $data['party']]);

                if ($data['party'] === 'developer') {
                    $unit->update(['sale_status' => 'jv_developer']);
                } elseif ($unit->sale_status === 'not_for_sale') {
                    $unit->update(['sale_status' => 'available']);
                }
            }
        });

        return back()->with('status', count($data['unit_ids']) . ' unit(s) allocated.');
    }

    public function release(Company $company, JvAgreement $agreement, JvAllocation $allocation)
    {
        $this->own($company, $agreement);
        abort_unless($allocation->jv_agreement_id === $agreement->id, 404);

        $unit = $allocation->unit;
        if (in_array($unit->sale_status, ['reserved', 'sold', 'handed_over'], true)) {
            return back()->withErrors(['unit_ids' => "{$unit->unit_label} is {$unit->sale_status}; it cannot be taken out of the agreement."]);
        }

        DB::transaction(function () use ($allocation, $unit) {
            $allocation->delete();
            if ($unit->sale_status === 'jv_developer') {
                $unit->update(['sale_status' => 'available']);
            }
        });

        return back()->with('status', 'Allocation removed.');
    }

    private function validated(Request $request, Company $company): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'property_id' => ['nullable', 'string', Rule::exists('properties', 'id')->where('company_id', $company->id)],
            'partner_contact_id' => ['nullable', 'string', Rule::exists('contacts', 'id')->where('company_id', $company->id)],
            'acas_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'developer_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'land_description' => ['nullable', 'string', 'max:2000'],
            'development_cost' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', Rule::in(array_keys(JvAgreement::STATUSES))],
            'signed_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (abs($data['acas_percent'] + $data['developer_percent'] - 100) > 0.001) {
            throw ValidationException::withMessages(['developer_percent' => 'The two shares must add up to 100%.']);
        }

        return $data;
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'properties', 404);
    }

    private function own(Company $company, JvAgreement $agreement): void
    {
        $this->guard($company);
        abort_unless($agreement->company_id === $company->id, 404);
    }
}
