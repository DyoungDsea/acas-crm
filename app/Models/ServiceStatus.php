<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ServiceStatus extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'name', 'sort_order', 'is_closed', 'is_active'];

    protected $casts = ['is_closed' => 'boolean', 'is_active' => 'boolean'];
}
