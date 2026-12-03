<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One configurable service-job module for Pharmaceutical (service requests),
// UFDB (field services), T & T (repair job cards), Helion (installation and
// service tickets). Categories and statuses are per company and editable.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('service_statuses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_closed')->default(false); // completed / cancelled / collected
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        // A client's farm or site (UFDB farms, Helion installation sites).
        Schema::create('client_sites', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('contact_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('location', 255)->nullable();
            $table->decimal('size', 12, 2)->nullable();
            $table->string('size_unit', 20)->nullable();
            $table->string('main_activity', 160)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('service_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('job_number', 40)->unique();
            $table->foreignUlid('contact_id')->constrained();
            $table->foreignUlid('service_category_id')->constrained('service_categories');
            $table->foreignUlid('service_status_id')->constrained('service_statuses');
            $table->foreignUlid('client_site_id')->nullable()->constrained('client_sites')->nullOnDelete();
            $table->string('title', 255);
            $table->text('description')->nullable();        // reported fault / requirements
            $table->string('reference', 120)->nullable();   // vehicle reg, serial number, product
            $table->string('location', 255)->nullable();
            $table->string('priority', 10)->default('normal'); // low, normal, high, urgent
            $table->date('scheduled_date')->nullable();
            $table->date('target_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('completion_notes')->nullable();
            $table->boolean('is_chargeable')->default(false);
            $table->decimal('charge_amount', 14, 2)->nullable();
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignUlid('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->foreignUlid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'service_status_id']);
            $table->index(['company_id', 'assigned_to']);
            $table->index(['company_id', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_jobs');
        Schema::dropIfExists('client_sites');
        Schema::dropIfExists('service_statuses');
        Schema::dropIfExists('service_categories');
    }
};
