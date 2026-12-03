<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Leads and follow-ups, on top of the existing Deals and Pipelines.
// A "lead" here is a Deal whose contact is (or was) a lead. Every lead
// has a responsible person, a next action and a follow-up date (ACAS
// requirement). Moving a lead into a stage named "Won..." or "Order
// Confirmed" wins it and turns the contact into a customer; a stage
// named "Lost..." loses it and asks for a reason. Any other stage
// keeps it open.
//
// Use `php artisan leads:install-stages <slug>` to load ACAS's stages.
class LeadPageController extends Controller
{
    public const SOURCES = ['Social media', 'Website', 'Referral', 'Walk-in', 'Campaign', 'Phone call', 'Other'];

    public const CATEGORIES = ['Individual', 'Corporate', 'SME', 'Institutional', 'Residential', 'Office', 'Shop', 'Farmer'];

    public const ACTIVITY_TYPES = ['call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting', 'enquiry' => 'Customer enquiry',
        'complaint' => 'Complaint', 'note' => 'Note'];

    public function index(Request $request, Company $company)
    {
        $view = $request->query('view', 'open');
        $today = now()->toDateString();

        $base = Deal::where('company_id', $company->id)
            ->when(Access::ownOnly(), fn ($q) => $q->where('owner_id', auth()->id()));

        $deals = (clone $base)
            ->when($view === 'open', fn ($q) => $q->where('status', 'open'))
            ->when($view === 'today', fn ($q) => $q->where('status', 'open')->whereDate('follow_up_date', $today))
            ->when($view === 'overdue', fn ($q) => $q->where('status', 'open')->whereDate('follow_up_date', '<', $today))
            ->when($view === 'won', fn ($q) => $q->where('status', 'won'))
            ->when($view === 'lost', fn ($q) => $q->where('status', 'lost'))
            ->when($request->query('owner'), fn ($q, $o) => $q->where('owner_id', $o))
            ->when($request->query('stage'), fn ($q, $s) => $q->where('pipeline_stage_id', $s))
            ->with(['contact', 'stage', 'owner'])
            ->orderByRaw('follow_up_date is null')->orderBy('follow_up_date')
            ->limit(1000)->get();

        $monthStart = now()->startOfMonth();
        $monthDeals = (clone $base)->where('created_at', '>=', $monthStart)->with('contact')->get();
        $won = (clone $base)->where('status', 'won')->where('closed_at', '>=', $monthStart)->count();
        $lost = (clone $base)->where('status', 'lost')->where('closed_at', '>=', $monthStart)->count();

        $bySource = $monthDeals->groupBy(fn ($d) => $d->contact?->lead_source ?: 'Not recorded')
            ->map(fn ($g) => ['leads' => $g->count(), 'won' => $g->where('status', 'won')->count()]);

        return view('company.leads.index', [
            'company' => $company,
            'deals' => $deals,
            'view' => $view,
            'stages' => $this->stages($company),
            'counts' => [
                'open' => (clone $base)->where('status', 'open')->count(),
                'today' => (clone $base)->where('status', 'open')->whereDate('follow_up_date', $today)->count(),
                'overdue' => (clone $base)->where('status', 'open')->whereDate('follow_up_date', '<', $today)->count(),
                'won' => $won,
                'lost' => $lost,
                'rate' => ($won + $lost) > 0 ? round($won / ($won + $lost) * 100) : null,
            ],
            'bySource' => $bySource,
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name', 'type']),
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'sources' => self::SOURCES,
            'categories' => self::CATEGORIES,
            'activityTypes' => self::ACTIVITY_TYPES,
            'filters' => $request->only(['owner', 'stage']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreLeadRequest $request, Company $company)
    {
        $stages = $this->stages($company);
        abort_if($stages->isEmpty(), 422, 'No lead stages yet. Run: php artisan leads:install-stages '.$company->slug);

        $stageId = $request->validated('pipeline_stage_id') ?: $stages->first()->id;
        abort_unless($stages->contains('id', $stageId), 422, 'That stage does not belong to this company.');

        $ownerId = Access::ownOnly() ? auth()->id() : ($request->validated('owner_id') ?: auth()->id());
        $this->assertStaff($company, $ownerId);
        if ($cid = $request->validated('contact_id')) {
            abort_unless(Contact::where('id', $cid)->where('company_id', $company->id)->exists(), 422, 'Contact does not belong to this company.');
        }

        $deal = DB::transaction(function () use ($request, $company, $stageId, $ownerId) {
            if ($cid = $request->validated('contact_id')) {
                $contact = Contact::find($cid);
                // fill gaps only; never overwrite what is already recorded
                $contact->forceFill(array_filter([
                    'lead_source' => $contact->lead_source ?: $request->validated('lead_source'),
                    'customer_category' => $contact->customer_category ?: $request->validated('customer_category'),
                ]))->save();
            } else {
                $contact = Contact::create([
                    'company_id' => $company->id,
                    'type' => 'lead',
                    'name' => $request->validated('new_contact_name'),
                    'phone' => $request->validated('new_contact_phone'),
                    'email' => $request->validated('new_contact_email'),
                    'location' => $request->validated('new_contact_location'),
                    'assigned_to' => $ownerId,
                ]);
                $contact->forceFill([
                    'lead_source' => $request->validated('lead_source'),
                    'customer_category' => $request->validated('customer_category'),
                ])->save();
            }

            return Deal::create([
                'company_id' => $company->id,
                'contact_id' => $contact->id,
                'pipeline_stage_id' => $stageId,
                'title' => $request->validated('title') ?: 'Enquiry: '.$contact->name,
                'amount' => $request->validated('amount') ?? 0,
                'status' => 'open',
                'owner_id' => $ownerId,
                'next_action' => $request->validated('next_action'),
                'follow_up_date' => $request->validated('follow_up_date'),
                'notes' => $request->validated('notes'),
            ]);
        });

        return $this->back($company, "Lead \"{$deal->title}\" added.");
    }

    public function update(Request $request, Company $company, Deal $deal)
    {
        $this->own($company, $deal);

        $data = $request->validate([
            'pipeline_stage_id' => ['required', 'exists:pipeline_stages,id'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'follow_up_date' => ['nullable', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lost_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $stage = $this->stages($company)->firstWhere('id', $data['pipeline_stage_id']);
        abort_unless($stage, 422, 'That stage does not belong to this company.');
        if (! empty($data['owner_id']) && ! Access::ownOnly()) {
            $this->assertStaff($company, $data['owner_id']);
        } else {
            unset($data['owner_id']); // a limited role cannot reassign
        }

        $status = $this->statusFor($stage->name);

        if ($status === 'lost' && empty($data['lost_reason'])) {
            throw ValidationException::withMessages(['lost_reason' => 'Give a reason when a lead is lost.']);
        }
        if ($status === 'open' && (empty($data['next_action']) || empty($data['follow_up_date']))) {
            throw ValidationException::withMessages(['next_action' => 'An open lead needs a next action and a follow-up date.']);
        }

        DB::transaction(function () use ($deal, $data, $status) {
            $deal->fill(collect($data)->except('lost_reason')->all());
            $deal->status = $status;
            $deal->lost_reason = $status === 'lost' ? $data['lost_reason'] : null;
            $deal->closed_at = $status === 'open' ? null : ($deal->closed_at ?? now());
            if ($status !== 'open') {
                $deal->follow_up_date = null;
                $deal->next_action = null;
            }
            $deal->save();

            if ($status === 'won' && $deal->contact && $deal->contact->type === 'lead') {
                $deal->contact->forceFill(['type' => 'customer'])->save();
            }
        });

        return $this->back($company, "Lead \"{$deal->title}\" updated.");
    }

    public function activity(Request $request, Company $company, Deal $deal)
    {
        $this->own($company, $deal);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::ACTIVITY_TYPES))],
            'description' => ['required', 'string', 'max:2000'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'follow_up_date' => ['nullable', 'date'],
        ]);

        // Activity's fillable list isn't known here, so set the columns directly.
        (new Activity)->forceFill([
            'company_id' => $company->id,
            'subject_type' => Deal::class,
            'subject_id' => $deal->id,
            'type' => $data['type'],
            'description' => $data['description'],
            'user_id' => auth()->id(),
            'occurred_at' => now(),
        ])->save();

        if ($deal->status === 'open' && ! empty($data['follow_up_date'])) {
            $deal->forceFill([
                'next_action' => $data['next_action'] ?: $deal->next_action,
                'follow_up_date' => $data['follow_up_date'],
            ])->save();
        }

        return $this->back($company, 'Activity logged.');
    }

    // ---- helpers ----------------------------------------------------------

    // Stages of the company's default pipeline first, then any others.
    private function stages(Company $company)
    {
        $pipelines = Pipeline::where('company_id', $company->id)->orderByDesc('is_default')->with('stages')->get();

        return $pipelines->flatMap(fn ($p) => $p->stages->each(fn ($s) => $s->setAttribute('pipeline_name', $p->name)))->values();
    }

    private function statusFor(string $stageName): string
    {
        return match (true) {
            (bool) preg_match('/^(won|order confirmed)/i', $stageName) => 'won',
            (bool) preg_match('/^lost/i', $stageName) => 'lost',
            default => 'open',
        };
    }

    private function own(Company $company, Deal $deal): void
    {
        abort_unless($deal->company_id === $company->id, 404);
        abort_if(Access::ownOnly() && $deal->owner_id !== auth()->id(), 404);
    }

    private function assertStaff(Company $company, ?string $userId): void
    {
        abort_unless(
            ! $userId || User::where('id', $userId)->where('company_id', $company->id)->exists(),
            422,
            'That staff member does not belong to this company.'
        );
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.leads.index', ['company' => $company->slug])->with('status', $message);
    }
}
