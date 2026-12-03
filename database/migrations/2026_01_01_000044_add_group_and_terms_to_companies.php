<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// parent_id lets several companies sit under one group (ACAS Farms
// LTD -> Rice, Poultry, Fishing, Plantation). A company with no parent
// behaves exactly as before.
// invoice_terms: terms & conditions printed on invoices, written by
// each company. default_due_days: how many days after the order date
// payment is due (empty = no due date unless typed on the order).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->foreignUlid('parent_id')->nullable()->after('id')
                ->constrained('companies')->nullOnDelete();
            $table->text('invoice_terms')->nullable();
        });

        Schema::table('company_payment_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('default_due_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_payment_settings', function (Blueprint $table) {
            $table->dropColumn('default_due_days');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('invoice_terms');
        });
    }
};
