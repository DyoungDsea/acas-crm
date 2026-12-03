<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Helion Dynamics, remaining pieces:
//  - installation price on products (for the quotation "add installation" option)
//  - target resolution time per ticket priority (service_target_rules) and the
//    exact due time on each service job (target_at)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('installation_price', 14, 2)->nullable();
        });

        Schema::table('service_jobs', function (Blueprint $table) {
            $table->timestamp('target_at')->nullable();
        });

        Schema::create('service_target_rules', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('priority', 10);               // low, normal, high, urgent
            $table->unsignedInteger('hours');             // resolve within this many hours
            $table->timestamps();

            $table->unique(['company_id', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_target_rules');

        Schema::table('service_jobs', function (Blueprint $table) {
            $table->dropColumn('target_at');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('installation_price');
        });
    }
};
