<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// UFDB Agric Services (company type "agric_services"):
// a customer can have several farms (client_sites); each farm gets an assigned field
// officer, crops/livestock, the costs of running it, and performance records.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_sites', function (Blueprint $table) {
            if (! Schema::hasColumn('client_sites', 'assigned_to')) {
                $table->foreignUlid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('client_sites', 'crops')) {
                $table->string('crops', 255)->nullable();
            }
            if (! Schema::hasColumn('client_sites', 'livestock')) {
                $table->string('livestock', 255)->nullable();
            }
            if (! Schema::hasColumn('client_sites', 'status')) {
                $table->string('status', 12)->default('active'); // active | inactive
            }
        });

        Schema::dropIfExists('farm_performance_records');
        Schema::dropIfExists('farm_costs');

        Schema::create('farm_costs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_site_id')->constrained('client_sites')->cascadeOnDelete();
            $table->string('category', 20);               // seed, fertiliser, feed, agrochemical, labour, equipment, transport, other
            $table->string('description', 255)->nullable();
            $table->decimal('amount', 14, 2);
            $table->date('spent_on');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_site_id', 'spent_on']);
        });

        Schema::create('farm_performance_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_site_id')->constrained('client_sites')->cascadeOnDelete();
            $table->string('metric', 20);                 // yield, revenue, mortality, weight, other
            $table->string('subject', 120)->nullable();   // the crop or livestock it is about
            $table->decimal('value', 14, 2);
            $table->string('unit', 20)->nullable();       // kg, tonnes, bags, birds, ₦ ...
            $table->date('recorded_on');
            $table->string('note', 255)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['client_site_id', 'recorded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_performance_records');
        Schema::dropIfExists('farm_costs');
        Schema::table('client_sites', function (Blueprint $table) {
            if (Schema::hasColumn('client_sites', 'assigned_to')) {
                $table->dropConstrainedForeignId('assigned_to');
            }
            foreach (['crops', 'livestock', 'status'] as $c) {
                if (Schema::hasColumn('client_sites', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
