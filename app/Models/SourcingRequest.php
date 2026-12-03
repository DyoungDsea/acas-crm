<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// A customer asks Kezong to source something. Suppliers quote, one quote is
// chosen, then Kezong raises a purchase order and invoices the customer.
class SourcingRequest extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['open' => 'Open', 'quoted' => 'Quoted', 'ordered' => 'Ordered', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];
    public const FEE_TYPES = [
        'none' => 'No fee',
        'fixed' => 'Fixed fee (₦)',
        'percent_of_goods' => '% of goods value',
        'markup_on_cost' => 'Markup % on cost',
    ];

    protected $fillable = [
        'company_id', 'request_number', 'customer_contact_id', 'title', 'description', 'product_id', 'quantity', 'unit',
        'target_price_ngn', 'needed_by', 'status', 'chosen_quote_id', 'fee_type', 'fee_value', 'order_id',
        'purchase_order_id', 'assigned_to', 'notes', 'created_by',
    ];

    protected $casts = ['quantity' => 'decimal:2', 'target_price_ngn' => 'decimal:2', 'fee_value' => 'decimal:4', 'needed_by' => 'date'];

    public function customer() { return $this->belongsTo(Contact::class, 'customer_contact_id'); }
    public function product() { return $this->belongsTo(Product::class); }
    public function quotes() { return $this->hasMany(SourcingQuote::class); }
    public function chosenQuote() { return $this->belongsTo(SourcingQuote::class, 'chosen_quote_id'); }
    public function order() { return $this->belongsTo(Order::class); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }
}
