<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Order;
use App\Models\User;
use App\Support\Access;
use App\Support\CustomerTimeline;
use Illuminate\Http\Request;

// Your working ContactPageController plus show(): the customer
// profile page (orders, payments, outstanding balance, deliveries).
class ContactPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $showTrashed = $request->boolean('trashed');

        $contacts = ($showTrashed ? Contact::onlyTrashed() : Contact::query())
            ->where('company_id', $company->id)
            ->when(Access::ownOnly(), fn ($q) => $q->where('assigned_to', auth()->id()))
            ->with('assignedUser')
            ->orderBy('name')
            ->get();

        return view('company.contacts.index', [
            'company' => $company,
            'contacts' => $contacts,
            'showTrashed' => $showTrashed,
            'staff' => User::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function show(Company $company, Contact $contact)
    {
        abort_unless($contact->company_id === $company->id, 404);
        abort_if(Access::ownOnly() && $contact->assigned_to !== auth()->id(), 404);

        $orders = Order::where('company_id', $company->id)
            ->where('contact_id', $contact->id)
            ->with(['items', 'delivery', 'payments.receipt'])
            ->latest()
            ->get();

        $live = $orders->where('status', '!=', 'void');

        return view('company.contacts.show', [
            'company' => $company,
            'contact' => $contact,
            'orders' => $orders,
            'totalBilled' => (float) $live->sum('total_amount'),
            'totalPaid' => (float) $live->sum(fn ($o) => $o->amountPaid()),
            'totalOutstanding' => (float) $live->sum(fn ($o) => max(0, $o->balanceDue())),
            'timeline' => CustomerTimeline::for($contact),
            'documents' => Document::where('documentable_type', Contact::class)->where('documentable_id', $contact->id)->with('uploader')->latest()->get(),
            'docCategories' => Document::CATEGORIES,
            'activityTypes' => LeadPageController::ACTIVITY_TYPES,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreContactRequest $request, Company $company)
    {
        $contact = Contact::create([
            ...$request->validated(),
            'company_id' => $company->id,
            // a limited role's own customers stay theirs
            ...(Access::ownOnly() ? ['assigned_to' => auth()->id()] : []),
        ]);

        return redirect()->route('company.contacts.index', ['company' => $company->slug])->with('status', "{$contact->name} added.");
    }

    public function update(StoreContactRequest $request, Company $company, Contact $contact)
    {
        abort_unless($contact->company_id === $company->id, 404);

        $contact->update($request->validated());

        return redirect()->route('company.contacts.index', ['company' => $company->slug])->with('status', "{$contact->name} updated.");
    }

    public function destroy(Company $company, Contact $contact)
    {
        abort_unless($contact->company_id === $company->id, 404);

        $contact->delete();

        return redirect()->route('company.contacts.index', ['company' => $company->slug])->with('status', "{$contact->name} deleted.");
    }

    public function restore(Company $company, Contact $contact)
    {
        abort_unless($contact->company_id === $company->id, 404);

        $contact->restore();

        return redirect()->route('company.contacts.index', ['company' => $company->slug, 'trashed' => 1])
            ->with('status', "{$contact->name} restored.");
    }
}
