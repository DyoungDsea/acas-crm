<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['draft' => 'Draft', 'ordered' => 'Ordered', 'partially_received' => 'Partly received', 'received' => 'Received', 'cancelled' => 'Cancelled'];
    public const COST_TYPES = ['freight' => 'Freight', 'customs_duty' => 'Customs duty', 'clearing_fee' => 'Clearing / agent fee', 'insurance' => 'Insurance', 'handling' => 'Handling', 'other' => 'Other'];

    protected $fillable = [
        'company_id', 'po_number', 'supplier_contact_id', 'currency', 'exchange_rate', 'status', 'ordered_on',
        'expected_on', 'origin_country', 'reference', 'notes', 'received_at', 'created_by',
    ];

    protected $casts = [
        'exchange_rate' => 'decimal:6',
        'ordered_on' => 'date',
        'expected_on' => 'date',
        'received_at' => 'datetime',
    ];

    public function supplier() { return $this->belongsTo(Contact::class, 'supplier_contact_id'); }
    public function items() { return $this->hasMany(PurchaseOrderItem::class); }
    public function costs() { return $this->hasMany(PurchaseCost::class); }
    public function payments() { return $this->hasMany(PurchasePayment::class); }
    public function shipments() { return $this->hasMany(Shipment::class); }

    // goods value in the PO currency
    public function goodsTotal(): float
    {
        return round((float) $this->items->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_price), 2);
    }

    public function goodsTotalNgn(): float
    {
        return round($this->goodsTotal() * (float) $this->exchange_rate, 2);
    }

    public function costsTotalNgn(): float
    {
        return round((float) $this->costs->sum('amount_ngn'), 2);
    }

    public function paidTotal(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round($this->goodsTotal() - $this->paidTotal(), 2);
    }
}
