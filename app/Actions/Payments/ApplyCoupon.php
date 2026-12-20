<?php

namespace App\Actions\Payments;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Coupon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Puts a coupon on an approved, unpaid booking. Only the amount paid online changes. */
class ApplyCoupon
{
    /** @throws ValidationException */
    public function handle(Booking $booking, string $code): Booking
    {
        return DB::transaction(function () use ($booking, $code) {
            // Locking the coupon makes two customers queue up for its last use.
            $coupon = Coupon::where('code', mb_strtoupper(trim($code)))->lockForUpdate()->first();
            $locked = $this->lock($booking);

            if ($problem = $coupon ? $coupon->problemFor($locked) : 'This coupon code does not exist.') {
                $this->fail($problem);
            }

            return $this->save($locked, $coupon->id, $coupon->discountFor($locked));
        });
    }

    /** @throws ValidationException */
    public function remove(Booking $booking): Booking
    {
        return DB::transaction(fn () => $this->save($this->lock($booking), null, 0));
    }

    private function lock(Booking $booking): Booking
    {
        $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== BookingStatus::Approved || $locked->payments()->inReview()->exists()) {
            $this->fail('The coupon can no longer be changed on this booking.');
        }

        return $locked;
    }

    private function save(Booking $booking, ?int $couponId, float $discount): Booking
    {
        $booking->update([
            'coupon_id' => $couponId,
            'coupon_discount' => $discount,
            'amount_paid_online' => round((float) $booking->down_payment_amount - $discount, 2),
        ]);

        return $booking;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['coupon' => $message]);
    }
}
