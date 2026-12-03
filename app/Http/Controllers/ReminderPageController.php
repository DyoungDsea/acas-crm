<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Order;
use App\Models\PaymentReminder;
use App\Support\Access;
use App\Support\ReminderData;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// One place for what needs chasing: late payments, due follow-ups, contracts to bill, vehicle dates, late jobs.
class ReminderPageController extends Controller
{
    public function index(Company $company)
    {
        $own = Access::ownOnly() ? auth()->id() : null;

        return view('company.reminders.index', [
            'company' => $company,
            'payments' => ReminderData::payments($company->id, $own),
            'followUps' => ReminderData::followUps($company->id, $own),
            'contracts' => ReminderData::contracts($company->id),
            'vehicles' => ReminderData::vehicles($company->id),
            'jobs' => ReminderData::jobs($company->id, $own),
            'channels' => PaymentReminder::CHANNELS,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function log(Request $request, Company $company, string $order)
    {
        $o = Order::where('company_id', $company->id)->whereKey($order)->firstOrFail();
        abort_if(Access::ownOnly() && $o->created_by !== auth()->id(), 404);

        $d = $request->validate([
            'channel' => ['required', Rule::in(array_keys(PaymentReminder::CHANNELS))],
            'message' => ['nullable', 'string', 'max:2000'],
            'promised_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        PaymentReminder::create($d + ['company_id' => $company->id, 'order_id' => $o->id, 'created_by' => auth()->id()]);

        return back()->with('status', "Reminder logged for {$o->order_number}.");
    }
}
