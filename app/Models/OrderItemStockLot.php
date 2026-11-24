<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Join row: how much of one order item came from one stock lot.
// Lets a sale be traced back to the lot (and its unit cost) — the
// basis for profit reporting.
class OrderItemStockLot extends Model
{
    use HasUlids;

    protected $fillable = ['order_item_id', 'stock_lot_id', 'quantity'];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function stockLot()
    {
        return $this->belongsTo(StockLot::class);
    }
}
