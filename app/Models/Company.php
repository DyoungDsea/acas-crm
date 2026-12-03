<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasUlids;

    protected $fillable = [
        'parent_id',
        'name',
        'slug',
        'type',
        'logo_path',
        'address',
        'phone',
        'email',
        'is_active',
        'receipt_header_path',
        'receipt_footer_path',
        'receipt_note',
        'invoice_terms',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // A new company starts with the suggested terms and conditions. The admin can edit or clear them
    // under Company settings; wording typed at creation is never replaced.
    protected static function booted(): void
    {
        static::creating(function (Company $company) {
            if (trim((string) $company->invoice_terms) === '') {
                $company->invoice_terms = \App\Support\DefaultTerms::invoice((string) $company->name, $company->type);
            }
            if (trim((string) $company->receipt_note) === '') {
                $company->receipt_note = \App\Support\DefaultTerms::receipt((string) $company->name, $company->type);
            }
        });
    }


    public const PIPELINE_ENABLED_TYPES = [
        'farms',
        'properties',
        'trading',
        'energy',
        'automotive',
        'agric_services',
    ];

    /**
     * Company types whose sales draw down StockLot rows (FIFO) and refuse
     * an order when there isn't enough. Pharmacy is handled separately
     * (batches with expiry).
     */
    public const STOCK_TRACKED_TYPES = ['hair_vendor', 'energy', 'trading', 'agric_services', 'rice', 'poultry', 'fishing', 'plantation'];

    /**
     * The ACAS Farms business units. Each is a company of its own,
     * placed under the ACAS Farms LTD parent company.
     */
    public const FARM_UNIT_TYPES = ['rice', 'poultry', 'fishing', 'plantation'];

    public function tracksStock(): bool
    {
        return in_array($this->type, self::STOCK_TRACKED_TYPES, true);
    }

    public function parent()
    {
        return $this->belongsTo(Company::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Company::class, 'parent_id');
    }

    // True when other companies sit under this one (a group parent).
    public function isGroup(): bool
    {
        return $this->children()->exists();
    }

    public function paymentSetting()
    {
        return $this->hasOne(CompanyPaymentSetting::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function pipelines()
    {
        return $this->hasMany(Pipeline::class);
    }

    public function deals()
    {
        return $this->hasMany(Deal::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }

    public function properties()
    {
        return $this->hasMany(Property::class);
    }

    public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }

    public function pharmacyBatches()
    {
        return $this->hasMany(PharmacyBatch::class);
    }

    public function cropCycles()
    {
        return $this->hasMany(CropCycle::class);
    }

    public function livestockBatches()
    {
        return $this->hasMany(LivestockBatch::class);
    }

    public function solarProjects()
    {
        return $this->hasMany(SolarProject::class);
    }

    public function engagements()
    {
        return $this->hasMany(Engagement::class);
    }

    /**
     * The key used to resolve this company's Bootstrap theme —
     * public/css/themes/{themeKey}.css. Reuses the existing `type`
     * column (farms, properties, pharmacy, trading, energy,
     * automotive, agric_services) rather than adding a redundant
     * column, since each of the 7 companies already has a unique
     * type. Falls back to slug for any future company added without
     * a type set.
     */
    public function themeKey(): string
    {
        // the farm units (rice, poultry, fishing, plantation) share the Farms look
        if (in_array($this->type, self::FARM_UNIT_TYPES, true)) {
            return 'farms';
        }

        return $this->type ?: $this->slug;
    }
}
