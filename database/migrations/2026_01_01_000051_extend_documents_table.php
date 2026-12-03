<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Adds what the documents screen needs to your existing `documents` table.
// Every column is added only if it is missing, so this is safe to run on
// the table you already have. Existing rows are given a company_id from
// the record they are attached to (contact, deal, order or quotation).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            if (! Schema::hasColumn('documents', 'company_id')) {
                $table->ulid('company_id')->nullable()->index();
            }
            if (! Schema::hasColumn('documents', 'category')) {
                $table->string('category', 40)->default('other');
            }
            if (! Schema::hasColumn('documents', 'mime_type')) {
                $table->string('mime_type', 120)->nullable();
            }
            if (! Schema::hasColumn('documents', 'size')) {
                $table->unsignedBigInteger('size')->nullable();
            }
            if (! Schema::hasColumn('documents', 'note')) {
                $table->string('note', 255)->nullable();
            }
        });

        $map = [
            'App\\Models\\Contact' => 'contacts',
            'App\\Models\\Deal' => 'deals',
            'App\\Models\\Order' => 'orders',
            'App\\Models\\Quotation' => 'quotations',
        ];
        foreach ($map as $class => $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::table('documents')->whereNull('company_id')->where('documentable_type', $class)
                ->update(['company_id' => DB::raw("(select company_id from {$table} where {$table}.id = documents.documentable_id)")]);
        }
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            foreach (['category', 'mime_type', 'size', 'note'] as $c) {
                if (Schema::hasColumn('documents', $c)) {
                    $table->dropColumn($c);
                }
            }
            // company_id left in place: other code may rely on it
        });
    }
};
