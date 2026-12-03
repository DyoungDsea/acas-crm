<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('company_id')->nullable()->index();
            $table->ulid('user_id')->nullable()->index();
            $table->string('event');                 // created, updated, deleted
            $table->string('auditable_type');
            $table->string('auditable_id');
            $table->string('summary')->nullable();   // e.g. "Order ACA-2026-000012"
            $table->json('changes')->nullable();     // {"field": [old, new]}
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
