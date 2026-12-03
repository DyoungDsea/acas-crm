<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('lead_source')->nullable()->after('location');
            $table->string('customer_category')->nullable()->after('lead_source');
            $table->string('preferred_contact')->nullable()->after('customer_category'); // phone, whatsapp, email, sms
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->string('next_action')->nullable()->after('owner_id');
            $table->date('follow_up_date')->nullable()->after('next_action');
            $table->text('notes')->nullable()->after('follow_up_date');
            $table->string('lost_reason')->nullable()->after('notes');
            $table->timestamp('closed_at')->nullable()->after('lost_reason');

            $table->index(['company_id', 'follow_up_date']);
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'follow_up_date']);
            $table->dropColumn(['next_action', 'follow_up_date', 'notes', 'lost_reason', 'closed_at']);
        });
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['lead_source', 'customer_category', 'preferred_contact']);
        });
    }
};
