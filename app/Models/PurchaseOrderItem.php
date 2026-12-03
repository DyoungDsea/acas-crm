<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'product_id', 'description', 'quantity', 'unit_price', 'received_qty'];

    protected $casts = ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'received_qty' => 'decimal:2'];

    public function order() { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
