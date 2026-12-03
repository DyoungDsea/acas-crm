<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = [
        'company_id', 'category_id', 'name', 'sku', 'unit', 'unit_price', 'purchase_price',
        'location', 'supplier_contact_id', 'attributes', 'is_active',
        'model_code', 'capacity_kw', 'battery_type', 'charging_options', 'spec_notes', 'reorder_level',
        'warranty_months', 'tracks_serials', 'installation_mode',
        'is_service', 'service_kind', 'installation_price',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'purchase_price' => 'decimal:2',
        'attributes' => 'array',
        'is_active' => 'boolean',
        'tracks_serials' => 'boolean',
        'is_service' => 'boolean',
        'installation_price' => 'decimal:2',
        'capacity_kw' => 'decimal:2',
        'reorder_level' => 'decimal:2',
    ];

    public function category()
    {
        return $this->belongsTo(ProductCategory::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Contact::class, 'supplier_contact_id');
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function pharmacyBatches()
    {
        return $this->hasMany(PharmacyBatch::class);
    }

    public function stockLots()
    {
        return $this->hasMany(StockLot::class);
    }

    public function units()
    {
        return $this->hasMany(ProductUnit::class);
    }
}
