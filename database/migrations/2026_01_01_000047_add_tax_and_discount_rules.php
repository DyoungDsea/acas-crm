<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payment_settings', function (Blueprint $table) {
            // Default VAT percentage offered on new quotations. It is only
            // a default: each quotation can use another rate, and each
            // line can be marked not taxable (land and building sales are
            // VAT-exempt per ACAS).
            $table->decimal('vat_rate', 5, 2)->default(7.50);
            // A discount above this percentage of the subtotal needs
            // management approval. 0 = every discount needs approval.
            $table->decimal('discount_limit_percent', 5, 2)->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->foreignUlid('quotation_id')->nullable()
                ->constrained('quotations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_id');
            $table->dropColumn('tax_amount');
        });
        Schema::table('company_payment_settings', function (Blueprint $table) {
            $table->dropColumn(['vat_rate', 'discount_limit_percent']);
        });
    }
};
