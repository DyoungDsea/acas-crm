<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Fulfilment record for one order (see the deliveries migration).
class Delivery extends Model
{
    use BelongsToCompany, HasUlids;

    // Stages, in order, for each fulfilment method. 'cancelled' can be
    // set from any stage and is also set automatically when the order
    // is cancelled.
    public const STATUSES = [
        'delivery' => ['received', 'processing', 'ready', 'out_for_delivery', 'delivered', 'completed', 'cancelled'],
        'collection' => ['received', 'processing', 'ready', 'awaiting_collection', 'completed', 'cancelled'],
    ];

    public const LABELS = [
        'received' => 'Order received',
        'processing' => 'Processing',
        'ready' => 'Ready for delivery',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
        'awaiting_collection' => 'Awaiting collection',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'company_id',
        'order_id',
        'method',
        'status',
        'address',
        'location',
        'delivery_date',
        'carrier',
        'proof_path',
        'notes',
        'updated_by',
    ];

    protected $casts = [
        'delivery_date' => 'date',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function statusesFor(string $method): array
    {
        return self::STATUSES[$method] ?? self::STATUSES['delivery'];
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    // Still has something left to do (not finished, not cancelled).
    public function isPending(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled'], true);
    }
}
