<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Customers should be categorized as individual or corporate", with
// a contact person for corporate customers and a location.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('customer_type', 20)->nullable()->after('type'); // individual, corporate
            $table->string('contact_person')->nullable()->after('name');
            $table->string('location')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['customer_type', 'contact_person', 'location']);
        });
    }
};
