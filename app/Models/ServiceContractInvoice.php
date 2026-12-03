<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ServiceContractInvoice extends Model
{
    use HasUlids;

    protected $fillable = ['service_contract_id', 'order_id', 'period_start', 'period_end'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date'];

    public function contract()
    {
        return $this->belongsTo(ServiceContract::class, 'service_contract_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
