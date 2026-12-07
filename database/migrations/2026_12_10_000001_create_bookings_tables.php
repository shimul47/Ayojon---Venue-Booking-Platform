<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code', 20)->unique();           // AJ-2026-000123
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->foreignId('space_id')->constrained()->restrictOnDelete();
            $table->foreignId('slot_id')->nullable()->constrained('space_slots')->nullOnDelete();
            $table->date('booking_date');
            $table->time('start_time');
            $table->time('end_time');                                // midnight is stored as 24:00:00
            $table->boolean('is_full_day')->default(false);
            $table->unsignedInteger('guest_count');
            $table->string('event_type', 100)->nullable();
            $table->text('customer_note')->nullable();
            $table->boolean('is_weekend')->default(false);

            // Money, copied when the booking is made so later price changes never alter it.
            $table->decimal('unit_price', 12, 2);
            $table->decimal('billable_units', 6, 2)->default(1);     // hours for hourly spaces
            $table->decimal('total_price', 12, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('commission_amount', 12, 2);              // owner pays this after the event
            $table->decimal('down_payment_amount', 12, 2);
            $table->unsignedBigInteger('coupon_id')->nullable()->index(); // foreign key added with coupons (Phase 8)
            $table->decimal('coupon_discount', 12, 2)->default(0);
            $table->decimal('amount_paid_online', 12, 2)->default(0);
            $table->decimal('owner_payout_amount', 12, 2);            // = down payment (agreed rule change)
            $table->decimal('balance_due_at_venue', 12, 2);

            $table->enum('status', ['pending', 'approved', 'confirmed', 'completed', 'rejected', 'expired', 'cancelled'])->default('pending');
            $table->enum('expiry_reason', ['owner_no_response', 'payment_timeout'])->nullable();
            $table->dateTime('respond_by');
            $table->timestamp('approved_at')->nullable();
            $table->dateTime('pay_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->enum('balance_status', ['unpaid', 'paid'])->default('unpaid');
            $table->timestamp('balance_paid_at')->nullable();
            $table->timestamps();

            $table->index(['space_id', 'booking_date']);
            $table->index(['venue_id', 'status', 'booking_date']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'respond_by']);
            $table->index(['status', 'pay_by']);
        });

        Schema::create('booking_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // chk_bookings_dp_covers_commission from the original SQL is left out on purpose:
            // commission is paid by the owner after the event, not taken from the down payment.
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT chk_bookings_coupon_within_dp CHECK (coupon_discount >= 0 AND coupon_discount <= down_payment_amount)');
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT chk_bookings_dp_within_total CHECK (down_payment_amount <= total_price)');
            DB::statement('ALTER TABLE bookings ADD CONSTRAINT chk_bookings_time_order CHECK (end_time > start_time)');

            // The occupancy lock rows of a booking (Phase 6 table) now point to it.
            Schema::table('space_occupancies', function (Blueprint $table) {
                $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('space_occupancies', fn (Blueprint $table) => $table->dropForeign(['booking_id']));
        }
        Schema::dropIfExists('booking_status_histories');
        Schema::dropIfExists('bookings');
    }
};
