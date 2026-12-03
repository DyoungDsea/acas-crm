<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ServiceJob;
use App\Models\ServiceTargetRule;
use Illuminate\Http\Request;

// Target resolution time per priority ("urgent: 4 hours"). Service jobs
// created without a target date take their due time from these.
class ServiceTargetPageController extends Controller
{
    private const TYPES = ['pharmacy', 'agric_services', 'automotive', 'energy'];

    public function index(Company $company)
    {
        abort_unless(in_array($company->type, self::TYPES, true), 404);

        return view('company.service.targets', [
            'company' => $company,
            'priorities' => ServiceJob::PRIORITIES,
            'hours' => ServiceTargetRule::where('company_id', $company->id)->pluck('hours', 'priority'),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company)
    {
        abort_unless(in_array($company->type, self::TYPES, true), 404);

        $data = $request->validate([
            'hours' => ['required', 'array'],
            'hours.*' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);

        foreach (array_keys(ServiceJob::PRIORITIES) as $priority) {
            $h = $data['hours'][$priority] ?? null;
            if ($h === null || $h === '') {
                ServiceTargetRule::where('company_id', $company->id)->where('priority', $priority)->delete();
            } else {
                ServiceTargetRule::updateOrCreate(['company_id' => $company->id, 'priority' => $priority], ['hours' => (int) $h]);
            }
        }

        return back()->with('status', 'Target times saved. They apply to new jobs that have no target date.');
    }
}
