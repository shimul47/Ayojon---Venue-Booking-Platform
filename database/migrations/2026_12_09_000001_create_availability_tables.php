<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner-reserved dates: a whole day (no times) or a time range.
        Schema::create('availability_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->date('block_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();   // midnight is stored as 24:00:00
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['space_id', 'block_date']);
        });

        /*
        | Double-booking lock. Each day is split into 48 half-hour units (0 = 00:00–00:30 … 47 = 23:30–24:00).
        | A booking or block inserts one row per unit it covers; the UNIQUE key rejects any overlap.
        | booking_id gets its foreign key in Phase 7, when the bookings table is created.
        */
        Schema::create('space_occupancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->date('occupied_date');
            $table->unsignedTinyInteger('unit');
            $table->unsignedBigInteger('booking_id')->nullable()->index();
            $table->foreignId('block_id')->nullable()->constrained('availability_blocks')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['space_id', 'occupied_date', 'unit'], 'space_occupancy_unique');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE availability_blocks ADD CONSTRAINT chk_blocks_time_range CHECK ((start_time IS NULL AND end_time IS NULL) OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('space_occupancies');
        Schema::dropIfExists('availability_blocks');
    }
};
