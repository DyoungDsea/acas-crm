<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutreachService extends Model
{
    protected $fillable = ['outreach_beneficiary_id', 'product_id', 'quantity', 'given_on', 'recorded_by'];

    protected $casts = ['quantity' => 'decimal:2', 'given_on' => 'date'];

    public function beneficiary()
    {
        return $this->belongsTo(OutreachBeneficiary::class, 'outreach_beneficiary_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
