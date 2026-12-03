<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class SourcingQuote extends Model
{
    use HasUlids;

    protected $fillable = ['sourcing_request_id', 'supplier_contact_id', 'currency', 'unit_price', 'exchange_rate', 'lead_time_days', 'origin_country', 'valid_until', 'notes'];

    protected $casts = ['unit_price' => 'decimal:2', 'exchange_rate' => 'decimal:6', 'valid_until' => 'date'];

    public function supplier() { return $this->belongsTo(Contact::class, 'supplier_contact_id'); }
    public function request() { return $this->belongsTo(SourcingRequest::class, 'sourcing_request_id'); }

    // price per unit in naira
    public function unitPriceNgn(): float
    {
        return round((float) $this->unit_price * (float) $this->exchange_rate, 2);
    }
}
