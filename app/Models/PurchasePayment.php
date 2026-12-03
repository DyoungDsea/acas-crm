<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PurchasePayment extends Model
{
    use HasUlids;

    protected $fillable = ['purchase_order_id', 'amount', 'exchange_rate', 'amount_ngn', 'method', 'reference', 'paid_on', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'exchange_rate' => 'decimal:6', 'amount_ngn' => 'decimal:2', 'paid_on' => 'date'];
}
