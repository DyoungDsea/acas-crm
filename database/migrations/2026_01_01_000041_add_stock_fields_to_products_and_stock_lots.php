<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SKU fields from the ACAS Farms requirements: unit of measurement,
// purchase price, location, supplier. Quality/specification stays in
// the existing `attributes` JSON.
//
// stock_lots.unit_cost records what each received lot actually cost,
// so profit on a sale = selling price minus the cost of the lots it
// drew from (order_item_stock_lots already links sale to lot).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('unit', 30)->nullable()->after('sku'); // kg, bag, bird, crate...
            $table->decimal('purchase_price', 14, 2)->nullable()->after('unit_price');
            $table->string('location')->nullable()->after('purchase_price'); // store / pond / house
            $table->foreignUlid('supplier_contact_id')->nullable()->after('location')
                ->constrained('contacts')->nullOnDelete();
        });

        Schema::table('stock_lots', function (Blueprint $table) {
            $table->decimal('unit_cost', 14, 2)->nullable()->after('quantity_remaining');
        });
    }

    public function down(): void
    {
        Schema::table('stock_lots', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_contact_id');
            $table->dropColumn(['unit', 'purchase_price', 'location']);
        });
    }
};
