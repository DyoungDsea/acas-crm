<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Safe to re-run after a failed attempt: a half-created table is
        // dropped (it can only be empty) and columns are added only if missing.
        Schema::dropIfExists('product_units');

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'model_code')) {
                $table->string('model_code', 80)->nullable();
            }
            if (! Schema::hasColumn('products', 'capacity_kw')) {
                $table->decimal('capacity_kw', 6, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'battery_type')) {
                $table->string('battery_type', 80)->nullable();
            }
            if (! Schema::hasColumn('products', 'charging_options')) {
                $table->string('charging_options', 120)->nullable();   // grid, solar, both
            }
            if (! Schema::hasColumn('products', 'spec_notes')) {
                $table->text('spec_notes')->nullable();
            }
            if (! Schema::hasColumn('products', 'reorder_level')) {
                $table->decimal('reorder_level', 12, 2)->nullable();
            }
            if (! Schema::hasColumn('products', 'warranty_months')) {
                $table->unsignedSmallInteger('warranty_months')->nullable();
            }
            if (! Schema::hasColumn('products', 'tracks_serials')) {
                $table->boolean('tracks_serials')->default(false);
            }
            if (! Schema::hasColumn('products', 'installation_mode')) {
                // none | included | optional | separate  (installation per product)
                $table->string('installation_mode', 10)->default('none');
            }
        });

        // One row per physical unit. Stock lots keep the quantity (and cost);
        // this table keeps which serial went to which customer and its warranty.
        Schema::create('product_units', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained();
            $table->foreignUlid('stock_lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
            $table->string('serial', 120);
            $table->string('status', 12)->default('in_stock');      // in_stock | sold | faulty
            // order_items uses a normal auto-increment id (OrderItem has no HasUlids), so this is a foreignId
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->foreignUlid('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->date('handover_date')->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'serial']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'warranty_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'model_code',
                'capacity_kw',
                'battery_type',
                'charging_options',
                'spec_notes',
                'reorder_level',
                'warranty_months',
                'tracks_serials',
                'installation_mode'
            ]);
        });
    }
};
