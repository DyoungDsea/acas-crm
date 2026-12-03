<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class JvAllocation extends Model
{
    use HasUlids;

    protected $fillable = ['jv_agreement_id', 'property_unit_id', 'party'];

    public function agreement()
    {
        return $this->belongsTo(JvAgreement::class, 'jv_agreement_id');
    }

    public function unit()
    {
        return $this->belongsTo(PropertyUnit::class, 'property_unit_id');
    }
}
