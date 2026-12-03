<?php

namespace App\Models\Concerns;

use App\Models\OrderInstalment;
use Illuminate\Support\Collection;

// Add `use HasInstalments;` to the Order model (see WIRING-instalments.md).
trait HasInstalments
{
    public function instalments()
    {
        return $this->hasMany(OrderInstalment::class)->orderBy('sequence');
    }

    // Instalments with how much of each is covered by the order's live
    // payments. Money is applied to the earliest instalment first. A voided
    // receipt is not counted by amountPaid(), so the instalment reopens.
    // Each row: instalment, paid, outstanding, state (paid|part|unpaid), late.
    public function instalmentRows(?float $paid = null): Collection
    {
        $left = round($paid ?? $this->amountPaid(), 2);
        $today = now()->startOfDay();
        $void = $this->status === 'void';

        return $this->instalments->map(function (OrderInstalment $i) use (&$left, $today, $void) {
            $alloc = round(min($left, (float) $i->amount), 2);
            $left = round($left - $alloc, 2);
            $out = round((float) $i->amount - $alloc, 2);

            return (object) [
                'instalment' => $i,
                'paid' => $alloc,
                'outstanding' => $out,
                'state' => $out <= 0 ? 'paid' : ($alloc > 0 ? 'part' : 'unpaid'),
                'late' => ! $void && $out > 0 && $i->due_date->lt($today),
            ];
        });
    }

    public function hasLateInstalment(): bool
    {
        return $this->instalments->isNotEmpty() && $this->instalmentRows()->contains('late', true);
    }
}
