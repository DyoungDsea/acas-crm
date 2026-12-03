<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ACAS Homes: sale fields on units, reservations (48 h provisional, then
// confirmed with a fee), joint-venture agreements with unit allocation,
// and agent commissions.
//
// property_units keeps its rental columns (rent_amount, status) for
// property management. `sale_status` is a separate track:
//   not_for_sale (default for existing rows), available, reserved, sold,
//   handed_over, jv_developer (allocated to the JV developer), withdrawn.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_units', function (Blueprint $table) {
            $table->string('plot_number')->nullable();
            $table->string('size')->nullable();               // e.g. "500 sqm"
            $table->string('category', 30)->nullable();       // land_sale, land_development, building_sale, property_management
            $table->decimal('sale_price', 14, 2)->nullable();
            $table->boolean('vat_exempt')->default(true);     // land and buildings are VAT-exempt
            $table->string('sale_status', 20)->default('not_for_sale');
            $table->foreignUlid('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->index('sale_status');
        });

        Schema::create('property_reservations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('property_unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->foreignUlid('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->foreignUlid('agent_id')->nullable()->constrained('users')->nullOnDelete();
            // provisional (48 h, no payment), confirmed (fee paid), sold, expired, cancelled
            $table->string('status', 20)->default('provisional');
            $table->timestamp('reserved_at');
            $table->timestamp('expires_at')->nullable();      // null once confirmed
            $table->decimal('fee_amount', 14, 2)->default(0);
            $table->string('fee_method', 30)->nullable();
            $table->string('fee_reference')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedSmallInteger('extensions')->default(0);
            $table->text('extension_note')->nullable();
            $table->foreignUlid('extended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index('expires_at');
        });

        Schema::create('jv_agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('property_id')->nullable()->constrained('properties')->nullOnDelete(); // the estate being developed
            $table->foreignUlid('partner_contact_id')->nullable()->constrained('contacts')->nullOnDelete(); // the developer
            $table->string('title');
            $table->string('reference')->nullable();
            $table->decimal('acas_percent', 5, 2);
            $table->decimal('developer_percent', 5, 2);
            $table->text('land_description')->nullable();
            $table->decimal('development_cost', 14, 2)->nullable();
            $table->string('status', 20)->default('draft');   // draft, active, completed, terminated
            $table->date('signed_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('jv_allocations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('jv_agreement_id')->constrained('jv_agreements')->cascadeOnDelete();
            $table->foreignUlid('property_unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->string('party', 10); // acas | developer
            $table->timestamps();

            // a completed unit belongs to one side of one agreement
            $table->unique('property_unit_id');
        });

        Schema::create('agent_commissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignUlid('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('property_unit_id')->nullable()->constrained('property_units')->nullOnDelete();
            $table->decimal('rate_percent', 5, 2);
            $table->decimal('base_amount', 14, 2);
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('pending'); // pending, approved, paid, cancelled
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_commissions');
        Schema::dropIfExists('jv_allocations');
        Schema::dropIfExists('jv_agreements');
        Schema::dropIfExists('property_reservations');

        Schema::table('property_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropConstrainedForeignId('agent_id');
            $table->dropIndex(['sale_status']);
            $table->dropColumn(['plot_number', 'size', 'category', 'sale_price', 'vat_exempt', 'sale_status']);
        });
    }
};
