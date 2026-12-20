<?php

namespace App\Http\Controllers;

use App\Actions\Payments\ApplyCoupon;
use App\Actions\Payments\PayDownPayment;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Stripe\StripeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    private const AMOUNT_CHANGED = 'The amount changed, so the open payment page was closed';

    public function store(Booking $booking, PayDownPayment $action): RedirectResponse
    {
        Gate::authorize('pay', $booking);

        try {
            if ((float) $booking->amount_paid_online <= 0) { // a coupon covers the whole down payment
                $action->closeOpen($booking, self::AMOUNT_CHANGED);
                if ($booking->confirm('Down payment covered by a coupon')) {
                    $booking->notifyConfirmed();
                }
                $url = null;
            } else {
                $url = $action->start($booking);
            }
        } catch (StripeException $e) {
            report($e);

            return $this->show($booking)->with('error', 'We could not open the payment page right now. Please try again in a few minutes.');
        }

        return $url ? redirect()->away($url) : $this->show($booking)->with($this->result($booking));
    }

    /**
     * Stripe sends the customer back here after paying or going back.
     * Coming here proves nothing; check() asks Stripe what happened.
     */
    public function return(Booking $booking, PayDownPayment $action): RedirectResponse
    {
        Gate::authorize('view', $booking);

        try {
            $booking->payments()->open()->get()->each(fn (Payment $payment) => $action->check($payment));
        } catch (StripeException $e) {
            report($e); // payments:check asks again in a few minutes

            return $this->show($booking)->with('status', 'We are checking your payment. Please look here again in a few minutes.');
        }

        return $this->show($booking)->with($this->result($booking));
    }

    public function applyCoupon(Request $request, Booking $booking, ApplyCoupon $action, PayDownPayment $payments): RedirectResponse
    {
        Gate::authorize('pay', $booking);
        $code = $request->validate(['coupon' => ['required', 'string', 'max:30']], ['coupon.required' => 'Enter a coupon code.'])['coupon'];

        return $this->changeAmount($booking, $payments, function () use ($booking, $action, $code) {
            return 'Coupon added: you save '.taka($action->handle($booking, $code)->coupon_discount).'.';
        });
    }

    public function removeCoupon(Booking $booking, ApplyCoupon $action, PayDownPayment $payments): RedirectResponse
    {
        Gate::authorize('pay', $booking);

        return $this->changeAmount($booking, $payments, function () use ($booking, $action) {
            $action->remove($booking);

            return 'Coupon removed.';
        });
    }

    /** An open payment page shows the old amount, so it is closed first. */
    private function changeAmount(Booking $booking, PayDownPayment $payments, callable $change): RedirectResponse
    {
        try {
            $payments->closeOpen($booking, self::AMOUNT_CHANGED);
        } catch (StripeException $e) {
            report($e);

            return $this->show($booking)->with('error', 'We could not change the coupon right now. Please try again in a few minutes.');
        }

        return $this->show($booking)->with('status', $change());
    }

    private function show(Booking $booking): RedirectResponse
    {
        return redirect()->route('bookings.show', $booking);
    }

    /** @return array<string, string> flash message; the booking page itself explains the other cases */
    private function result(Booking $booking): array
    {
        return $booking->refresh()->status === BookingStatus::Confirmed ? ['status' => 'Your booking is confirmed. Thank you!'] : [];
    }
}
