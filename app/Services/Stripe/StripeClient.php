<?php

namespace App\Services\Stripe;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Checkout: the customer pays on a page hosted by Stripe.
 * Docs: https://docs.stripe.com/api/checkout/sessions
 *
 * A session is "open" (can be paid), "complete" or "expired" (can never be paid any more).
 */
class StripeClient
{
    private const VERSION = '2024-06-20'; // fixed, so a change in the Stripe account can't change the answers

    /**
     * @param  string  $idempotencyKey  the same key never creates a second session
     *
     * @throws StripeException
     */
    public function createSession(array $params, string $idempotencyKey): array
    {
        return $this->send('post', 'checkout/sessions', $params, ['Idempotency-Key' => $idempotencyKey]);
    }

    /** @throws StripeException */
    public function session(string $id): array
    {
        return $this->send('get', "checkout/sessions/$id");
    }

    /**
     * Closes an open session, so it can't be paid any more. Stripe refuses when it is already complete or expired.
     *
     * @throws StripeException
     */
    public function expireSession(string $id): array
    {
        return $this->send('post', "checkout/sessions/$id/expire");
    }

    /**
     * @param  string  $idempotencyKey  the same key never refunds twice (Stripe remembers it for at least 24 hours)
     *
     * @throws StripeException
     */
    public function createRefund(array $params, string $idempotencyKey): array
    {
        return $this->send('post', 'refunds', $params, ['Idempotency-Key' => $idempotencyKey]);
    }

    /** @throws StripeException */
    public function refund(string $id): array
    {
        return $this->send('get', "refunds/$id");
    }

    /**
     * @return array[] all refunds of one payment
     *
     * @throws StripeException
     */
    public function refunds(string $paymentIntent): array
    {
        return $this->send('get', 'refunds', ['payment_intent' => $paymentIntent, 'limit' => 100])['data'] ?? [];
    }

    private function send(string $method, string $path, array $params = [], array $headers = []): array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new StripeException('Stripe is not set up: fill in STRIPE_SECRET in .env.');
        }

        try {
            $response = Http::baseUrl('https://api.stripe.com/v1')
                ->withToken($secret)->withHeaders(['Stripe-Version' => self::VERSION, ...$headers])
                // Also trust the system's certificates: PHP on Windows often comes without any of its own.
                ->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]])
                ->asForm()->acceptJson()->connectTimeout(5)->timeout(20)
                ->$method($path, $params);
        } catch (ConnectionException $e) {
            throw new StripeException('Stripe could not be reached: '.$e->getMessage());
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new StripeException('Stripe: '.($data['error']['message'] ?? 'no usable answer').' (HTTP '.$response->status().')', $response->status());
        }

        return $data;
    }
}
