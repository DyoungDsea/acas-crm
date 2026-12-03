<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\ServiceCategory;
use App\Models\ServiceStatus;
use Illuminate\Console\Command;

// Loads starting categories and statuses for the service-job module.
//
//   php artisan service:install-defaults acas-pharmaceutical --preset=pharmaceutical
//   preset: generic | pharmaceutical | ufdb | tnt | helion
//
// Only adds names a company does not have yet, so it is safe to re-run.
// Everything can be renamed or switched off afterwards on the Service
// setup screen. These lists are my proposal, to be confirmed by ACAS.
class InstallServiceDefaults extends Command
{
    protected $signature = 'service:install-defaults {company : company slug} {--preset=generic}';

    protected $description = 'Add starting service categories and statuses for one company';

    // status entries: [name, is_closed]
    private const BASIC = [['Requested', false], ['Scheduled', false], ['In progress', false], ['Completed', true], ['Cancelled', true]];

    public const PRESETS = [
        'generic' => ['categories' => ['General service'], 'statuses' => self::BASIC],
        'pharmaceutical' => [
            'categories' => ['Health education session', 'Outreach / beneficiary programme', 'Consultation', 'Product supply'],
            'statuses' => self::BASIC,
        ],
        'ufdb' => [
            'categories' => ['Farm visit', 'Advisory', 'Training', 'Input supply support'],
            'statuses' => self::BASIC,
        ],
        'tnt' => [
            'categories' => ['Repair / servicing', 'Diagnosis only', 'Trip / logistics'],
            'statuses' => [['Booked in', false], ['Diagnosis', false], ['Awaiting parts', false], ['In repair', false],
                ['Ready', false], ['Collected', true], ['Cancelled', true]],
        ],
        'helion' => [
            'categories' => ['Installation', 'Site survey', 'Maintenance', 'Warranty claim', 'Fault ticket'],
            'statuses' => [['Open', false], ['Assigned', false], ['In progress', false], ['Awaiting parts', false],
                ['Resolved', true], ['Closed', true], ['Cancelled', true]],
        ],
    ];

    public function handle(): int
    {
        $company = Company::where('slug', $this->argument('company'))->first();
        $preset = self::PRESETS[$this->option('preset')] ?? null;

        if (! $company || ! $preset) {
            $this->error($company ? 'Unknown preset. Use: '.implode(', ', array_keys(self::PRESETS)) : 'Company not found.');

            return self::FAILURE;
        }

        foreach ($preset['categories'] as $name) {
            ServiceCategory::firstOrCreate(['company_id' => $company->id, 'name' => $name]);
        }
        foreach ($preset['statuses'] as $i => [$name, $closed]) {
            ServiceStatus::firstOrCreate(
                ['company_id' => $company->id, 'name' => $name],
                ['sort_order' => $i + 1, 'is_closed' => $closed]
            );
        }

        $this->info("Service defaults loaded for {$company->name}.");

        return self::SUCCESS;
    }
}
