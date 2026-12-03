<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ServiceJob extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    protected $fillable = [
        'company_id', 'job_number', 'contact_id', 'service_category_id', 'service_status_id', 'client_site_id',
        'title', 'description', 'reference', 'location', 'priority', 'scheduled_date', 'target_date',
        'completed_at', 'completion_notes', 'is_chargeable', 'charge_amount', 'order_id', 'quotation_id',
        'assigned_to', 'created_by', 'client_vehicle_id', 'odometer',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'target_date' => 'date',
        'completed_at' => 'datetime',
        'target_at' => 'datetime',
        'is_chargeable' => 'boolean',
        'charge_amount' => 'decimal:2',
    ];

    public function contact() { return $this->belongsTo(Contact::class); }
    public function category() { return $this->belongsTo(ServiceCategory::class, 'service_category_id'); }
    public function status() { return $this->belongsTo(ServiceStatus::class, 'service_status_id'); }
    public function site() { return $this->belongsTo(ClientSite::class, 'client_site_id'); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function order() { return $this->belongsTo(Order::class); }
    public function vehicle() { return $this->belongsTo(ClientVehicle::class, 'client_vehicle_id'); }
    public function lines() { return $this->hasMany(ServiceJobLine::class); }

    public function isClosed(): bool
    {
        return (bool) $this->status?->is_closed;
    }

    // Past its target date and still open.
    public function isOverdue(): bool
    {
        return ! $this->isClosed() && $this->target_date && $this->target_date->lt(now()->startOfDay());
    }
}
