<?php

use App\Support\DefaultTerms;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Gives every company that has no terms yet the suggested wording. A company that already
// has its own text is left alone. Admins can edit or clear the wording under Company settings.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('companies')->get(['id', 'name', 'type', 'invoice_terms', 'receipt_note']) as $c) {
            $patch = [];
            if (trim((string) $c->invoice_terms) === '') {
                $patch['invoice_terms'] = DefaultTerms::invoice((string) $c->name, $c->type);
            }
            if (trim((string) $c->receipt_note) === '') {
                $patch['receipt_note'] = DefaultTerms::receipt((string) $c->name, $c->type);
            }
            if ($patch) {
                DB::table('companies')->where('id', $c->id)->update($patch);
            }
        }
    }

    public function down(): void
    {
        // the wording belongs to the admin once saved, so nothing is removed on rollback
    }
};
