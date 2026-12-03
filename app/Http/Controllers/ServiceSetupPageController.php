<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ServiceCategory;
use App\Models\ServiceStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Edit the company's own service categories and statuses.
// Nothing is deleted: a name is renamed or switched off, so old jobs
// keep their category and status.
class ServiceSetupPageController extends Controller
{
    public function index(Company $company)
    {
        $this->authorizeSetup();

        return view('company.service.setup', [
            'company' => $company,
            'categories' => ServiceCategory::where('company_id', $company->id)->orderBy('name')->get(),
            'statuses' => ServiceStatus::where('company_id', $company->id)->orderBy('sort_order')->get(),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function storeCategory(Request $request, Company $company)
    {
        $this->authorizeSetup();
        $data = $request->validate(['name' => ['required', 'string', 'max:120',
            Rule::unique('service_categories')->where('company_id', $company->id)]]);
        ServiceCategory::create(['company_id' => $company->id, 'name' => $data['name']]);

        return $this->back($company);
    }

    public function updateCategory(Request $request, Company $company, ServiceCategory $category)
    {
        $this->authorizeSetup();
        abort_unless($category->company_id === $company->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120',
            Rule::unique('service_categories')->where('company_id', $company->id)->ignore($category->id)]]);
        $category->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);

        return $this->back($company);
    }

    public function storeStatus(Request $request, Company $company)
    {
        $this->authorizeSetup();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('service_statuses')->where('company_id', $company->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        ServiceStatus::create([
            'company_id' => $company->id, 'name' => $data['name'],
            'sort_order' => $data['sort_order'] ?? 99, 'is_closed' => $request->boolean('is_closed'),
        ]);

        return $this->back($company);
    }

    public function updateStatus(Request $request, Company $company, ServiceStatus $status)
    {
        $this->authorizeSetup();
        abort_unless($status->company_id === $company->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('service_statuses')->where('company_id', $company->id)->ignore($status->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $status->update([
            'name' => $data['name'], 'sort_order' => $data['sort_order'] ?? $status->sort_order,
            'is_closed' => $request->boolean('is_closed'), 'is_active' => $request->boolean('is_active'),
        ]);

        return $this->back($company);
    }

    private function authorizeSetup(): void
    {
        $u = auth()->user();
        abort_unless($u->is_super_admin || $u->hasAnyRole(['company_admin', 'management']), 403);
    }

    private function back(Company $company)
    {
        return redirect()->route('company.service.setup', ['company' => $company->slug])->with('status', 'Saved.');
    }
}
