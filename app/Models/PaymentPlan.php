<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PaymentPlan extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'name', 'deposit_percent', 'instalments', 'interval_months', 'is_active'];

    protected $casts = ['deposit_percent' => 'decimal:2', 'is_active' => 'boolean'];
}
