<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ACAS Pharmaceutical (company type "pharmacy"):
//  - products can be services (never touch stock)
//  - recurring / contract services that invoice themselves on a schedule
//  - outreach programmes: a sponsor pays, beneficiaries receive services
return new class extends Migration
{
    public function up(): void
    {
        // Safe to re-run after a half-finished earlier attempt: these tables are new in
        // this migration, so clear any leftovers first and only add columns that are missing.
        Schema::disableForeignKeyConstraints();
        foreach (['outreach_services', 'outreach_beneficiaries', 'outreach_programmes', 'service_contract_invoices', 'service_contracts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'is_service')) {
                $table->boolean('is_service')->default(false);
            }
            if (! Schema::hasColumn('products', 'service_kind')) {
                $table->string('service_kind', 20)->nullable(); // one_off, recurring, contract
            }
        });

        Schema::create('service_contracts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('title');
            $table->string('contract_type', 20)->default('recurring'); // recurring, contract (fixed term)
            $table->decimal('amount', 14, 2);                           // charged each billing period
            $table->string('frequency', 20)->default('monthly');       // weekly, monthly, quarterly, biannual, yearly
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('next_billing_date')->nullable();
            $table->timestamp('last_billed_at')->nullable();
            $table->unsignedSmallInteger('billed_count')->default(0);
            $table->unsignedSmallInteger('due_days')->default(14);     // invoice due this many days after billing
            $table->boolean('auto_bill')->default(false);              // the scheduled command bills it without a click
            $table->string('status', 20)->default('active');           // active, paused, ended
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status', 'next_billing_date']);
        });

        Schema::create('service_contract_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('service_contract_id')->constrained('service_contracts')->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamps();

            // one invoice per contract per period, even if two people click Bill at once
            $table->unique(['service_contract_id', 'period_start'], 'sci_contract_period_unique');
        });

        Schema::create('outreach_programmes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('sponsor_contact_id')->nullable()->constrained('contacts')->nullOnDelete(); // who pays
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();             // invoice to the sponsor
            $table->string('title');
            $table->date('programme_date');
            $table->date('end_date')->nullable();
            $table->string('location')->nullable();
            $table->string('status', 20)->default('planned'); // planned, ongoing, completed, cancelled
            $table->unsignedInteger('target_beneficiaries')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('outreach_beneficiaries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('outreach_programme_id')->constrained('outreach_programmes')->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->string('gender', 10)->nullable();
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('outreach_services', function (Blueprint $table) {
            $table->id(); // never opened on its own page
            $table->foreignUlid('outreach_beneficiary_id')->constrained('outreach_beneficiaries')->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->date('given_on');
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_services');
        Schema::dropIfExists('outreach_beneficiaries');
        Schema::dropIfExists('outreach_programmes');
        Schema::dropIfExists('service_contract_invoices');
        Schema::dropIfExists('service_contracts');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['is_service', 'service_kind']);
        });
    }
};
