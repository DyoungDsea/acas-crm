<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ACAS Farms units (rice, poultry, fishing, plantation): processing raw stock into
// finished products. A run uses up raw stock, adds finished stock, and carries the cost across.
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('processing_outputs');
        Schema::dropIfExists('processing_runs');
        Schema::enableForeignKeyConstraints();

        Schema::create('processing_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('run_number', 40)->unique();
            $table->foreignUlid('input_product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('input_quantity', 14, 2);
            $table->decimal('input_cost', 14, 2)->default(0);        // cost of the raw stock used
            $table->decimal('processing_cost', 14, 2)->default(0);   // milling, labour, packaging, power...
            $table->date('run_date');
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'run_date']);
        });

        Schema::create('processing_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('processing_run_id')->constrained('processing_runs')->cascadeOnDelete();
            $table->foreignUlid('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 14, 2);
            $table->string('kind', 10)->default('main');            // main | byproduct
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_outputs');
        Schema::dropIfExists('processing_runs');
    }
};
