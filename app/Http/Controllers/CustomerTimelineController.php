<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Log a call, email, meeting, enquiry, complaint or note against a customer.
class CustomerTimelineController extends Controller
{
    public function store(Request $request, Company $company, Contact $contact)
    {
        abort_unless($contact->company_id === $company->id, 404);
        abort_if(Access::ownOnly() && $contact->assigned_to !== auth()->id(), 404);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LeadPageController::ACTIVITY_TYPES))],
            'description' => ['required', 'string', 'max:2000'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        (new Activity)->forceFill([
            'company_id' => $company->id,
            'subject_type' => Contact::class,
            'subject_id' => $contact->id,
            'type' => $data['type'],
            'description' => $data['description'],
            'user_id' => auth()->id(),
            'occurred_at' => $data['occurred_at'] ?? now(),
        ])->save();

        return back()->with('status', 'Logged.');
    }
}
