<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// Land development is a joint venture: ACAS provides the land, the
// developer funds and builds, and the completed units are shared by the
// agreed ratio (entered per agreement).
class JvAgreement extends Model
{
    use BelongsToCompany, HasUlids;

    public const STATUSES = ['draft' => 'Draft', 'active' => 'Active', 'completed' => 'Completed', 'terminated' => 'Terminated'];

    protected $fillable = [
        'company_id', 'property_id', 'partner_contact_id', 'title', 'reference', 'acas_percent', 'developer_percent',
        'land_description', 'development_cost', 'status', 'signed_on', 'notes', 'created_by',
    ];

    protected $casts = [
        'acas_percent' => 'decimal:2',
        'developer_percent' => 'decimal:2',
        'development_cost' => 'decimal:2',
        'signed_on' => 'date',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function partner()
    {
        return $this->belongsTo(Contact::class, 'partner_contact_id');
    }

    public function allocations()
    {
        return $this->hasMany(JvAllocation::class);
    }
}
