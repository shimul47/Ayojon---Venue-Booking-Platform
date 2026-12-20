<?php

namespace App\Actions\Payments;

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Stripe\StripeClient;
use App\Services\Stripe\StripeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pays a booking's down payment through Stripe Checkout.
 *
 * Stripe takes the money on its own page, and the customer may never come back to our site. So:
 *   - check() asks Stripe for the real result: when the customer returns, and every few minutes (payments:check)
 *   - a booking has one open payment page at a time, and it closes at the payment deadline
 *   - the page is closed first when the booking is cancelled or its amount changes (closeOpen)
 *   - an unpaid booking doesn't expire while its page is open (Booking::mayStillBePaid())
 *   - money that still arrives for a booking that can't take it is kept as "review", never lost
 */
class PayDownPayment
{
    public function __construct(private StripeClient $stripe) {}

    /**
     * @return ?string the payment page, or null when the booking turns out to be paid already
     *
     * @throws StripeException
     */
    public function start(Booking $booking): ?string
    {
        foreach ($booking->payments()->open()->get() as $payment) {
            $session = $this->sync($payment);
            if (($session['status'] ?? null) === 'open' && $payment->amount === $booking->amount_paid_online) {
                return $session['url']; // continue on the same page instead of opening a second one
            }
        }
        $this->closeOpen($booking, 'A new payment page was opened');

        if ($booking->refresh()->customer->cannot('pay', $booking)) {
            return null;
        }

        $payment = $booking->payments()->create([
            'gateway' => 'stripe',
            'invoice_number' => $booking->booking_code.'-'.Str::upper(Str::random(8)),
            'amount' => $booking->amount_paid_online,
        ]);

        try {
            $session = $this->stripe->createSession($this->sessionParams($booking, $payment), $payment->invoice_number);
        } catch (StripeException $e) {
            $this->fail($payment, 'The payment page could not be opened'); // the customer never got a page to pay on
            throw $e;
        }

        if (! Payment::whereKey($payment->id)->open()->update(['session_id' => $session['id']])) {
            $this->stripe->expireSession($session['id']); // the booking was cancelled or changed a moment ago

            return null;
        }

        return $session['url'];
    }

    /**
     * Ask Stripe for the result of a payment and act on it.
     *
     * @throws StripeException when Stripe can't say what happened
     */
    public function check(Payment $payment): Payment
    {
        $this->sync($payment);

        return $payment->refresh();
    }

    /**
     * Makes sure nothing more can be paid on the booking's open pages. If one was just paid, the booking is
     * confirmed instead, so look at its status afterwards.
     *
     * @throws StripeException
     */
    public function closeOpen(Booking $booking, string $reason): void
    {
        foreach ($booking->payments()->open()->get() as $payment) {
            if (($this->sync($payment)['status'] ?? null) !== 'open') {
                continue;
            }

            try {
                $this->stripe->expireSession($payment->session_id);
                $this->fail($payment, $reason);
            } catch (StripeException $e) {
                // Paid or expired between the two requests? Then it isn't open any more.
                if (! $e->isRefusal() || ($this->sync($payment)['status'] ?? null) === 'open') {
                    throw $e;
                }
            }
        }
    }

    /** @return ?array the Stripe session, after recording its result; null when there is none */
    private function sync(Payment $payment): ?array
    {
        if ($payment->status->isSettled()) {
            return null;
        }
        if ($payment->session_id === null) {
            $this->fail($payment, 'The payment page could not be opened');

            return null;
        }

        $askedAt = now();
        try {
            $session = $this->stripe->session($payment->session_id);
        } catch (StripeException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            $this->fail($payment, 'The payment page no longer exists'); // e.g. the Stripe account was changed

            return null;
        }

        match (true) {
            ($session['payment_status'] ?? null) === 'paid' => $this->settle($payment, $session),
            ($session['status'] ?? null) === 'expired' => $this->fail($payment, 'The payment page expired'),
            default => Payment::whereKey($payment->id)->open()->update(['checked_at' => $askedAt]),
        };

        return $session;
    }

    private function sessionParams(Booking $booking, Payment $payment): array
    {
        $returnUrl = route('bookings.payment.return', $booking);

        // Open until the payment deadline. Stripe allows 30 minutes to 24 hours.
        $closesAt = $booking->pay_by->max(now()->addMinutes(35))->min(now()->addHours(23));

        return [
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'bdt',
                    'unit_amount' => $this->paisa($payment),
                    'product_data' => [
                        'name' => 'Down payment for '.$booking->venue->name,
                        'description' => $booking->booking_code.' · '.$booking->space->name.' · '.$booking->whenLabel(),
                    ],
                ],
            ]],
            'client_reference_id' => $payment->invoice_number,
            'customer_email' => $booking->customer->email,
            'payment_intent_data' => ['description' => 'Down payment '.$booking->booking_code, 'metadata' => ['booking' => $booking->booking_code]],
            'expires_at' => $closesAt->getTimestamp(),
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
        ];
    }

    /** The customer's money has arrived: confirm the booking if it can still take it. */
    private function settle(Payment $payment, array $session): void
    {
        $matches = ($session['client_reference_id'] ?? null) === $payment->invoice_number
            && ($session['currency'] ?? null) === 'bdt'
            && ($session['amount_total'] ?? null) === $this->paisa($payment);

        $confirmed = DB::transaction(function () use ($payment, $session, $matches): ?Booking {
            // Always the booking first, like Booking::transition().
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status->isSettled()) {
                return null; // settled by another request a moment ago
            }

            $trxId = $session['payment_intent'] ?? null;
            $problem = match (true) {
                ! $matches => 'The amount or details at Stripe differ from what we asked for',
                $locked->amount !== $booking->amount_paid_online => 'The amount to pay changed while the payment page was open',
                ! $booking->confirm('Down payment of '.taka($locked->amount).' paid online') => 'Paid when the booking was already '.$booking->status->value,
                default => null,
            };

            $locked->forceFill([
                'status' => $problem === null ? PaymentStatus::Completed : PaymentStatus::Review,
                'gateway_trx_id' => $trxId,
                'failure_reason' => $problem,
                'checked_at' => now(),
                'paid_at' => now(),
            ])->save();

            if ($problem !== null) {
                Log::critical('A payment needs a manual check: '.$problem, ['payment_id' => $locked->id, 'booking' => $booking->booking_code]);

                return null;
            }

            return $booking;
        });

        $confirmed?->notifyConfirmed();
    }

    /** Only an open payment: one that arrived in the meantime is never overwritten. */
    private function fail(Payment $payment, string $reason): void
    {
        Payment::whereKey($payment->id)->open()
            ->update(['status' => PaymentStatus::Failed, 'failure_reason' => $reason, 'checked_at' => now()]);
    }

    /** Stripe counts in the smallest unit: ৳9,000.00 is 900000. */
    private function paisa(Payment $payment): int
    {
        return (int) round((float) $payment->amount * 100);
    }
}
