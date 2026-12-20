<?php

namespace App\Console\Commands;

use App\Actions\Payments\PayCommission;
use App\Models\Commission;
use App\Notifications\OwnerMoneyUpdate;
use App\Services\Stripe\StripeException;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Every minute (routes/console.php):
 *  - asks Stripe about payment pages of owners who didn't come back
 *  - by day, reminds owners: 2 days before the due date, when it has passed, and then every week
 */
class ProcessCommissions extends Command
{
    protected $signature = 'commissions:process';

    protected $description = 'Check open commission payments and remind owners';

    public function handle(PayCommission $action): int
    {
        $this->checkOpenPages($action);
        if (now()->hour >= 9 && now()->hour < 20) {
            $this->remind();
        }

        return self::SUCCESS;
    }

    private function checkOpenPages(PayCommission $action): void
    {
        $open = Commission::unpaid()->whereNotNull('session_id')
            ->where('updated_at', '<=', now()->subMinutes(3))
            ->orderBy('updated_at')->limit(30)->get();

        foreach ($open as $commission) {
            try {
                $action->check($commission);
            } catch (StripeException $e) {
                $this->warn($e->getMessage());
                if (! $e->isRefusal()) {
                    break; // no point in waiting for every page while Stripe is down
                }
            }
        }
    }

    private function remind(): void
    {
        Commission::unpaid()->whereDate('due_on', '<=', today()->addDays(2))->with(['owner', 'booking'])->orderBy('due_on')->get()
            ->groupBy('owner_id')
            ->filter(fn (Collection $owed) => $owed->contains(fn (Commission $c) => $c->reminded_at === null
                || ($c->isOverdue() && ($c->reminded_at->lt($c->due_on->copy()->addDay()) || $c->reminded_at->lte(now()->subWeek())))))
            ->each(function (Collection $owed) {
                // First, so a mail problem can't send the same reminder every minute.
                Commission::whereKey($owed->modelKeys())->update(['reminded_at' => now()]);
                $total = taka($owed->sum('amount'));
                $overdue = $owed->contains(fn (Commission $c) => $c->isOverdue());

                rescue(fn () => $owed->first()->owner->notify(new OwnerMoneyUpdate(
                    $overdue ? 'Your commission is overdue' : 'Your commission is due soon',
                    [
                        $overdue ? "You owe $total commission, and the due date has passed. Your venues are hidden until it is paid." : "Please pay $total commission soon.",
                        ...$owed->map(fn (Commission $c) => $c->booking->booking_code.': '.taka($c->amount).', due '.$c->due_on->format('j M Y')),
                    ],
                )));
            });
    }
}
