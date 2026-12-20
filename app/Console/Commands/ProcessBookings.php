<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Enums\ExpiryReason;
use App\Models\Booking;
use Illuminate\Console\Command;

/**
 * Runs every minute (routes/console.php):
 *  - pending requests the owner didn't answer by respond_by → expired (owner_no_response)
 *  - approved bookings not paid by pay_by → expired (payment_timeout), unless a payment may still arrive
 *  - confirmed bookings whose event date has passed → completed
 * Expired bookings free their time.
 */
class ProcessBookings extends Command
{
    protected $signature = 'bookings:process';
    protected $description = 'Expire unanswered or unpaid booking requests and complete past bookings';
    public function handle(): int
    {
        $noAnswer = $this->each(
            Booking::where('status', BookingStatus::Pending)->where('respond_by', '<=', now()),
            fn (Booking $b) => $b->expire(ExpiryReason::OwnerNoResponse),
        );
        $notPaid = $this->each(
            Booking::where('status', BookingStatus::Approved)->where('pay_by', '<=', now()),
            fn (Booking $b) => ! $b->mayStillBePaid() && $b->expire(ExpiryReason::PaymentTimeout),
        );
        $completed = $this->each(
            Booking::where('status', BookingStatus::Confirmed)->whereDate('booking_date', '<', today()),
            fn (Booking $b) => $b->complete(),
        );
        $this->info("Expired: $noAnswer not answered, $notPaid not paid. Completed: $completed.");
        return self::SUCCESS;
    }

    private function each($query, callable $change): int
    {
        $count = 0;
        $query->with(['venue.owner', 'customer', 'space'])->lazyById(100)->each(function (Booking $booking) use ($change, &$count) {
            $count += $change($booking) ? 1 : 0;
        });

        return $count;
    }
}
