<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Support\DefaultTerms;
use Illuminate\Console\Command;

class FillDefaultTerms extends Command
{
    protected $signature = 'terms:fill {--company= : Only this company slug} {--overwrite : Replace wording that is already there}';
    protected $description = 'Fill companies that have no terms and conditions with the suggested wording';

    public function handle(): int
    {
        $n = 0;
        $companies = Company::withoutGlobalScopes()->when($this->option('company'), fn ($q, $s) => $q->where('slug', $s))->get();

        foreach ($companies as $c) {
            $changed = false;
            if ($this->option('overwrite') || trim((string) $c->invoice_terms) === '') {
                $c->invoice_terms = DefaultTerms::invoice($c->name, $c->type);
                $changed = true;
            }
            if ($this->option('overwrite') || trim((string) $c->receipt_note) === '') {
                $c->receipt_note = DefaultTerms::receipt($c->name, $c->type);
                $changed = true;
            }
            if ($changed) {
                $c->save();
                $n++;
                $this->line("Filled {$c->name}");
            }
        }
        $this->info("{$n} company(ies) updated.");

        return self::SUCCESS;
    }
}
