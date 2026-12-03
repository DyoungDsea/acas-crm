<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// "Urgent tickets are resolved within 4 hours", per company and priority.
// New service jobs without a target date get one from this table.
class ServiceTargetRule extends Model
{
    use BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'priority', 'hours'];
}
