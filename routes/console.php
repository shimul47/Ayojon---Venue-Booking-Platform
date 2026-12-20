<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Booking deadlines (expire unanswered/unpaid requests, complete past bookings).
// Locally: run "php artisan schedule:work" in a second terminal.
Schedule::command('bookings:process')->everyMinute()->withoutOverlapping();

// Payments of customers who didn't come back from the payment page.
Schedule::command('payments:check')->everyMinute()->withoutOverlapping();

// Owners' money: payouts become ready after the event; commission payments and reminders.
Schedule::command('payouts:release')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('commissions:process')->everyMinute()->withoutOverlapping();

// Refunds that couldn't be sent at once, or that Stripe is still working on.
Schedule::command('refunds:process')->everyMinute()->withoutOverlapping();
