<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class FarmPerformanceRecord extends Model
{
    use BelongsToCompany, HasUlids;

    public const METRICS = ['yield' => 'Yield / harvest', 'revenue' => 'Revenue (₦)', 'mortality' => 'Mortality', 'weight' => 'Weight', 'other' => 'Other'];

    protected $fillable = ['company_id', 'client_site_id', 'metric', 'subject', 'value', 'unit', 'recorded_on', 'note', 'created_by'];

    protected $casts = ['value' => 'decimal:2', 'recorded_on' => 'date'];

    public function site() { return $this->belongsTo(ClientSite::class, 'client_site_id'); }
}
