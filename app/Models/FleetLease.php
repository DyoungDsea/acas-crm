<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class FleetLease extends Model
{
    use BelongsToCompany, HasUlids;

    public const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    protected $fillable = [
        'company_id', 'client_vehicle_id', 'contact_id', 'start_date', 'end_date', 'rate_amount', 'frequency', 'deposit',
        'next_billing_date', 'billed_count', 'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date', 'end_date' => 'date', 'next_billing_date' => 'date',
        'rate_amount' => 'decimal:2', 'deposit' => 'decimal:2',
    ];

    public function vehicle() { return $this->belongsTo(ClientVehicle::class, 'client_vehicle_id'); }
    public function contact() { return $this->belongsTo(Contact::class); }
    public function invoices() { return $this->hasMany(FleetLeaseInvoice::class); }

    public function advance(\Carbon\CarbonInterface $from): \Carbon\CarbonInterface
    {
        return match ($this->frequency) {
            'daily' => $from->copy()->addDay(),
            'weekly' => $from->copy()->addWeek(),
            default => $from->copy()->addMonthNoOverflow(),
        };
    }
}
