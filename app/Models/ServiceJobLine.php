<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceJobLine extends Model
{
    protected $fillable = ['service_job_id', 'kind', 'product_id', 'description', 'quantity', 'unit_price'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2'];

    public function job() { return $this->belongsTo(ServiceJob::class, 'service_job_id'); }
    public function product() { return $this->belongsTo(Product::class); }

    public function total(): float
    {
        return round((float) $this->quantity * (float) $this->unit_price, 2);
    }
}
