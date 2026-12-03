<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Pipeline;
use Illuminate\Console\Command;

// Creates a sales pipeline with ACAS's lead stages for one company.
//
//   php artisan leads:install-stages kezong-trading
//   php artisan leads:install-stages helion-dynamics --preset=helion
//
// Skips a company that already has a pipeline named "ACAS lead stages",
// and never touches its existing pipelines. Moving a lead into a stage
// whose name starts with "Won" or "Order Confirmed" marks it won, one
// starting with "Lost" marks it lost (see LeadPageController).
class InstallLeadStages extends Command
{
    protected $signature = 'leads:install-stages {company : company slug} {--preset=standard : standard or helion}';

    protected $description = 'Add the ACAS lead stages as a pipeline for one company';

    public const PRESETS = [
        'standard' => [
            'New Lead', 'Contacted', 'Interested', 'Quotation / Proposal Sent',
            'Negotiation', 'Awaiting Decision', 'Won / Converted', 'Lost / Closed',
        ],
        'helion' => [
            'New Lead', 'Contacted', 'Power Needs / Load Assessment', 'Product Recommended', 'Quotation Sent',
            'Negotiation', 'Awaiting Customer Decision', 'Order Confirmed', 'Won / Converted', 'Lost / Closed',
        ],
    ];

    public function handle(): int
    {
        $company = Company::where('slug', $this->argument('company'))->first();
        $preset = $this->option('preset');

        if (! $company) {
            $this->error('No company with that slug.');

            return self::FAILURE;
        }
        if (! isset(self::PRESETS[$preset])) {
            $this->error('Preset must be one of: '.implode(', ', array_keys(self::PRESETS)));

            return self::FAILURE;
        }

        $exists = Pipeline::withoutGlobalScopes()->where('company_id', $company->id)->where('name', 'ACAS lead stages')->exists();
        if ($exists) {
            $this->info("{$company->name} already has the ACAS lead stages. Nothing changed.");

            return self::SUCCESS;
        }

        $hasDefault = Pipeline::withoutGlobalScopes()->where('company_id', $company->id)->where('is_default', true)->exists();

        $pipeline = Pipeline::withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'name' => 'ACAS lead stages',
            // becomes the default only if the company has none yet
            'is_default' => ! $hasDefault,
        ]);

        foreach (self::PRESETS[$preset] as $i => $name) {
            $pipeline->stages()->create(['name' => $name, 'order' => $i + 1]);
        }

        $this->info("{$company->name}: added ".count(self::PRESETS[$preset]).' stages ('.$preset.').');

        return self::SUCCESS;
    }
}
