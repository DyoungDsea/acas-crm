<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    use BelongsToCompany, HasUlids;

    public const CURRENCIES = ['NGN' => 'Naira', 'USD' => 'US dollar', 'CNY' => 'Chinese yuan', 'EUR' => 'Euro', 'GBP' => 'Pound sterling'];

    protected $fillable = ['company_id', 'currency', 'rate_to_ngn', 'effective_on', 'created_by'];

    protected $casts = ['rate_to_ngn' => 'decimal:6', 'effective_on' => 'date'];

    // Naira per 1 unit of $currency as of today (the latest rate entered on or before today).
    // NGN is always 1. Returns null when no rate has been entered yet.
    public static function current(string $companyId, string $currency): ?float
    {
        if ($currency === 'NGN') {
            return 1.0;
        }

        $r = static::withoutGlobalScopes()->where('company_id', $companyId)->where('currency', $currency)
            ->whereDate('effective_on', '<=', today())->orderByDesc('effective_on')->value('rate_to_ngn');

        return $r !== null ? (float) $r : null;
    }
}
