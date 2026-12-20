<?php

namespace App\Console\Commands;

use App\Actions\Payments\RefundPayment;
use App\Enums\RefundStatus;
use App\Models\Refund;
use App\Services\Stripe\StripeException;
use Illuminate\Console\Command;

/** Refunds Stripe didn't get yet (it was unreachable), or is still working on. Finished ones are looked at once a day for 30 days. */
class ProcessRefunds extends Command
{
    protected $signature = 'refunds:process';

    protected $description = 'Send waiting refunds to Stripe and ask for their result';

    public function handle(RefundPayment $action): int
    {
        $refunds = Refund::where('status', RefundStatus::Pending)
            ->where('created_at', '<=', now()->subMinute()) // the request that made it sends it first
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subMinutes(3)))
            ->orderBy('checked_at')->orderBy('id')->limit(30)->get();

        $finished = Refund::where('status', RefundStatus::Succeeded)
            ->where('refunded_at', '>', now()->subDays(30))->where('checked_at', '<=', now()->subDay())
            ->orderBy('checked_at')->limit(30)->get();

        $handled = 0;
        foreach ($refunds->concat($finished) as $refund) {
            try {
                $refund->status === RefundStatus::Pending ? $action->send($refund) : $action->recheck($refund);
                $handled++;
            } catch (StripeException $e) {
                $this->warn($e->getMessage());
                if (! $e->isRefusal()) {
                    break; // no point in waiting for every refund while Stripe is down
                }
            }
        }
        $this->info("Handled $handled of {$refunds->count()} waiting and {$finished->count()} finished refunds.");

        return self::SUCCESS;
    }
}
