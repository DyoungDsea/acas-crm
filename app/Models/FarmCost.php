<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

// What it cost to run a client's farm (seed, feed, labour...). Not UFDB's own company expenses.
class FarmCost extends Model
{
    use BelongsToCompany, HasUlids;

    public const CATEGORIES = [
        'seed' => 'Seed / stock', 'fertiliser' => 'Fertiliser', 'feed' => 'Feed', 'agrochemical' => 'Agrochemicals',
        'labour' => 'Labour', 'equipment' => 'Equipment', 'transport' => 'Transport', 'other' => 'Other',
    ];

    protected $fillable = ['company_id', 'client_site_id', 'category', 'description', 'amount', 'spent_on', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'spent_on' => 'date'];

    public function site() { return $this->belongsTo(ClientSite::class, 'client_site_id'); }
}
