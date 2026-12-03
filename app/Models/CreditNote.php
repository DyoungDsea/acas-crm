<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class CreditNote extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'order_id', 'credit_number', 'credit_date', 'reason', 'total_amount', 'refund_amount', 'refund_method', 'refund_reference', 'created_by'];

    protected $casts = ['credit_date' => 'date', 'total_amount' => 'decimal:2', 'refund_amount' => 'decimal:2'];

    public function order() { return $this->belongsTo(Order::class); }
    public function items() { return $this->hasMany(CreditNoteItem::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
