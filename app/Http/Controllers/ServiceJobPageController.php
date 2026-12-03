<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreServiceJobRequest;
use App\Models\Activity;
use App\Models\ClientSite;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Order;
use App\Models\ServiceCategory;
use App\Models\ServiceJob;
use App\Models\ServiceStatus;
use App\Models\ServiceTargetRule;
use App\Models\User;
use App\Support\Access;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Service jobs: Pharmaceutical service requests, UFDB field services,
// T & T repair job cards, Helion installations and service tickets.
// Jobs are never deleted; a job that will not happen is moved to a
// closed status (e.g. Cancelled) with notes. Field officers see and
// update only jobs assigned to them or created by them.
class ServiceJobPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $view = $request->query('view', 'open');
        $today = now()->toDateString();

        $base = ServiceJob::where('company_id', $company->id)
            ->when(Access::ownOnly(), fn ($q) => $q->where(fn ($w) => $w->where('assigned_to', auth()->id())->orWhere('created_by', auth()->id())));

        $closedIds = ServiceStatus::where('company_id', $company->id)->where('is_closed', true)->pluck('id');

        $jobs = (clone $base)
            ->when($view === 'open', fn ($q) => $q->whereNotIn('service_status_id', $closedIds))
            ->when($view === 'overdue', fn ($q) => $q->whereNotIn('service_status_id', $closedIds)->whereDate('target_date', '<', $today))
            ->when($view === 'mine', fn ($q) => $q->whereNotIn('service_status_id', $closedIds)->where('assigned_to', auth()->id()))
            ->when($view === 'closed', fn ($q) => $q->whereIn('service_status_id', $closedIds))
            ->when($request->query('category'), fn ($q, $c) => $q->where('service_category_id', $c))
            ->when($request->query('assigned'), fn ($q, $a) => $q->where('assigned_to', $a))
            ->with(['contact', 'category', 'status', 'assignee', 'site'])
            ->orderByRaw('target_date is null')->orderBy('target_date')->latest()
            ->limit(1000)->get();

        $orders = Order::where('company_id', $company->id)->where('status', '!=', 'void')
            ->when(Access::ownOnly(), fn ($q) => $q->where('created_by', auth()->id()))
            ->with('contact:id,name')->latest()->limit(300)->get(['id', 'order_number', 'contact_id']);

        return view('company.service.index', [
            'company' => $company,
            'jobs' => $jobs,
            'view' => $view,
            'counts' => [
                'open' => (clone $base)->whereNotIn('service_status_id', $closedIds)->count(),
                'overdue' => (clone $base)->whereNotIn('service_status_id', $closedIds)->whereDate('target_date', '<', $today)->count(),
                'mine' => (clone $base)->whereNotIn('service_status_id', $closedIds)->where('assigned_to', auth()->id())->count(),
                'closed_month' => (clone $base)->whereIn('service_status_id', $closedIds)->where('completed_at', '>=', now()->startOfMonth())->count(),
            ],
            'categories' => ServiceCategory::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(),
            'statuses' => ServiceStatus::where('company_id', $company->id)->where('is_active', true)->orderBy('sort_order')->get(),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'sites' => ClientSite::where('company_id', $company->id)->orderBy('name')->get(['id', 'contact_id', 'name']),
            'orders' => $orders->map(fn ($o) => ['id' => $o->id, 'contact_id' => $o->contact_id, 'label' => $o->order_number.' · '.$o->contact?->name]),
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'priorities' => ServiceJob::PRIORITIES,
            'limited' => Access::ownOnly(),
            'filters' => $request->only(['category', 'assigned']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreServiceJobRequest $request, Company $company)
    {
        $data = $request->validated();
        $this->checkOwnership($company, $data);

        $status = ! empty($data['service_status_id'])
            ? ServiceStatus::where('company_id', $company->id)->findOrFail($data['service_status_id'])
            : ServiceStatus::where('company_id', $company->id)->where('is_active', true)->orderBy('sort_order')->first();
        abort_unless($status, 422, 'No service statuses yet. Run: php artisan service:install-defaults '.$company->slug);
        abort_if($status->is_closed, 422, 'A new job cannot start in a closed status.');

        $target = $this->defaultTarget($company, $data);

        $job = DB::transaction(function () use ($data, $company, $status, $target) {
            $job = new ServiceJob;
            $job->forceFill([
                ...collect($data)->except(['service_status_id', 'is_chargeable', 'charge_amount'])->all(),
                'company_id' => $company->id,
                'job_number' => DocumentNumber::serviceJob($company->name),
                'service_status_id' => $status->id,
                'is_chargeable' => ! empty($data['is_chargeable']),
                'charge_amount' => ! empty($data['is_chargeable']) ? $data['charge_amount'] : null,
                'created_by' => auth()->id(),
                ...$target,
                // a field officer's own jobs stay theirs
                'assigned_to' => Access::ownOnly() ? auth()->id() : ($data['assigned_to'] ?? null),
            ])->save();

            $this->log($company, $job, 'note', "Job created in status \"{$status->name}\".");

            return $job;
        });

        return $this->back($company, "Job {$job->job_number} created.");
    }

    public function update(Request $request, Company $company, ServiceJob $job)
    {
        abort_unless($job->company_id === $company->id, 404);
        abort_if(Access::ownOnly() && $job->assigned_to !== auth()->id() && $job->created_by !== auth()->id(), 404);

        $data = $request->validate([
            'service_status_id' => ['required', 'exists:service_statuses,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'priority' => ['nullable', 'in:'.implode(',', array_keys(ServiceJob::PRIORITIES))],
            'scheduled_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date'],
            'completion_notes' => ['nullable', 'string', 'max:3000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'is_chargeable' => ['nullable', 'boolean'],
            'charge_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $status = ServiceStatus::where('company_id', $company->id)->findOrFail($data['service_status_id']);
        if ($status->is_closed && empty($data['completion_notes']) && empty($job->completion_notes)) {
            throw ValidationException::withMessages(['completion_notes' => "Add completion notes before moving a job to \"{$status->name}\"."]);
        }
        if (! empty($data['assigned_to'])) {
            abort_unless(User::where('id', $data['assigned_to'])->where('company_id', $company->id)->exists(), 422, 'That staff member does not belong to this company.');
        }

        DB::transaction(function () use ($job, $data, $status, $company) {
            $oldStatus = $job->status?->name;
            $oldAssignee = $job->assigned_to;

            // A field officer can move status and add notes; planning fields are for managers.
            $planning = [];
            if (! Access::ownOnly()) {
                $planning = [
                    'assigned_to' => $data['assigned_to'] ?? null,
                    'priority' => $data['priority'] ?? $job->priority,
                    'scheduled_date' => $data['scheduled_date'] ?? null,
                    'target_date' => $data['target_date'] ?? null,
                    'is_chargeable' => ! empty($data['is_chargeable']),
                    'charge_amount' => ! empty($data['is_chargeable']) ? ($data['charge_amount'] ?? null) : null,
                ];
            }

            $job->forceFill($planning);
            $job->service_status_id = $status->id;
            if (! empty($data['completion_notes'])) {
                $job->completion_notes = $data['completion_notes'];
            }
            $job->completed_at = $status->is_closed ? ($job->completed_at ?? now()) : null;
            $job->save();

            if ($oldStatus !== $status->name) {
                $this->log($company, $job, 'note', "Status: {$oldStatus} → {$status->name}");
            }
            if (! Access::ownOnly() && $oldAssignee !== $job->assigned_to) {
                $this->log($company, $job, 'note', 'Assigned to '.($job->assignee?->name ?? 'nobody'));
            }
            if (! empty($data['note'])) {
                $this->log($company, $job, 'note', $data['note']);
            }
        });

        return $this->back($company, "Job {$job->job_number} updated.");
    }

    // A client's farm or site, added from the job form.
    public function storeSite(Request $request, Company $company)
    {
        $data = $request->validate([
            'contact_id' => ['required', 'exists:contacts,id'],
            'name' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'numeric', 'min:0'],
            'size_unit' => ['nullable', 'string', 'max:20'],
            'main_activity' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless(Contact::where('id', $data['contact_id'])->where('company_id', $company->id)->exists(), 404);

        $site = new ClientSite;
        $site->forceFill([...$data, 'company_id' => $company->id])->save();

        return $this->back($company, "Site \"{$site->name}\" added.");
    }

    // ---- helpers ----------------------------------------------------------

    // A job saved without a target date gets one from the company's target
    // times per priority (Ticket targets page), if any are set.
    private function defaultTarget(Company $company, array $data): array
    {
        if (! empty($data['target_date'])) {
            return [];
        }

        $hours = ServiceTargetRule::where('company_id', $company->id)->where('priority', $data['priority'] ?? 'normal')->value('hours');
        if (! $hours) {
            return [];
        }

        $at = now()->addHours((int) $hours);

        return ['target_at' => $at->toDateTimeString(), 'target_date' => $at->toDateString()];
    }

    private function checkOwnership(Company $company, array $data): void
    {
        $contact = Contact::where('id', $data['contact_id'])->where('company_id', $company->id)->first();
        abort_unless($contact, 422, 'Customer does not belong to this company.');
        abort_if(Access::ownOnly() && $contact->assigned_to !== auth()->id(), 422, 'That customer is not assigned to you.');
        abort_unless(ServiceCategory::where('id', $data['service_category_id'])->where('company_id', $company->id)->exists(), 422, 'Category does not belong to this company.');

        if (! empty($data['client_site_id'])) {
            abort_unless(ClientSite::where('id', $data['client_site_id'])->where('company_id', $company->id)->where('contact_id', $contact->id)->exists(), 422, 'Site does not belong to this customer.');
        }
        if (! empty($data['order_id'])) {
            abort_unless(Order::where('id', $data['order_id'])->where('company_id', $company->id)->where('contact_id', $contact->id)->exists(), 422, 'Order does not belong to this customer.');
        }
        if (! empty($data['assigned_to'])) {
            abort_unless(User::where('id', $data['assigned_to'])->where('company_id', $company->id)->exists(), 422, 'That staff member does not belong to this company.');
        }
    }

    private function log(Company $company, ServiceJob $job, string $type, string $text): void
    {
        (new Activity)->forceFill([
            'company_id' => $company->id,
            'subject_type' => ServiceJob::class,
            'subject_id' => $job->id,
            'type' => $type,
            'description' => $text,
            'user_id' => auth()->id(),
            'occurred_at' => now(),
        ])->save();
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.service.index', ['company' => $company->slug])->with('status', $message);
    }
}
