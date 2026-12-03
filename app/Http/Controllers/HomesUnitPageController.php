<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Property;
use App\Models\PropertyReservation;
use App\Models\PropertyUnit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Sales inventory for ACAS Homes: every plot / unit that can be sold,
// with its price, status and agent. Estates themselves (ACAS Residence,
// Solaris Court, ...) are created on the existing Properties page; units
// are added here. A unit can also have rental fields (Properties page).
class HomesUnitPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        abort_unless($company->type === 'properties', 404);

        PropertyReservation::releaseExpired($company->id);

        $query = PropertyUnit::whereHas('property', fn ($q) => $q->where('company_id', $company->id))
            ->where('sale_status', '!=', 'not_for_sale')
            ->with(['property', 'agent', 'order.contact']);

        if ($request->filled('estate')) {
            $query->where('property_id', $request->input('estate'));
        }
        if ($request->filled('status')) {
            $query->where('sale_status', $request->input('status'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        $units = $query->orderBy('property_id')->orderBy('unit_label')->get();

        // totals ignore the filters so the cards always show the whole picture
        $all = PropertyUnit::whereHas('property', fn ($q) => $q->where('company_id', $company->id))
            ->where('sale_status', '!=', 'not_for_sale')
            ->get(['sale_status', 'sale_price']);

        $cards = [];
        foreach (['available', 'reserved', 'sold', 'handed_over'] as $s) {
            $set = $all->where('sale_status', $s);
            $cards[$s] = ['count' => $set->count(), 'value' => (float) $set->sum('sale_price')];
        }

        return view('company.homes.units', [
            'company' => $company,
            'units' => $units,
            'cards' => $cards,
            'estates' => Property::where('company_id', $company->id)->orderBy('title')->get(['id', 'title']),
            'agents' => $this->agents($company),
            'filters' => $request->only(['estate', 'status', 'category']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        abort_unless($company->type === 'properties', 404);

        $data = $this->validated($request, $company);

        $estate = Property::where('company_id', $company->id)->findOrFail($data['property_id']);

        $exists = PropertyUnit::where('property_id', $estate->id)->where('unit_label', $data['unit_label'])->exists();
        if ($exists) {
            return back()->withErrors(['unit_label' => 'That unit/plot label already exists in ' . $estate->title . '.'])->withInput();
        }

        PropertyUnit::create($data + ['sale_status' => 'available']);

        return back()->with('status', "{$data['unit_label']} added to {$estate->title}.");
    }

    public function update(Request $request, Company $company, PropertyUnit $unit)
    {
        abort_unless($company->type === 'properties', 404);
        $this->own($company, $unit);

        // a unit never moves between estates, so the form does not send one
        $request->merge(['property_id' => $unit->property_id]);
        $data = $this->validated($request, $company);
        unset($data['property_id']);

        // once it is reserved or sold the price is part of a live deal
        if (in_array($unit->sale_status, ['reserved', 'sold', 'handed_over'], true)) {
            unset($data['sale_price'], $data['vat_exempt']);
        }

        $duplicate = PropertyUnit::where('property_id', $unit->property_id)
            ->where('unit_label', $data['unit_label'])->where('id', '!=', $unit->id)->exists();
        if ($duplicate) {
            return back()->withErrors(['unit_label' => 'That unit/plot label already exists in this estate.'])->withInput();
        }

        // staff may only toggle available <-> withdrawn by hand; every other
        // status is set by the reservation, sale and JV actions
        $status = $request->input('sale_status');
        if (in_array($status, ['available', 'withdrawn'], true) && in_array($unit->sale_status, ['available', 'withdrawn'], true)) {
            $data['sale_status'] = $status;
        }

        $unit->update($data);

        return back()->with('status', "{$unit->unit_label} updated.");
    }

    public function handover(Company $company, PropertyUnit $unit)
    {
        abort_unless($company->type === 'properties', 404);
        $this->own($company, $unit);
        abort_unless($unit->sale_status === 'sold', 422, 'Only a sold unit can be handed over.');

        $unit->update(['sale_status' => 'handed_over']);

        return back()->with('status', "{$unit->unit_label} marked as handed over.");
    }

    private function validated(Request $request, Company $company): array
    {
        return $request->validate([
            'property_id' => ['required', 'string', Rule::exists('properties', 'id')->where('company_id', $company->id)],
            'unit_label' => ['required', 'string', 'max:100'],
            'plot_number' => ['nullable', 'string', 'max:50'],
            'size' => ['nullable', 'string', 'max:100'],
            'category' => ['required', Rule::in(array_keys(PropertyUnit::CATEGORIES))],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'vat_exempt' => ['nullable', 'boolean'],
            'agent_id' => ['nullable', 'string', Rule::exists('users', 'id')->where('company_id', $company->id)],
        ]) + ['vat_exempt' => $request->boolean('vat_exempt', true)];
    }

    private function own(Company $company, PropertyUnit $unit): void
    {
        abort_unless($unit->property && $unit->property->company_id === $company->id, 404);
    }

    private function agents(Company $company)
    {
        return User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']);
    }
}
