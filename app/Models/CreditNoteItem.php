<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreditNoteItem extends Model
{
    protected $fillable = ['credit_note_id', 'order_item_id', 'quantity', 'unit_price', 'amount', 'restocked'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'restocked' => 'boolean'];

    public function note() { return $this->belongsTo(CreditNote::class, 'credit_note_id'); }
    public function orderItem() { return $this->belongsTo(OrderItem::class); }
}
