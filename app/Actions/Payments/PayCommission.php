<?php

namespace App\Actions\Payments;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Services\Stripe\StripeClient;
use App\Services\Stripe\StripeException;
use Illuminate\Support\Facades\Log;

/**
 * An owner pays a commission through Stripe Checkout.
 *
 * A commission has one open page at a time: its idempotency key is "reference-attempt", and the attempt only
 * goes up after the page has closed. So clicking twice opens the same page and can't be paid twice.
 */
class PayCommission
{
    public function __construct(private StripeClient $stripe) {}

    /**
     * @return ?string the payment page, or null when nothing has to be paid any more
     *
     * @throws StripeException
     */
    public function start(Commission $commission): ?string
    {
        $session = $this->check($commission);
        if (($session['status'] ?? null) === 'open') {
            return $session['url'];
        }
        if ($commission->refresh()->status !== CommissionStatus::Unpaid) {
            return null;
        }

        $session = $this->stripe->createSession($this->sessionParams($commission), $commission->reference.'-'.$commission->attempt);
        if (! $this->unpaid($commission)->where('attempt', $commission->attempt)->update(['session_id' => $session['id'], 'checked_at' => null])) {
            $this->stripe->expireSession($session['id']); // settled another way a moment ago

            return null;
        }

        return $session['url'];
    }

    /**
     * Ask Stripe how the open page is doing, and record the result.
     *
     * @return ?array the Stripe session; null when there is none
     *
     * @throws StripeException
     */
    public function check(Commission $commission): ?array
    {
        $commission->refresh();
        if ($commission->status !== CommissionStatus::Unpaid || $commission->session_id === null) {
            return null;
        }

        try {
            $session = $this->stripe->session($commission->session_id);
        } catch (StripeException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            $this->closed($commission); // e.g. the Stripe account was changed

            return null;
        }

        match (true) {
            ($session['payment_status'] ?? null) === 'paid' => $this->paid($commission, $session),
            ($session['status'] ?? null) === 'expired' => $this->closed($commission),
            default => $this->unpaid($commission)->update(['checked_at' => now()]),
        };

        return $session;
    }

    /**
     * Makes sure nothing more can be paid online, before an admin records another payment. If the owner
     * just paid, the commission is paid afterwards.
     *
     * @throws StripeException
     */
    public function close(Commission $commission): void
    {
        if (($this->check($commission)['status'] ?? null) !== 'open') {
            return;
        }

        try {
            $this->stripe->expireSession($commission->session_id);
            $this->closed($commission);
        } catch (StripeException $e) {
            // Paid or expired between the two requests? Then it isn't open any more.
            if (! $e->isRefusal() || ($this->check($commission)['status'] ?? null) === 'open') {
                throw $e;
            }
        }
    }

    /** No expiry time here: the request must be exactly the same when it is sent again. Stripe closes it after 24 hours. */
    private function sessionParams(Commission $commission): array
    {
        $returnUrl = route('owner.commissions.return', $commission);

        return [
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'bdt',
                    'unit_amount' => to_paisa($commission->amount),
                    'product_data' => ['name' => config('app.name').' commission for '.$commission->booking->booking_code],
                ],
            ]],
            'client_reference_id' => $commission->reference,
            'customer_email' => $commission->owner->email,
            'payment_intent_data' => ['description' => 'Commission '.$commission->booking->booking_code, 'metadata' => ['commission' => $commission->reference]],
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
        ];
    }

    private function paid(Commission $commission, array $session): void
    {
        $trxId = $session['payment_intent'] ?? null;
        $matches = ($session['client_reference_id'] ?? null) === $commission->reference
            && ($session['currency'] ?? null) === 'bdt'
            && ($session['amount_total'] ?? null) === to_paisa($commission->amount);

        if (! $matches) {
            $this->unpaid($commission)->update(['session_id' => null, 'attempt' => $commission->attempt + 1, 'note' => "Check Stripe payment $trxId: its amount or details are different"]);
        }
        $settled = $matches && $commission->settle(CommissionStatus::Paid, ['method' => 'stripe', 'transaction_id' => $trxId, 'paid_at' => now()]);

        // Not a problem when another request just recorded this same payment.
        if (! $settled && $commission->fresh()->transaction_id !== $trxId) {
            Log::critical('A commission payment needs a manual check.', ['commission_id' => $commission->id, 'stripe_payment' => $trxId]);
        }
    }

    private function closed(Commission $commission): void
    {
        $this->unpaid($commission)->where('attempt', $commission->attempt)
            ->update(['session_id' => null, 'attempt' => $commission->attempt + 1, 'checked_at' => null]);
    }

    private function unpaid(Commission $commission)
    {
        return Commission::whereKey($commission->id)->unpaid();
    }
}
