<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\User;
use App\Support\Access;
use App\Support\ReminderData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

// Emails each staff member a short list of what they need to chase today.
// Needs real mail settings in .env (MAIL_MAILER is "log" by default, which only writes to the log).
class SendReminderDigest extends Command
{
    protected $signature = 'reminders:digest {--dry : Print instead of sending}';
    protected $description = 'Email staff their late payments and due follow-ups for today';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::withoutGlobalScopes()->get() as $company) {
            $users = User::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('email')
                ->where(fn ($q) => $q->where('is_super_admin', false)->orWhereNull('is_super_admin'))->get();

            foreach ($users as $u) {
                if (! $u->can('orders.view')) {
                    continue;
                }
                $own = Access::ownOnly($u) ? $u->id : null;
                $pay = ReminderData::payments($company->id, $own)->where('state', 'late');
                $fu = ReminderData::followUps($company->id, $own);
                if ($pay->isEmpty() && $fu->isEmpty()) {
                    continue;
                }

                $lines = ["Good morning {$u->name},", '', "Here is what needs your attention at {$company->name} today.", ''];
                if ($pay->isNotEmpty()) {
                    $lines[] = 'LATE PAYMENTS ('.$pay->count().', '.number_format($pay->sum('balance'), 2).' outstanding)';
                    foreach ($pay->take(15) as $r) {
                        $lines[] = "- {$r['order']->order_number} · ".($r['order']->contact->name ?? '').' · '.number_format($r['balance'], 2)." · {$r['days_late']} day(s) late";
                    }
                    $lines[] = '';
                }
                if ($fu->isNotEmpty()) {
                    $lines[] = 'FOLLOW-UPS DUE ('.$fu->count().')';
                    foreach ($fu->take(15) as $d) {
                        $lines[] = "- {$d->title} · ".($d->contact->name ?? '').' · '.$d->follow_up_date->format('d M').($d->next_action ? " · {$d->next_action}" : '');
                    }
                    $lines[] = '';
                }
                $lines[] = 'Open the Reminders page in the CRM for the full list.';
                $body = implode("\n", $lines);

                if ($this->option('dry')) {
                    $this->line("--- {$u->email}\n{$body}\n");
                } else {
                    Mail::raw($body, fn ($m) => $m->to($u->email)->subject("Today's reminders · {$company->name}"));
                }
                $sent++;
            }
        }

        $this->info(($this->option('dry') ? 'Would send ' : 'Sent ').$sent.' digest(s).');

        return self::SUCCESS;
    }
}
