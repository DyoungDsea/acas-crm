<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PaymentReminder extends Model
{
    use BelongsToCompany, HasUlids;

    public const CHANNELS = ['call' => 'Phone call', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email', 'visit' => 'Visit', 'note' => 'Note'];

    protected $fillable = ['company_id', 'order_id', 'channel', 'message', 'promised_date', 'created_by'];

    protected $casts = ['promised_date' => 'date'];

    public function order() { return $this->belongsTo(Order::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
