<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One delivery/fulfilment record per order, created when the order is
// created. Fulfilment status is separate from payment status
// (orders.status): an order can be paid but not yet delivered, or
// delivered but still owing.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('method', 20)->default('delivery'); // delivery, collection
            // received, processing, ready, out_for_delivery, delivered,
            // awaiting_collection, completed, cancelled
            $table->string('status', 30)->default('received');
            $table->string('address')->nullable();
            $table->string('location')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('carrier')->nullable(); // driver / logistics provider
            $table->string('proof_path')->nullable(); // proof of delivery file
            $table->text('notes')->nullable();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
