<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Where an owner wants to receive their money.
        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('method', ['bank', 'bkash', 'nagad']);
            $table->string('account_name');
            $table->string('account_number', 30);
            $table->string('bank_name')->nullable();
            $table->string('branch')->nullable();
            $table->string('routing_number', 9)->nullable();
            $table->timestamps();
        });

        // Ayojon → owner: the down payment of one booking.
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['on_hold', 'ready', 'paid', 'cancelled'])->default('on_hold');
            $table->date('release_on');                              // becomes "ready" on this day
            $table->string('paid_to')->nullable();                   // copy of the account the money went to
            $table->string('transaction_id', 100)->nullable();
            $table->string('note')->nullable();                      // why the amount changed
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'release_on']);
            $table->index(['owner_id', 'status']);
        });

        // Owner → Ayojon: the commission of one completed booking.
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('reference', 32)->unique();               // ours, sent to Stripe
            $table->decimal('amount', 12, 2);
            $table->date('due_on');                                  // last day to pay
            $table->enum('status', ['unpaid', 'paid', 'waived'])->default('unpaid');
            $table->enum('method', ['stripe', 'bank', 'bkash', 'nagad'])->nullable();
            $table->string('transaction_id', 100)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('session_id')->nullable();                // the open Stripe page
            $table->unsignedInteger('attempt')->default(1);          // goes up when a page closes without payment
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status', 'due_on']);
            $table->index(['status', 'due_on']);
        });

        $this->addForExistingBookings();
    }

    /** Bookings confirmed before payouts existed. */
    private function addForExistingBookings(): void
    {
        $setting = fn (string $key, int $default) => (int) (DB::table('platform_settings')->where('key', $key)->value('value') ?? $default);
        $releaseDays = $setting('payout_release_days_after_event', 1);
        $dueDays = $setting('commission_due_days_after_event', 7);

        DB::table('bookings')->join('venues', 'venues.id', '=', 'bookings.venue_id')->whereIn('bookings.status', ['confirmed', 'completed'])
            ->select('bookings.*', 'venues.owner_id')->orderBy('bookings.id')->get()
            ->each(function (object $booking) use ($releaseDays, $dueDays) {
                $row = ['booking_id' => $booking->id, 'owner_id' => $booking->owner_id, 'created_at' => now(), 'updated_at' => now()];
                if ($booking->owner_payout_amount > 0) {
                    DB::table('payouts')->insert([...$row, 'amount' => $booking->owner_payout_amount,
                        'release_on' => Carbon::parse($booking->booking_date)->addDays($releaseDays)->toDateString()]);
                }
                if ($booking->status === 'completed' && $booking->commission_amount > 0) {
                    DB::table('commissions')->insert([...$row, 'amount' => $booking->commission_amount, 'reference' => 'CM-'.Str::upper(Str::random(16)),
                        // Owners get the full time to pay, also for events that are long over.
                        'due_on' => Carbon::parse($booking->booking_date)->max(today())->addDays($dueDays)->toDateString()]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('payout_accounts');
    }
};
