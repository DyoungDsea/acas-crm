<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessingOutput extends Model
{
    protected $fillable = ['processing_run_id', 'product_id', 'quantity', 'kind', 'unit_cost'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_cost' => 'decimal:2'];

    public function run() { return $this->belongsTo(ProcessingRun::class, 'processing_run_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
