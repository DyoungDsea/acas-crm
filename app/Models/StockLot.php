<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class StockLot extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = [
        'company_id', 'product_id', 'vendor_contact_id', 'crop_cycle_id', 'livestock_batch_id', 'reference',
        'quantity_received', 'quantity_remaining', 'unit_cost', 'received_at', 'status',
    ];

    protected $casts = [
        'quantity_received' => 'decimal:2',
        'quantity_remaining' => 'decimal:2',
        'unit_cost' => 'decimal:2',
        'received_at' => 'date',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function vendorContact()
    {
        return $this->belongsTo(Contact::class, 'vendor_contact_id');
    }

    // Order items that have drawn stock from this lot.
    public function orderItemAllocations()
    {
        return $this->hasMany(OrderItemStockLot::class);
    }
}
