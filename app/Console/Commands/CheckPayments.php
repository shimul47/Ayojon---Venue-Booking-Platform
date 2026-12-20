<?php

namespace App\Console\Commands;

use App\Actions\Payments\PayDownPayment;
use App\Models\Payment;
use App\Services\Stripe\StripeException;
use Illuminate\Console\Command;

/** Finds payments of customers who paid but never came back to the site, e.g. closed the browser. */
class CheckPayments extends Command
{
    protected $signature = 'payments:check';

    protected $description = 'Ask Stripe for the result of open payments';

    public function handle(PayDownPayment $action): int
    {
        $payments = Payment::open()
            ->where('created_at', '<=', now()->subMinutes(3))
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subMinutes(3)))
            ->orderBy('checked_at')->orderBy('id')->limit(30)->get();

        $checked = 0;
        foreach ($payments as $payment) {
            try {
                $action->check($payment);
                $checked++;
            } catch (StripeException $e) {
                $this->warn($e->getMessage());
                if (! $e->isRefusal()) {
                    break; // no point in waiting for every payment while Stripe is down
                }
            }
        }
        $this->info("Checked $checked of {$payments->count()} open payments.");

        return self::SUCCESS;
    }
}
