<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rice, fish and feed are sold by weight (kg, tonnes), so quantities
// can no longer be whole numbers. 12,2 gives up to 9,999,999,999.99.
// Existing whole-number rows convert to e.g. 5.00 without loss.
// Pharmacy still sells whole units — the Orders page keeps enforcing
// integers for pharmacy; pharmacy_batches / order_item_batches are
// deliberately NOT changed here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('quantity', 12, 2)->default(1)->change();
        });

        Schema::table('stock_lots', function (Blueprint $table) {
            $table->decimal('quantity_received', 12, 2)->change();
            $table->decimal('quantity_remaining', 12, 2)->change();
        });

        Schema::table('order_item_stock_lots', function (Blueprint $table) {
            $table->decimal('quantity', 12, 2)->change();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->change();
        });

        Schema::table('stock_lots', function (Blueprint $table) {
            $table->unsignedInteger('quantity_received')->change();
            $table->unsignedInteger('quantity_remaining')->change();
        });

        Schema::table('order_item_stock_lots', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->change();
        });
    }
};
