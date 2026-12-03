<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// REPLACES the original Deal model. If your copy has anything extra,
// merge it in; the additions are the follow-up fields and helpers.
class Deal extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = [
        'company_id', 'contact_id', 'pipeline_stage_id', 'title', 'amount', 'status', 'owner_id',
        'next_action', 'follow_up_date', 'notes', 'lost_reason', 'closed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'follow_up_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function stage()
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function activities()
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    // Open lead whose follow-up date has passed.
    public function isOverdue(): bool
    {
        return $this->status === 'open'
            && $this->follow_up_date !== null
            && $this->follow_up_date->lt(now()->startOfDay());
    }

    public function isDueToday(): bool
    {
        return $this->status === 'open' && $this->follow_up_date?->isToday() === true;
    }
}
