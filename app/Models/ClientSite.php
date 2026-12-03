<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ClientSite extends Model
{
    use Audited, BelongsToCompany, HasUlids;

    protected $fillable = ['company_id', 'contact_id', 'name', 'location', 'size', 'size_unit', 'main_activity', 'notes'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
