<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// T & T Prime Ventures (company type "automotive", one company per unit):
//  - client_vehicles: the register used by workshop and fleet units
//  - service_job_lines: parts and labour on a job card
//  - fleet_leases: company-owned vehicles leased to customers, billed per period
//  - logistics_trips: trips priced by distance, fixed price, weight or contract
return new class extends Migration
{
    public function up(): void
    {
        // safe to re-run after a half-finished attempt (these tables are new here)
        Schema::disableForeignKeyConstraints();
        foreach (['logistics_trips', 'fleet_lease_invoices', 'fleet_leases', 'service_job_lines'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();

        if (! Schema::hasTable('client_vehicles')) {
            Schema::create('client_vehicles', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
                $table->foreignUlid('contact_id')->nullable()->constrained('contacts')->nullOnDelete(); // owner (null = company-owned)
                $table->string('ownership', 12)->default('client');     // client | company
                $table->string('make', 80);
                $table->string('model', 80);
                $table->unsignedSmallInteger('year')->nullable();
                $table->string('registration_number', 30)->nullable();
                $table->string('vin', 40)->nullable();
                $table->string('colour', 40)->nullable();
                $table->unsignedInteger('odometer')->nullable();
                $table->string('status', 20)->default('active');         // active | in_service | leased | sold | retired
                $table->date('next_service_due')->nullable();
                $table->date('insurance_expiry')->nullable();
                $table->date('roadworthiness_expiry')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['company_id', 'status']);
            });
        }

        Schema::table('service_jobs', function (Blueprint $table) {
            if (! Schema::hasColumn('service_jobs', 'client_vehicle_id')) {
                $table->foreignUlid('client_vehicle_id')->nullable()->constrained('client_vehicles')->nullOnDelete();
            }
            if (! Schema::hasColumn('service_jobs', 'odometer')) {
                $table->unsignedInteger('odometer')->nullable();
            }
        });

        Schema::create('service_job_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('service_job_id')->constrained('service_jobs')->cascadeOnDelete();
            $table->string('kind', 10);                                  // part | labour
            $table->foreignUlid('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 2)->default(1);              // labour: hours
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('fleet_leases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_vehicle_id')->constrained('client_vehicles')->cascadeOnDelete();
            $table->foreignUlid('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('rate_amount', 14, 2);                      // per period
            $table->string('frequency', 12)->default('monthly');         // daily | weekly | monthly
            $table->decimal('deposit', 14, 2)->default(0);
            $table->date('next_billing_date')->nullable();
            $table->unsignedSmallInteger('billed_count')->default(0);
            $table->string('status', 12)->default('active');             // active | ended
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('fleet_lease_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('fleet_lease_id')->constrained('fleet_leases')->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamps();
            $table->unique(['fleet_lease_id', 'period_start'], 'fli_lease_period_unique');
        });

        Schema::create('logistics_trips', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('trip_number', 40)->unique();
            $table->foreignUlid('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignUlid('client_vehicle_id')->nullable()->constrained('client_vehicles')->nullOnDelete();
            $table->foreignUlid('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('trip_date');
            $table->string('origin', 160);
            $table->string('destination', 160);
            $table->string('cargo', 255)->nullable();
            $table->string('pricing_model', 12);                         // distance | fixed | weight | contract
            $table->decimal('distance_km', 10, 2)->nullable();
            $table->decimal('weight_kg', 12, 2)->nullable();
            $table->decimal('rate', 14, 2);                              // per km, per kg, or the fixed/contract price
            $table->string('contract_ref', 80)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('status', 12)->default('planned');            // planned | in_transit | delivered | invoiced | cancelled
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logistics_trips');
        Schema::dropIfExists('fleet_lease_invoices');
        Schema::dropIfExists('fleet_leases');
        Schema::dropIfExists('service_job_lines');
        Schema::table('service_jobs', function (Blueprint $table) {
            if (Schema::hasColumn('service_jobs', 'client_vehicle_id')) {
                $table->dropConstrainedForeignId('client_vehicle_id');
            }
            if (Schema::hasColumn('service_jobs', 'odometer')) {
                $table->dropColumn('odometer');
            }
        });
        Schema::dropIfExists('client_vehicles');
    }
};
