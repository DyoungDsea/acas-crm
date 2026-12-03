<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Kezong's own exchange rates (naira per 1 unit of foreign currency).
// The latest rate on or before today is what new quotes and purchase orders default to.
class ExchangeRatePageController extends Controller
{
    public function index(Company $company)
    {
        abort_unless(in_array($company->type, array_merge(['trading'], Company::FARM_UNIT_TYPES), true), 404);

        $rates = ExchangeRate::where('company_id', $company->id)->orderByDesc('effective_on')->orderBy('currency')->limit(100)->get();
        $current = [];
        foreach (array_keys(ExchangeRate::CURRENCIES) as $c) {
            if ($c !== 'NGN') {
                $current[$c] = ExchangeRate::current($company->id, $c);
            }
        }

        return view('company.kezong.rates', [
            'company' => $company, 'rates' => $rates, 'current' => $current,
            'currencies' => collect(ExchangeRate::CURRENCIES)->except('NGN')->all(),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        abort_unless(in_array($company->type, array_merge(['trading'], Company::FARM_UNIT_TYPES), true), 404);

        $data = $request->validate([
            'currency' => ['required', Rule::in(array_keys(ExchangeRate::CURRENCIES)), 'not_in:NGN'],
            'rate_to_ngn' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'effective_on' => ['required', 'date'],
        ]);

        ExchangeRate::updateOrCreate(
            ['company_id' => $company->id, 'currency' => $data['currency'], 'effective_on' => $data['effective_on']],
            ['rate_to_ngn' => $data['rate_to_ngn'], 'created_by' => auth()->id()]
        );

        return back()->with('status', "{$data['currency']} rate saved.");
    }

    public function destroy(Company $company, string $rate)
    {
        abort_unless(in_array($company->type, array_merge(['trading'], Company::FARM_UNIT_TYPES), true), 404);
        ExchangeRate::where('company_id', $company->id)->where('id', $rate)->firstOrFail()->delete();

        return back()->with('status', 'Rate removed.');
    }
}
