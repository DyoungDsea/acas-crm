<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class OutreachBeneficiary extends Model
{
    use HasUlids;

    protected $fillable = ['outreach_programme_id', 'name', 'phone', 'gender', 'age', 'location', 'notes'];

    public function programme()
    {
        return $this->belongsTo(OutreachProgramme::class, 'outreach_programme_id');
    }

    public function services()
    {
        return $this->hasMany(OutreachService::class);
    }
}
