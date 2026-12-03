<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['sourcing' => 'Sourcing', 'ordered' => 'Ordered', 'in_transit' => 'In transit', 'at_customs' => 'At customs', 'cleared' => 'Cleared', 'delivered' => 'Delivered'];

    // the documents ACAS wants on every shipment
    public const DOC_TYPES = [
        'purchase_order' => 'Purchase order',
        'commercial_invoice' => 'Commercial invoice',
        'packing_list' => 'Packing list',
        'bill_of_lading' => 'Bill of lading / airway bill',
        'customs_record' => 'Customs record',
        'delivery_note' => 'Delivery note',
        'payment_evidence' => 'Payment evidence',
        'other' => 'Other',
    ];

    protected $fillable = [
        'company_id', 'reference', 'purchase_order_id', 'order_id', 'supplier_contact_id', 'agent_contact_id', 'direction',
        'origin_country', 'destination', 'status', 'eta', 'arrived_on', 'bl_number', 'container_no', 'customs_status', 'notes', 'created_by',
    ];

    protected $casts = ['eta' => 'date', 'arrived_on' => 'date'];

    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function order() { return $this->belongsTo(Order::class); }
    public function supplier() { return $this->belongsTo(Contact::class, 'supplier_contact_id'); }
    public function agent() { return $this->belongsTo(Contact::class, 'agent_contact_id'); }
    public function documents() { return $this->hasMany(ShipmentDocument::class); }
}
