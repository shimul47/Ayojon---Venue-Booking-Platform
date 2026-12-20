<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * From now on the commission is kept from the down payment (see RequestBooking::quote). Payouts are always
 * ready after the event, so the setting to pay owners as soon as a booking is confirmed goes.
 * Existing bookings keep their terms: nothing in them changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_settings')->where('key', 'payout_release_trigger')->delete();
        DB::table('platform_settings')->where('key', 'payout_release_days_after_event')->where('value', '0')->update(['value' => '1']);
        Settings::flush();
    }

    public function down(): void
    {
        DB::table('platform_settings')->insertOrIgnore([
            'key' => 'payout_release_trigger', 'value' => 'after_event', 'type' => 'string', 'group' => 'money',
            'description' => 'on_confirmation or after_event', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
