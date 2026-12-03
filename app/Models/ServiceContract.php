<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// A recurring or fixed-term service that is invoiced on a schedule.
// App\Support\ContractBilling turns each due period into an ordinary Order.
class ServiceContract extends Model
{
    use BelongsToCompany, HasUlids;

    public const FREQUENCIES = [
        'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly',
        'biannual' => 'Every 6 months', 'yearly' => 'Yearly',
    ];

    public const TYPES = ['recurring' => 'Recurring service', 'contract' => 'Fixed-term contract'];
    public const STATUSES = ['active' => 'Active', 'paused' => 'Paused', 'ended' => 'Ended'];

    protected $fillable = [
        'company_id', 'contact_id', 'product_id', 'title', 'contract_type', 'amount', 'frequency', 'start_date',
        'end_date', 'next_billing_date', 'last_billed_at', 'billed_count', 'due_days', 'auto_bill', 'status',
        'notes', 'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'next_billing_date' => 'date',
        'last_billed_at' => 'datetime',
        'auto_bill' => 'boolean',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function invoices()
    {
        return $this->hasMany(ServiceContractInvoice::class);
    }

    // The date one period after $from.
    public function advance(Carbon $from): Carbon
    {
        $d = $from->copy();

        return match ($this->frequency) {
            'weekly' => $d->addWeek(),
            'quarterly' => $d->addMonthsNoOverflow(3),
            'biannual' => $d->addMonthsNoOverflow(6),
            'yearly' => $d->addYearNoOverflow(),
            default => $d->addMonthNoOverflow(),
        };
    }

    public function isDue(?Carbon $asOf = null): bool
    {
        $asOf = $asOf ?? today();

        return $this->status === 'active' && $this->next_billing_date && $this->next_billing_date->lte($asOf);
    }
}
