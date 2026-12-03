<?php

namespace App\Support;

use App\Models\PaymentPlan;
use Carbon\Carbon;

// Turns a payment plan into dated rows. Amounts are in kobo-safe
// arithmetic (rounded to 2 places) and the last row absorbs any rounding
// so the schedule always adds up to the order total exactly.
class InstalmentPlanner
{
    public static function generate(float $total, PaymentPlan $plan, Carbon $start): array
    {
        $total = round($total, 2);
        $rows = [];

        $deposit = round($total * (float) $plan->deposit_percent / 100, 2);
        if ($deposit > 0) {
            $rows[] = ['label' => 'Deposit', 'due_date' => $start->toDateString(), 'amount' => $deposit];
        }

        $rest = round($total - $deposit, 2);
        $n = max(1, (int) $plan->instalments);
        $each = round($rest / $n, 2);

        for ($k = 1; $k <= $n; $k++) {
            $amount = $k === $n ? round($rest - $each * ($n - 1), 2) : $each;
            $rows[] = [
                'label' => "Instalment {$k}",
                'due_date' => $start->copy()->addMonthsNoOverflow($k * max(1, (int) $plan->interval_months))->toDateString(),
                'amount' => $amount,
            ];
        }

        return $rows;
    }
}
