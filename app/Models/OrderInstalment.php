<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class OrderInstalment extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'order_id', 'sequence', 'label', 'due_date', 'amount'];

    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
