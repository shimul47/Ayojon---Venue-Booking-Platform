<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete(); // one review per booking
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating');                   // 1 to 5
            $table->text('comment');
            $table->enum('status', ['visible', 'removed'])->default('visible');

            $table->text('owner_reply')->nullable();                 // one public reply
            $table->timestamp('replied_at')->nullable();

            // The venue's owner can report a review once; an admin then keeps or removes it.
            $table->enum('report_status', ['open', 'kept', 'removed'])->nullable();
            $table->string('report_reason')->nullable();
            $table->timestamp('reported_at')->nullable();

            $table->string('removal_reason')->nullable();            // shown to the customer
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();

            $table->index(['venue_id', 'status', 'created_at']);
            $table->index(['report_status', 'reported_at']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
