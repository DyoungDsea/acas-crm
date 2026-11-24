<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// total_amount stays the amount the customer owes (after discount).
// discount_amount is kept separately so the invoice can show
// subtotal, discount and total.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('discount_amount', 14, 2)->default(0)->after('total_amount');
            $table->date('due_date')->nullable()->after('status');
            $table->text('notes')->nullable()->after('due_date');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['discount_amount', 'due_date', 'notes']);
        });
    }
};
