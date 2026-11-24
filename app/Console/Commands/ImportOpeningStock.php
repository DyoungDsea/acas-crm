<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Product;
use App\Models\StockLot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// Loads a unit's products and opening stock from a CSV.
//
//   php artisan farms:import-stock rice-unit opening-stock.csv --dry-run
//   php artisan farms:import-stock rice-unit opening-stock.csv
//
// CSV columns (header row required, this order or any order):
//   name, sku, unit, unit_price, purchase_price, location, quantity, unit_cost
// Only "name" and "unit_price" are required. A row with a quantity
// also creates one stock lot ("Opening stock"). A product that
// already exists by name in that company is updated, not duplicated.
// Run it ONCE per file: importing the same file twice would add the
// opening stock twice (the --dry-run flag shows what would happen).
// All rows go in as one transaction, so a bad row stops everything.
class ImportOpeningStock extends Command
{
    protected $signature = 'farms:import-stock {company : company slug} {file : path to CSV} {--dry-run}';

    protected $description = 'Import products and opening stock for one company from a CSV';

    public function handle(): int
    {
        $company = Company::where('slug', $this->argument('company'))->first();
        if (! $company) {
            $this->error('No company with that slug.');

            return self::FAILURE;
        }

        $path = $this->argument('file');
        if (! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return self::FAILURE;
        }

        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim($h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($handle) ?: []);
        foreach (['name', 'unit_price'] as $required) {
            if (! in_array($required, $header, true)) {
                $this->error("Missing required column: {$required}");

                return self::FAILURE;
            }
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));

            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '' || ! is_numeric($row['unit_price'] ?? null)) {
                $this->error("Line {$line}: name and a numeric unit_price are required.");

                return self::FAILURE;
            }
            foreach (['purchase_price', 'quantity', 'unit_cost'] as $num) {
                if (($row[$num] ?? '') !== '' && ! is_numeric($row[$num])) {
                    $this->error("Line {$line}: {$num} must be a number.");

                    return self::FAILURE;
                }
            }
            $rows[] = $row;
        }
        fclose($handle);

        $dry = $this->option('dry-run');
        $created = $updated = $lots = 0;

        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                $name = trim($row['name']);
                $product = Product::where('company_id', $company->id)->where('name', $name)->first();

                $attrs = [
                    'sku' => $row['sku'] ?? null ?: null,
                    'unit' => $row['unit'] ?? null ?: null,
                    'unit_price' => (float) $row['unit_price'],
                    'purchase_price' => ($row['purchase_price'] ?? '') !== '' ? (float) $row['purchase_price'] : null,
                    'location' => $row['location'] ?? null ?: null,
                ];

                if ($product) {
                    $product->forceFill($attrs)->save();
                    $updated++;
                } else {
                    $product = new Product(['company_id' => $company->id, 'name' => $name, 'is_active' => true]);
                    $product->forceFill($attrs)->save();
                    $created++;
                }

                $qty = ($row['quantity'] ?? '') !== '' ? round((float) $row['quantity'], 2) : 0;
                if ($qty > 0) {
                    StockLot::create([
                        'company_id' => $company->id,
                        'product_id' => $product->id,
                        'reference' => 'Opening stock',
                        'quantity_received' => $qty,
                        'quantity_remaining' => $qty,
                        'unit_cost' => ($row['unit_cost'] ?? '') !== '' ? (float) $row['unit_cost'] : null,
                        'received_at' => now()->toDateString(),
                        'status' => 'active',
                    ]);
                    $lots++;
                }
            }

            // A dry run does all the work, then undoes it.
            $dry ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Import failed, nothing was saved: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(($dry ? '[dry run] ' : '')."{$company->name}: {$created} products created, {$updated} updated, {$lots} stock lots added.");

        return self::SUCCESS;
    }
}
