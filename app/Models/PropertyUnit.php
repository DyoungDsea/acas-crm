<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PropertyUnit extends Model
{
    use HasUlids;

    // sale_status values (see migration 000055)
    public const SALE_STATUSES = [
        'not_for_sale' => 'Not for sale',
        'available' => 'Available',
        'reserved' => 'Reserved',
        'sold' => 'Sold',
        'handed_over' => 'Handed over',
        'jv_developer' => 'JV developer share',
        'withdrawn' => 'Withdrawn',
    ];

    public const CATEGORIES = [
        'land_sale' => 'Land sale',
        'land_development' => 'Land development',
        'building_sale' => 'Building sale',
        'property_management' => 'Property management',
    ];

    protected $fillable = [
        'property_id', 'unit_label', 'rent_amount', 'status',
        'plot_number', 'size', 'category', 'sale_price', 'vat_exempt', 'sale_status', 'agent_id', 'order_id',
    ];

    protected $casts = [
        'rent_amount' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'vat_exempt' => 'boolean',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function leases()
    {
        return $this->hasMany(Lease::class);
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function reservations()
    {
        return $this->hasMany(PropertyReservation::class);
    }

    public function jvAllocation()
    {
        return $this->hasOne(JvAllocation::class);
    }

    // "ACAS Residence · Plot 12" — used in dropdowns and order lines
    public function fullLabel(): string
    {
        return trim(($this->property->title ?? '') . ' · ' . $this->unit_label . ($this->plot_number ? ' (Plot ' . $this->plot_number . ')' : ''), ' ·');
    }
}
