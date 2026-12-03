<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Payment plan templates (e.g. "40% deposit + 6 monthly"). Per company, editable.
        Schema::create('payment_plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('deposit_percent', 5, 2)->default(0);
            $table->unsignedSmallInteger('instalments');          // number after the deposit
            $table->unsignedSmallInteger('interval_months')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        // One row per dated amount on an order. Whether a row is paid is
        // worked out from the order's live payments, so voiding a receipt
        // automatically reopens the instalment.
        Schema::create('order_instalments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('label', 80);
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->timestamps();

            $table->index(['company_id', 'due_date']);
            $table->unique(['order_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_instalments');
        Schema::dropIfExists('payment_plans');
    }
};
