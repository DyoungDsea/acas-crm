<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A log of the reminders staff have sent to customers about unpaid orders,
// with the date the customer promised to pay.
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('payment_reminders');

        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('channel', 12);                 // call | whatsapp | sms | email | visit | note
            $table->text('message')->nullable();
            $table->date('promised_date')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reminders');
    }
};
