<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ClientVehicle extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['active' => 'Active', 'in_service' => 'In workshop', 'leased' => 'Leased out', 'sold' => 'Sold', 'retired' => 'Retired'];
    public const OWNERSHIP = ['client' => 'Client-owned (managed)', 'company' => 'Company-owned'];

    protected $fillable = [
        'company_id', 'contact_id', 'ownership', 'make', 'model', 'year', 'registration_number', 'vin', 'colour',
        'odometer', 'status', 'next_service_due', 'insurance_expiry', 'roadworthiness_expiry', 'notes',
    ];

    protected $casts = ['next_service_due' => 'date', 'insurance_expiry' => 'date', 'roadworthiness_expiry' => 'date'];

    public function owner() { return $this->belongsTo(Contact::class, 'contact_id'); }
    public function jobs() { return $this->hasMany(ServiceJob::class, 'client_vehicle_id'); }
    public function leases() { return $this->hasMany(FleetLease::class); }

    public function label(): string
    {
        return trim("{$this->make} {$this->model}".($this->registration_number ? " · {$this->registration_number}" : ''));
    }

    // dates due within 30 days (or already past)
    public function alerts(): array
    {
        $out = [];
        foreach (['next_service_due' => 'Service', 'insurance_expiry' => 'Insurance', 'roadworthiness_expiry' => 'Roadworthiness'] as $f => $l) {
            if ($this->{$f} && $this->{$f}->lte(today()->addDays(30))) {
                $out[] = $l.($this->{$f}->lt(today()) ? ' overdue ' : ' due ').$this->{$f}->format('d M');
            }
        }

        return $out;
    }
}
