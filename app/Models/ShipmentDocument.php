<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ShipmentDocument extends Model
{
    use HasUlids;

    protected $fillable = ['shipment_id', 'doc_type', 'file_path', 'original_name', 'uploaded_by'];

    public function shipment() { return $this->belongsTo(Shipment::class); }
}
