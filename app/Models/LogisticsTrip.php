<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class LogisticsTrip extends Model
{
    use BelongsToCompany, HasUlids;

    public const MODELS = [
        'distance' => 'By distance (₦ per km)',
        'weight' => 'By weight (₦ per kg)',
        'fixed' => 'Fixed trip price',
        'contract' => 'Contract rate',
    ];
    public const STATUSES = ['planned' => 'Planned', 'in_transit' => 'In transit', 'delivered' => 'Delivered', 'invoiced' => 'Invoiced', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'company_id', 'trip_number', 'contact_id', 'client_vehicle_id', 'driver_id', 'trip_date', 'origin', 'destination', 'cargo',
        'pricing_model', 'distance_km', 'weight_kg', 'rate', 'contract_ref', 'amount', 'status', 'order_id', 'notes', 'created_by',
    ];

    protected $casts = ['trip_date' => 'date', 'distance_km' => 'decimal:2', 'weight_kg' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2'];

    public function contact() { return $this->belongsTo(Contact::class); }
    public function vehicle() { return $this->belongsTo(ClientVehicle::class, 'client_vehicle_id'); }
    public function driver() { return $this->belongsTo(User::class, 'driver_id'); }
    public function order() { return $this->belongsTo(Order::class); }

    public static function price(string $model, float $rate, ?float $km, ?float $kg): float
    {
        return round(match ($model) {
            'distance' => $rate * (float) $km,
            'weight' => $rate * (float) $kg,
            default => $rate,
        }, 2);
    }
}
