<?php

namespace Database\Seeders;

use App\Models\RefundPolicyRule;
use Illuminate\Database\Seeder;

class RefundPolicySeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [7, 100, '7 or more days before the event'],
            [3, 50, '3 to 6 days before the event'],
            [0, 0, 'Less than 3 days before the event'],
        ];

        foreach ($rules as [$days, $percent, $label]) {
            RefundPolicyRule::updateOrCreate(['min_days_before' => $days], ['refund_percent' => $percent, 'label' => $label]);
        }
    }
}
