<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Outreach: a sponsor (the payer) funds a programme; beneficiaries receive
// the services. The sponsor is a Contact; beneficiaries are a plain list.
class OutreachProgramme extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['planned' => 'Planned', 'ongoing' => 'Ongoing', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'company_id', 'sponsor_contact_id', 'order_id', 'title', 'programme_date', 'end_date', 'location',
        'status', 'target_beneficiaries', 'notes', 'created_by',
    ];

    protected $casts = ['programme_date' => 'date', 'end_date' => 'date'];

    public function sponsor()
    {
        return $this->belongsTo(Contact::class, 'sponsor_contact_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function beneficiaries()
    {
        return $this->hasMany(OutreachBeneficiary::class);
    }
}
