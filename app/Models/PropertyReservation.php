<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// A unit is held for a buyer. provisional = 48 h hold, no payment.
// confirmed = fee/deposit paid, held until it is sold or cancelled.
class PropertyReservation extends Model
{
    use BelongsToCompany, HasUlids;

    public const HOLD_HOURS = 48;

    protected $fillable = [
        'company_id', 'property_unit_id', 'contact_id', 'agent_id', 'status', 'reserved_at', 'expires_at',
        'fee_amount', 'fee_method', 'fee_reference', 'confirmed_at', 'extensions', 'extension_note',
        'extended_by', 'cancel_reason', 'order_id', 'notes', 'created_by',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'fee_amount' => 'decimal:2',
    ];

    public function unit()
    {
        return $this->belongsTo(PropertyUnit::class, 'property_unit_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function isHolding(): bool
    {
        return in_array($this->status, ['provisional', 'confirmed'], true);
    }

    // Provisional holds that ran out go to "expired" and their unit goes
    // back on sale. Called whenever a Homes page loads, so no scheduler
    // is needed (a scheduled call is also fine).
    public static function releaseExpired(string $companyId): int
    {
        $lapsed = static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'provisional')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        foreach ($lapsed as $r) {
            $r->update(['status' => 'expired']);
            PropertyUnit::where('id', $r->property_unit_id)->where('sale_status', 'reserved')->update(['sale_status' => 'available']);
        }

        return $lapsed->count();
    }
}
