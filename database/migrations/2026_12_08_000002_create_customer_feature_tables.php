<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['user_id', 'venue_id']);
        });

        // One saved search preset per user. Visitors keep the same fields in browser storage.
        Schema::create('customer_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('area', 100)->nullable();
            $table->foreignId('category_id')->nullable()->constrained('venue_categories')->nullOnDelete();
            $table->unsignedInteger('guest_count')->nullable();
            $table->decimal('min_budget', 12, 2)->nullable();
            $table->decimal('max_budget', 12, 2)->nullable();
            $table->enum('booking_mode', ['full_day', 'slot', 'hourly'])->nullable();
            $table->string('event_type', 100)->nullable();
            $table->json('amenity_ids')->nullable();
            $table->boolean('is_active')->default(true); // the "Show only matching venues" switch
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_presets');
        Schema::dropIfExists('wishlists');
    }
};
