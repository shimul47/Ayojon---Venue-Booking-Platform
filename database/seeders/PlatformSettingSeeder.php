<?php

namespace Database\Seeders;

use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['commission_rate', '5.00', 'decimal', 'money', 'Commission % of the total booking price that the owner pays the platform'],
            ['commission_due_days_after_event', '7', 'integer', 'money', 'Days after the event date the owner must pay the commission; overdue owners have their venues hidden'],
            ['owner_response_hours', '24', 'integer', 'booking', 'Hours an owner has to approve/reject before the request expires'],
            ['payment_window_hours', '12', 'integer', 'booking', 'Hours a customer has to pay the down payment after approval'],
            ['weekend_days', '[5,6]', 'json', 'booking', 'Weekend days (0=Sun ... 6=Sat); Friday and Saturday by default'],
            ['occupancy_unit_minutes', '30', 'integer', 'booking', 'Size of one space_occupancies unit (do not change after launch)'],
            ['payout_release_trigger', 'after_event', 'string', 'money', 'on_confirmation or after_event'],
            ['payout_release_days_after_event', '1', 'integer', 'money', 'Days after the event date a payout becomes ready'],
            ['currency', 'BDT', 'string', 'general', 'Platform currency'],
            ['support_email', 'support@example.com', 'string', 'general', 'Shown in emails and the footer'],
        ];

        foreach ($settings as [$key, $value, $type, $group, $description]) {
            PlatformSetting::updateOrCreate(
                ['key' => $key],
                compact('value', 'type', 'group', 'description'),
            );
        }
    }
}
