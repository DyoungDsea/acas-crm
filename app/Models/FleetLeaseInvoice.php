<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetLeaseInvoice extends Model
{
    protected $fillable = ['fleet_lease_id', 'order_id', 'period_start', 'period_end'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date'];

    public function lease() { return $this->belongsTo(FleetLease::class, 'fleet_lease_id'); }
    public function order() { return $this->belongsTo(Order::class); }
}
