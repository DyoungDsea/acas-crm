<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class AgentCommission extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'company_id', 'order_id', 'agent_id', 'property_unit_id', 'rate_percent', 'base_amount', 'amount',
        'status', 'approved_by', 'approved_at', 'paid_at', 'notes',
    ];

    protected $casts = [
        'rate_percent' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function unit()
    {
        return $this->belongsTo(PropertyUnit::class, 'property_unit_id');
    }
}
