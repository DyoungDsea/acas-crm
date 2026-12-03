<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    public const DEFAULT_CATEGORIES = [
        'Salaries and wages', 'Rent', 'Utilities', 'Fuel and transport', 'Supplies and materials',
        'Repairs and maintenance', 'Marketing', 'Professional fees', 'Taxes and levies', 'Other',
    ];

    public const METHODS = ['cash' => 'Cash', 'transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'card' => 'Card', 'other' => 'Other'];

    protected $fillable = [
        'company_id', 'expense_date', 'category', 'description', 'amount', 'payment_method', 'reference',
        'payee_contact_id', 'order_id', 'created_by', 'voided_at', 'voided_by', 'void_reason',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    public function payee()
    {
        return $this->belongsTo(Contact::class, 'payee_contact_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    // Expenses that count toward profit.
    public function scopeActive($query)
    {
        return $query->whereNull('voided_at');
    }
}
