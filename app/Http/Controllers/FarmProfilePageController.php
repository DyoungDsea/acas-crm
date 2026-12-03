<?php

namespace App\Http\Controllers;

use App\Models\ClientSite;
use App\Models\Company;
use App\Models\Contact;
use App\Models\FarmCost;
use App\Models\FarmPerformanceRecord;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Client farms for UFDB: several farms per customer, each with an assigned field officer,
// crops/livestock, running costs and performance. Field officers only see their own farms.
class FarmProfilePageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = ClientSite::where('company_id', $company->id)->with(['contact:id,name', 'officer:id,name'])
            ->withSum('costs', 'amount')->orderBy('name');
        $this->limit($q);
        if ($request->filled('officer')) {
            $q->where('assigned_to', $request->officer);
        }
        if ($request->filled('q')) {
            $t = '%'.$request->q.'%';
            $q->where(fn ($w) => $w->where('name', 'like', $t)->orWhere('location', 'like', $t)->orWhereHas('contact', fn ($c) => $c->where('name', 'like', $t)));
        }

        return view('company.farms.index', [
            'company' => $company,
            'farms' => $q->paginate(30)->withQueryString(),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'limited' => Access::ownOnly(),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);
        $d = $this->validated($request, $company);
        $d['assigned_to'] = Access::ownOnly() ? auth()->id() : ($d['assigned_to'] ?? null);

        $farm = ClientSite::create($d + ['company_id' => $company->id]);

        return redirect()->route('company.farms.show', ['company' => $company->slug, 'farm' => $farm->id])->with('status', 'Farm added.');
    }

    public function show(Company $company, string $farm)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);
        $f->load(['contact', 'officer', 'costs' => fn ($q) => $q->orderByDesc('spent_on'), 'performance' => fn ($q) => $q->orderByDesc('recorded_on'), 'jobs' => fn ($q) => $q->with('status')->latest()]);

        $costTotal = (float) $f->costs->sum('amount');
        $revenue = (float) $f->performance->where('metric', 'revenue')->sum('value');

        return view('company.farms.show', [
            'company' => $company, 'farm' => $f,
            'costTotal' => $costTotal, 'revenue' => $revenue, 'net' => $revenue - $costTotal,
            'costByCategory' => $f->costs->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'))->sortDesc(),
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'categories' => FarmCost::CATEGORIES, 'metrics' => FarmPerformanceRecord::METRICS,
            'limited' => Access::ownOnly(),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, string $farm)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);
        $d = $this->validated($request, $company, false);
        if (Access::ownOnly()) {
            unset($d['assigned_to']);   // officers cannot reassign farms
        }
        $f->update($d);

        return back()->with('status', 'Farm updated.');
    }

    public function addCost(Request $request, Company $company, string $farm)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);

        $d = $request->validate([
            'category' => ['required', Rule::in(array_keys(FarmCost::CATEGORIES))],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'spent_on' => ['required', 'date'],
        ]);
        FarmCost::create($d + ['company_id' => $company->id, 'client_site_id' => $f->id, 'created_by' => auth()->id()]);

        return back()->with('status', 'Cost recorded.');
    }

    public function deleteCost(Company $company, string $farm, string $cost)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);
        $f->costs()->whereKey($cost)->firstOrFail()->delete();

        return back()->with('status', 'Cost removed.');
    }

    public function addPerformance(Request $request, Company $company, string $farm)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);

        $d = $request->validate([
            'metric' => ['required', Rule::in(array_keys(FarmPerformanceRecord::METRICS))],
            'subject' => ['nullable', 'string', 'max:120'],
            'value' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'unit' => ['nullable', 'string', 'max:20'],
            'recorded_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        if ($d['metric'] === 'revenue') {
            $d['unit'] = '₦';
        }
        FarmPerformanceRecord::create($d + ['company_id' => $company->id, 'client_site_id' => $f->id, 'created_by' => auth()->id()]);

        return back()->with('status', 'Performance record added.');
    }

    public function deletePerformance(Company $company, string $farm, string $record)
    {
        $this->guard($company);
        $f = $this->find($company, $farm);
        $f->performance()->whereKey($record)->firstOrFail()->delete();

        return back()->with('status', 'Record removed.');
    }

    // ---- helpers ---------------------------------------------------------

    private function validated(Request $request, Company $company, bool $needsOwner = true): array
    {
        $d = $request->validate([
            'contact_id' => [$needsOwner ? 'required' : 'nullable', 'string'],
            'name' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'size_unit' => ['nullable', 'string', 'max:20'],
            'main_activity' => ['nullable', 'string', 'max:160'],
            'crops' => ['nullable', 'string', 'max:255'],
            'livestock' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'assigned_to' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        if (! empty($d['contact_id'])) {
            $c = Contact::where('company_id', $company->id)->whereKey($d['contact_id'])->first();
            abort_unless($c, 422);
            abort_if(Access::ownOnly() && $c->assigned_to !== auth()->id(), 422, 'That customer is not assigned to you.');
        } else {
            unset($d['contact_id']);
        }
        if (! empty($d['assigned_to'])) {
            abort_unless(User::where('company_id', $company->id)->whereKey($d['assigned_to'])->exists(), 422);
        }
        $d['status'] = $d['status'] ?? 'active';

        return $d;
    }

    private function limit($query): void
    {
        if (Access::ownOnly()) {
            $query->where('assigned_to', auth()->id());
        }
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'agric_services', 404);
    }

    private function find(Company $company, string $id): ClientSite
    {
        $q = ClientSite::where('company_id', $company->id)->whereKey($id);
        $this->limit($q);

        return $q->firstOrFail();   // 404 when a field officer opens someone else's farm
    }
}
