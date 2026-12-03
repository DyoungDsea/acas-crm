<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    public const LABELS = [
        'draft' => 'Draft',
        'pending_approval' => 'Awaiting approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'sent' => 'Sent to customer',
        'accepted' => 'Accepted',
        'declined' => 'Declined by customer',
        'converted' => 'Converted to order',
    ];

    protected $fillable = [
        'company_id', 'contact_id', 'quotation_number', 'title', 'status', 'valid_until', 'subtotal',
        'discount_amount', 'tax_rate', 'tax_amount', 'total_amount', 'notes', 'needs_approval',
        'approval_note', 'submitted_at', 'approved_at', 'approved_by', 'created_by', 'assigned_to', 'order_id',
    ];

    protected $casts = [
        'valid_until' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'needs_approval' => 'boolean',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function items()
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    // Past its validity date and not yet turned into an order. Worked
    // out on demand so it can never go stale.
    public function isExpired(): bool
    {
        return $this->valid_until !== null
            && $this->valid_until->lt(now()->startOfDay())
            && $this->status !== 'converted';
    }

    public function statusLabel(): string
    {
        return $this->isExpired() && ! in_array($this->status, ['declined', 'rejected'], true)
            ? 'Expired'
            : (self::LABELS[$this->status] ?? $this->status);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }
}
