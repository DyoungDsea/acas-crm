<?php

namespace App\Console\Commands;

use App\Models\ServiceContract;
use App\Support\ContractBilling;
use Illuminate\Console\Command;

// Bills every ACTIVE contract marked "auto bill" whose billing date has come.
// Schedule it daily in routes/console.php:
//     Schedule::command('contracts:bill')->dailyAt('06:00');
class BillServiceContracts extends Command
{
    protected $signature = 'contracts:bill';

    protected $description = 'Create invoices for auto-billed service contracts that are due';

    public function handle(): int
    {
        $contracts = ServiceContract::withoutGlobalScopes()
            ->where('status', 'active')
            ->where('auto_bill', true)
            ->whereNotNull('next_billing_date')
            ->whereDate('next_billing_date', '<=', today())
            ->get();

        $n = ContractBilling::billAllDue($contracts);

        $this->info("Billed {$n} contract period(s).");

        return self::SUCCESS;
    }
}
