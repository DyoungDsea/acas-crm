<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ClientSite extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = [
        'company_id', 'contact_id', 'name', 'location', 'size', 'size_unit', 'main_activity', 'notes',
        'assigned_to', 'crops', 'livestock', 'status',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function officer() { return $this->belongsTo(User::class, 'assigned_to'); }
    public function costs() { return $this->hasMany(FarmCost::class); }
    public function performance() { return $this->hasMany(FarmPerformanceRecord::class); }
    public function jobs() { return $this->hasMany(ServiceJob::class, 'client_site_id'); }
}
