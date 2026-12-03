<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasInstalments;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use Audited, BelongsToCompany, HasUlids, HasInstalments;

    protected $fillable = [
        'company_id',
        'contact_id',
        'order_number',
        'total_amount',
        'discount_amount',
        'tax_amount',
        'quotation_id',
        'status',
        'due_date',
        'notes',
        'created_by',
        'rental_start_at',
        'rental_end_at',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'due_date' => 'date',
        'rental_start_at' => 'date',
        'rental_end_at' => 'date',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function delivery()
    {
        return $this->hasOne(Delivery::class);
    }

    /**
     * Payments that still count as money received. A payment whose
     * receipt has been voided was recorded in error (or returned), so
     * it no longer reduces what the customer owes. The payment row
     * itself is kept for the audit trail. A payment with no receipt at
     * all (e.g. one created through the API) counts as normal.
     */
    public function activePayments()
    {
        return $this->payments()->whereDoesntHave('receipt', fn($q) => $q->whereNotNull('voided_at'));
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class);
    }

    // Money received, less anything handed back through a credit note.
    public function amountPaid(): float
    {
        return round((float) $this->activePayments()->sum('amount') - (float) $this->creditNotes()->sum('refund_amount'), 2);
    }

    public function balanceDue(): float
    {
        return round((float) $this->total_amount - $this->amountPaid(), 2);
    }

    // Subtotal before discount and tax — what the lines add up to.
    // total = subtotal - discount + tax, so subtotal = total + discount - tax.
    public function subtotal(): float
    {
        return round((float) $this->total_amount + (float) $this->discount_amount - (float) $this->tax_amount, 2);
    }

    // Overdue = still owes money and the due date has passed. Worked
    // out on demand, never stored, so it can't go stale.
    
    public function isOverdue(): bool
    {
        if ($this->hasLateInstalment()) {
            return true;
        }
        return in_array($this->status, ['unpaid', 'partially_paid'], true)
            && $this->due_date !== null
            && $this->due_date->lt(now()->startOfDay());
    }

    /**
     * Recompute status from actual payments — call after any payment
     * is created or its receipt voided, so status never drifts from
     * reality. A cancelled (void) order stays cancelled.
     */
    public function refreshStatus(): void
    {
        if ($this->status === 'void') {
            return;
        }

        $paid = round($this->amountPaid(), 2);
        $total = round((float) $this->total_amount, 2);

        $this->status = match (true) {
            $paid <= 0 => 'unpaid',
            $paid < $total => 'partially_paid',
            default => 'paid',
        };

        $this->save();
    }
}
