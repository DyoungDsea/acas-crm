<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PurchaseCost extends Model
{
    use HasUlids;

    protected $fillable = ['purchase_order_id', 'cost_type', 'party_contact_id', 'amount_ngn', 'incurred_on', 'note'];

    protected $casts = ['amount_ngn' => 'decimal:2', 'incurred_on' => 'date'];

    public function party() { return $this->belongsTo(Contact::class, 'party_contact_id'); }
}
