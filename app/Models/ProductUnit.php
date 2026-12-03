<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ProductUnit extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = [
        'company_id', 'product_id', 'stock_lot_id', 'serial', 'status', 'order_item_id', 'contact_id',
        'sold_at', 'handover_date', 'warranty_expires_at', 'notes',
    ];

    protected $casts = [
        'sold_at' => 'datetime',
        'handover_date' => 'date',
        'warranty_expires_at' => 'date',
    ];

    public function product() { return $this->belongsTo(Product::class); }
    public function contact() { return $this->belongsTo(Contact::class); }
    public function orderItem() { return $this->belongsTo(OrderItem::class); }
    public function stockLot() { return $this->belongsTo(StockLot::class); }

    // none (no warranty or not sold) | active | expiring (60 days or less) | expired
    public function warrantyState(): string
    {
        if (! $this->warranty_expires_at) {
            return 'none';
        }
        $today = now()->startOfDay();
        if ($this->warranty_expires_at->lt($today)) {
            return 'expired';
        }

        return $this->warranty_expires_at->lte($today->copy()->addDays(60)) ? 'expiring' : 'active';
    }
}
