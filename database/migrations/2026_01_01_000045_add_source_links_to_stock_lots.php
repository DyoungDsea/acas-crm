<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where a stock lot came from when it was produced on the farm
        // rather than bought: a harvested crop cycle, or birds/fish
        // moved out of a livestock batch. Lets the app refuse to post
        // the same harvest to stock twice.
        Schema::table('stock_lots', function (Blueprint $table) {
            $table->foreignUlid('crop_cycle_id')->nullable()->after('vendor_contact_id')
                ->constrained('crop_cycles')->nullOnDelete();
            $table->foreignUlid('livestock_batch_id')->nullable()->after('crop_cycle_id')
                ->constrained('livestock_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('crop_cycle_id');
            $table->dropConstrainedForeignId('livestock_batch_id');
        });
    }
};
