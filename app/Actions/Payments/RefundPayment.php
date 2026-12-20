<?php

namespace App\Actions\Payments;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\BookingUpdate;
use App\Services\Stripe\StripeClient;
use App\Services\Stripe\StripeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends money back through Stripe, in two steps:
 *   1. request() saves the refund, so it can't get lost
 *   2. send() gives it to Stripe. If Stripe can't be reached, refunds:process tries again until it knows the result
 *
 * Amounts here are in paisa (৳1 = 100), so they can be compared exactly.
 */
class RefundPayment
{
    public function __construct(private StripeClient $stripe) {}

    /**
     * @param  int  $expected  what could be refunded when the user decided; if that has changed, nothing happens
     */
    public function request(Payment $payment, int $paisa, int $expected, string $reason, ?User $by): ?Refund
    {
        return DB::transaction(function () use ($payment, $paisa, $expected, $reason, $by): ?Refund {
            // Always the booking first, like Booking::transition().
            Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $left = $locked->refundablePaisa();
            if ($paisa <= 0 || $paisa > $left || $left !== $expected) {
                return null;
            }

            $refund = $locked->refunds()->create([
                'reference' => 'RF-'.Str::upper(Str::random(16)),
                'amount' => number_format($paisa / 100, 2, '.', ''),
                'reason' => Str::limit($reason, 250),
                'requested_by' => $by?->id,
            ]);
            if ($paisa === $left) {
                $locked->forceFill(['needs_attention' => false])->save(); // all the money goes back: nothing left to decide
            }

            return $refund;
        });
    }

    /**
     * The customer (or an admin) cancels a paid booking. Cancelling and saving the refund happen together.
     *
     * @param  ?int  $expected  the refund the customer agreed to; null when an admin gives everything back
     * @return ?int the refund in paisa, or null when the booking or the refund changed in the meantime
     */
    public function cancelBooking(Booking $booking, User $by, ?string $reason, ?int $expected): ?int
    {
        $refunds = DB::transaction(function () use ($booking, $by, $reason, $expected): ?array {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $offer = $locked->refundOffer();
            if ($expected !== null && $expected !== $offer['paisa']) {
                return null;
            }
            $percent = $expected === null ? 100.0 : $offer['percent'];
            if (! $locked->cancelPaid($by, $reason)) {
                return null;
            }

            $note = $expected === null
                ? 'The booking was cancelled by '.config('app.name').($reason ? ': '.$reason : '')
                : sprintf('Cancelled %d %s before the event: %s%% back', $offer['days'], Str::plural('day', $offer['days']), $percent);

            $refunds = [];
            foreach ($locked->payments()->where('status', PaymentStatus::Completed)->get() as $payment) {
                $left = $payment->refundablePaisa();
                $refunds[] = $this->request($payment, Booking::percentOf($left, $percent), $left, $note, $by);
            }

            // What the customer doesn't get back is for the owner, who lost the date.
            $kept = $locked->payments()->where('status', PaymentStatus::Completed)->get()->sum(fn (Payment $payment) => $payment->refundablePaisa());
            Payout::afterCancelling($locked, $kept);

            return array_filter($refunds);
        });

        $booking->refresh();
        if ($refunds === null) {
            return null;
        }

        foreach ($refunds as $refund) {
            $this->trySend($refund);
        }
        rescue(fn () => $booking->notifyCancelled()); // all is done; a mail problem must not look like a failure

        return (int) array_sum(array_map(fn (Refund $refund) => $refund->paisa(), $refunds));
    }

    /**
     * A bank can still reject a refund days after Stripe called it succeeded, e.g. when the card was closed.
     *
     * @throws StripeException
     */
    public function recheck(Refund $refund): void
    {
        $result = $this->stripe->refund($refund->gateway_refund_id);
        Refund::whereKey($refund->id)->update(['checked_at' => now()]);
        if (in_array($result['status'] ?? null, ['failed', 'canceled'], true)) {
            $this->fail($refund, $this->rejection($result));
        }
    }

    /** Like send(), but when Stripe can't be reached the scheduler takes over. */
    public function trySend(Refund $refund): Refund
    {
        try {
            $this->send($refund);
        } catch (StripeException $e) {
            report($e);
        }

        return $refund->refresh();
    }

    /**
     * Give the refund to Stripe, or ask how it is going.
     *
     * @throws StripeException when the result isn't known yet; the refund stays pending
     */
    public function send(Refund $refund): void
    {
        $refund->refresh();
        if ($refund->status !== RefundStatus::Pending) {
            return;
        }

        $triedBefore = $refund->checked_at !== null;
        $this->pending($refund)->update(['checked_at' => now()]); // before asking, in case we crash right after it

        try {
            $result = match (true) {
                $refund->gateway_refund_id !== null => $this->stripe->refund($refund->gateway_refund_id),
                // Stripe forgets idempotency keys after a day, so first look if an earlier try arrived after all.
                $triedBefore => $this->findAtStripe($refund) ?? $this->create($refund),
                default => $this->create($refund),
            };
        } catch (StripeException $e) {
            if (! in_array($e->status, [400, 402, 404], true)) {
                throw $e; // not reachable, busy or a wrong key: says nothing about this refund
            }
            $this->fail($refund, $e->getMessage());

            return;
        }

        match ($result['status'] ?? null) {
            'succeeded' => $this->succeed($refund, $result['id']),
            'failed', 'canceled' => $this->fail($refund, $this->rejection($result), $result['id']),
            default => $this->pending($refund)->update(['gateway_refund_id' => $result['id']]),
        };
    }

    private function rejection(array $result): string
    {
        return 'The bank did not accept the refund'.(isset($result['failure_reason']) ? ' ('.$result['failure_reason'].')' : '');
    }

    private function create(Refund $refund): array
    {
        return $this->stripe->createRefund([
            'payment_intent' => $refund->payment->gateway_trx_id,
            'amount' => $refund->paisa(),
            'metadata' => ['refund' => $refund->reference],
        ], $refund->reference);
    }

    private function findAtStripe(Refund $refund): ?array
    {
        return collect($this->stripe->refunds($refund->payment->gateway_trx_id))
            ->first(fn (array $found) => ($found['metadata']['refund'] ?? null) === $refund->reference);
    }

    private function succeed(Refund $refund, string $id): void
    {
        $changed = $this->pending($refund)
            ->update(['status' => RefundStatus::Succeeded, 'gateway_refund_id' => $id, 'refunded_at' => now()]);

        if ($changed) {
            $booking = $refund->refresh()->payment->booking;
            // The money is on its way; a mail problem must not look like a failed refund.
            rescue(fn () => $booking->customer->notify(new BookingUpdate($booking, 'refunded', $refund)));
        }
    }

    private function fail(Refund $refund, string $reason, ?string $id = null): void
    {
        DB::transaction(function () use ($refund, $reason, $id) {
            $changed = Refund::whereKey($refund->id)->where('status', '!=', RefundStatus::Failed)->update([
                'status' => RefundStatus::Failed, 'failure_reason' => Str::limit($reason, 250),
                'gateway_refund_id' => $id ?? $refund->gateway_refund_id,
            ]);
            if ($changed) {
                Payment::whereKey($refund->payment_id)->update(['needs_attention' => true]);
                Log::error('A refund failed: '.$reason, ['refund_id' => $refund->id, 'payment_id' => $refund->payment_id]);
            }
        });
    }

    /** Only while it is pending, so two requests can't both finish it. */
    private function pending(Refund $refund)
    {
        return Refund::whereKey($refund->id)->where('status', RefundStatus::Pending);
    }
}
