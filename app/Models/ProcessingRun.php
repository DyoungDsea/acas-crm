<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ProcessingRun extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'run_number', 'input_product_id', 'input_quantity', 'input_cost', 'processing_cost', 'run_date', 'notes', 'created_by'];

    protected $casts = ['input_quantity' => 'decimal:2', 'input_cost' => 'decimal:2', 'processing_cost' => 'decimal:2', 'run_date' => 'date'];

    public function input() { return $this->belongsTo(Product::class, 'input_product_id'); }
    public function outputs() { return $this->hasMany(ProcessingOutput::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public function totalCost(): float
    {
        return round((float) $this->input_cost + (float) $this->processing_cost, 2);
    }
}
