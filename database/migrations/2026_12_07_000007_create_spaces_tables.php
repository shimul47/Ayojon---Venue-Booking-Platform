<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->unsignedInteger('capacity_min')->default(1);
            $table->unsignedInteger('capacity_max');
            $table->enum('booking_mode', ['full_day', 'slot', 'hourly']);
            $table->decimal('base_price', 12, 2)->nullable();     // per day (full_day) or per hour (hourly)
            $table->decimal('weekend_price', 12, 2)->nullable();
            $table->time('open_time')->nullable();                 // hourly only
            $table->time('close_time')->nullable();                // hourly only; midnight is stored as 24:00:00
            $table->unsignedTinyInteger('min_hours')->nullable();
            $table->unsignedTinyInteger('max_hours')->nullable();
            $table->enum('down_payment_type', ['fixed', 'percent']);
            $table->decimal('down_payment_value', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('space_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->time('start_time');
            $table->time('end_time');                              // midnight is stored as 24:00:00
            $table->decimal('price', 12, 2);
            $table->decimal('weekend_price', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['space_id', 'name']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE spaces ADD CONSTRAINT chk_spaces_capacity CHECK (capacity_max >= capacity_min)');
            DB::statement("ALTER TABLE spaces ADD CONSTRAINT chk_spaces_down_payment_percent CHECK (down_payment_type <> 'percent' OR down_payment_value <= 100)");
            DB::statement('ALTER TABLE spaces ADD CONSTRAINT chk_spaces_down_payment_positive CHECK (down_payment_value > 0)');
            DB::statement('ALTER TABLE space_slots ADD CONSTRAINT chk_space_slots_time_order CHECK (end_time > start_time)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('space_slots');
        Schema::dropIfExists('spaces');
    }
};
