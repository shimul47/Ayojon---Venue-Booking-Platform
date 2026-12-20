<?php

namespace App\Console\Commands;

use App\Enums\PayoutStatus;
use App\Models\Payout;
use Illuminate\Console\Command;

class ReleasePayouts extends Command
{
    protected $signature = 'payouts:release';

    protected $description = 'Make payouts ready to pay once their release date has come';

    public function handle(): int
    {
        $count = Payout::where('status', PayoutStatus::OnHold)->whereDate('release_on', '<=', today())
            ->update(['status' => PayoutStatus::Ready]);
        $this->info("Released $count payouts.");

        return self::SUCCESS;
    }
}
