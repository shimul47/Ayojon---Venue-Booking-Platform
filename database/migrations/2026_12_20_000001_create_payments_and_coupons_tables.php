<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per attempt to pay a booking's down payment.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 20)->default('stripe');
            $table->string('invoice_number', 32)->unique();          // our reference at Stripe: AJ-2026-000123-X7K2QPAB
            $table->string('session_id')->nullable()->unique();      // Stripe Checkout session, cs_…
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['initiated', 'completed', 'failed', 'review'])->default('initiated');
            $table->string('gateway_trx_id', 100)->nullable()->unique(); // Stripe payment, pi_…
            $table->string('failure_reason')->nullable();
            $table->timestamp('checked_at')->nullable();              // last time we asked Stripe
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
            $table->index(['status', 'checked_at']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();                    // always upper case
            $table->string('description')->nullable();
            $table->enum('type', ['fixed', 'percent']);
            $table->decimal('value', 12, 2);
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->decimal('min_booking_total', 12, 2)->nullable();
            $table->foreignId('venue_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('venue_categories')->restrictOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();                     // last valid day
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->foreign('coupon_id')->references('id')->on('coupons')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('bookings', fn (Blueprint $table) => $table->dropForeign(['coupon_id']));
        }
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('payments');
    }
};
