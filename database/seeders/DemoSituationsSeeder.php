<?php

namespace Database\Seeders;

use App\Actions\Bookings\RequestBooking;
use App\Actions\Payments\RefundPayment;
use App\Enums\ExpiryReason;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\VenueStatus;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\City;
use App\Models\Conversation;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Prospect;
use App\Models\Review;
use App\Models\Space;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Services\Stripe\StripeClient;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ready-made situations to try everything by hand: requests, payments, refunds, reviews, messages, payouts.
 * Each booking's note says what to try. Only adds things; run it again for a new set when these are used up.
 *
 *   php artisan db:seed --class=DemoSituationsSeeder
 *
 * Everything goes through the same code as on the site. The payments are real ones in Stripe's test mode,
 * so refunds work too. New demo accounts get the password "password"; existing ones keep theirs.
 */
class DemoSituationsSeeder extends Seeder
{
    /** Only these demo venues get bookings and messages, never one that somebody added by hand. */
    private const VENUES = ['grand-celebration-hall', 'shapla-convention-centre', 'nodir-paar-restaurant', 'tea-valley-resort', 'surma-community-centre'];

    private User $admin;

    private User $karim;

    private User $rahim;

    private User $sadia;

    private User $farhan;

    /** @var array<int, array{string, string, string}> booking or place, who logs in, what to try */
    private array $guide = [];

    /** @var string[] notifications from before this run */
    private array $oldNews = [];

    public function run(): void
    {
        if (app()->isProduction() || ! str_starts_with((string) config('services.stripe.secret'), 'sk_test_')) {
            throw new RuntimeException('The demo needs a development site with a Stripe test key (sk_test_...).');
        }
        config(['mail.default' => 'array']); // no emails to the demo addresses

        try {
            DB::transaction(function () {
                $this->oldNews = DB::table('notifications')->whereNull('read_at')->pluck('id')->all();
                $this->accountsAndVenues();
                $this->requests();
                $this->refunds();
                $this->reviews();
                $this->money();
                $this->messagesAndLeads();
                $this->readOldNews();
            });
        } finally {
            Carbon::setTestNow();
        }

        $this->command?->table(['What', 'Log in as', 'Try this'], $this->guide);
    }

    private function accountsAndVenues(): void
    {
        // Only when missing: these seeders would undo what an admin has changed.
        foreach ([
            'platform_settings' => PlatformSettingSeeder::class, 'permissions' => PermissionSeeder::class, 'cities' => CitySeeder::class,
            'venue_categories' => VenueLookupSeeder::class, 'refund_policy_rules' => RefundPolicySeeder::class,
        ] as $table => $seeder) {
            DB::table($table)->exists() || $this->callSilent($seeder);
        }

        $this->admin = $this->account('admin@ayojon.test', 'Admin', 'superAdmin');
        $mahin = $this->account('mahin@ayojon.test', 'Mahin', 'moderator');
        if ($mahin->wasRecentlyCreated) {
            $mahin->permissions()->attach(
                Permission::whereIn('key', ['venues.moderate', 'reviews.moderate', 'bookings.view', 'leads.manage'])->pluck('id'),
                ['granted_by' => $this->admin->id],
            );
        }
        $this->karim = $this->account('karim@ayojon.test', 'Karim Uddin', 'owner');
        $this->karim->ownerProfile()->firstOrCreate([], ['business_name' => 'Karim Halls Ltd.', 'business_phone' => $this->karim->phone, 'city_id' => City::where('slug', 'dhaka')->value('id')]);
        $this->karim->payoutAccount()->firstOrCreate([], ['method' => 'bkash', 'account_name' => 'Karim Halls Ltd.', 'account_number' => '01700000000']);
        $this->rahim = $this->account('rahim@ayojon.test', 'Rahim Uddin');
        $this->sadia = $this->account('sadia@ayojon.test', 'Sadia Islam');
        $this->farhan = $this->account('farhan@ayojon.test', 'Farhan Kabir');

        if (! Venue::withTrashed()->where('slug', 'grand-celebration-hall')->exists()) {
            $this->callSilent(DemoVenueSeeder::class);
        }
        $this->callSilent(MoreDemoVenuesSeeder::class); // skips the venues that exist
    }

    private function requests(): void
    {
        $this->book($this->rahim, $this->karim, 20, 60, 'approve this request');
        $this->guide($this->book($this->sadia, $this->karim, 20, 60, 'reject this request with a reason'), 'karim', 'Two new requests: approve one, reject the other');

        $coupon = Coupon::firstOrCreate(['code' => 'DEMO10'], ['description' => 'For testing', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $booking = $this->approved($this->rahim, 20, 60, 'pay for this one');
        $this->guide($booking, 'rahim', "Pay with card 4242 4242 4242 4242, any later date and CVC (coupon {$coupon->code})");

        $this->approved($this->rahim, 20, 60, 'this one was never paid', hoursAgo: 14)->expire(ExpiryReason::PaymentTimeout);
        $this->at(now()->subHours(5), fn () => $this->book($this->rahim, $this->karim, 20, 60, 'this one was rejected'))
            ->reject($this->karim, 'The hall is being painted that week');
    }

    /** The default policy: 7 days or more before the event 100% back, 3 to 6 days 50%, later nothing. */
    private function refunds(): void
    {
        $this->guide($this->confirmed($this->rahim, 20, 60, 'cancel this one, far ahead: you get everything back'), 'rahim', 'Cancel: 100% back');
        $this->guide($this->confirmed($this->rahim, 6, 4, 'cancel this one, a few days ahead: you get half back'), 'rahim', 'Cancel: 50% back, the owner keeps the rest');
        $this->guide($this->confirmed($this->rahim, 2, 1, 'cancel this one at the last moment: you get nothing back'), 'rahim', 'Cancel: nothing back');

        // Already cancelled and refunded.
        $this->cancel($this->confirmed($this->rahim, 6, 4, 'this one was cancelled with half refunded'));

        // A refund that fails: Stripe doesn't know this payment. With the real payment filled in, trying again works.
        $booking = $this->confirmed($this->sadia, 20, 60, 'the refund of this one failed, an admin must send it again');
        $payment = $booking->payments->first();
        $real = $payment->gateway_trx_id;
        $payment->forceFill(['gateway_trx_id' => 'pi_demo_unknown_'.Str::lower(Str::random(8))])->save();
        $this->cancel($booking);
        $payment->forceFill(['gateway_trx_id' => $real])->save();
        $this->guide($booking, 'admin', 'Payments and refunds: this refund failed, send it again');

        // Paid, but too late: the money arrived after the customer had cancelled the request.
        $booking = $this->approved($this->farhan, 20, 60, 'paid after it was cancelled, an admin must refund it');
        $booking->cancel($this->farhan, 'Found another place');
        $this->needsCheck($this->pay($booking), 'Paid when the booking was already cancelled');
        $this->guide($booking, 'admin', 'Payments and refunds: paid after cancelling, refund it');

        $booking = $this->approved($this->farhan, 20, 60, 'the payment needs a check, an admin can accept it');
        $this->needsCheck($this->pay($booking), 'The amount to pay changed while the payment page was open');
        $this->guide($booking, 'admin', 'Payments and refunds: accept this payment, or refund it');
    }

    private function reviews(): void
    {
        $this->guide($this->completed($this->rahim, 12, 3, 'write a review for this one'), 'rahim', 'Write a review (My bookings, Past)');
        $this->completed($this->rahim, 30, 13, 'write a bad review for this one');

        $booking = $this->completed($this->sadia, 30, 13, 'the owner can answer this review');
        Review::post($booking, 4, 'Lovely hall and friendly staff. Parking was a bit tight for 300 guests.');
        $this->guide($booking, 'karim', 'Reviews: answer this one, or report it');

        $review = Review::post($this->completed($this->farhan, 45, 20, 'review with an answer'), 5, 'Everything was ready on time and the food was excellent. Thank you!');
        $review->reply('Thank you, Farhan! You are always welcome.');

        $booking = $this->completed($this->farhan, 45, 20, 'this review was reported, an admin must decide');
        Review::post($booking, 1, 'Never go here. Call my cousin instead, he has a cheaper hall!')->report('This is advertising, not a review');
        $this->guide($booking, 'admin', 'Reviews: keep or remove the reported review');

        $booking = $this->completed($this->sadia, 60, 30, 'an admin removed this review');
        Review::post($booking, 2, 'Rude words that do not belong on the site.')->remove($this->admin, 'Insulting language');
        $this->guide($booking, 'admin', 'Reviews: put this removed review back');
    }

    private function money(): void
    {
        // Today's rule: the commission was kept from the down payment, the owner gets the rest.
        $booking = $this->completed($this->sadia, 12, 3, 'pay the payout of this one: the down payment less the commission');
        $this->guide($booking, 'admin', 'Owner payouts: record that this one is paid');

        // Bookings made before 21 Dec 2026: the whole down payment went to the owner, who pays the commission.
        $booking = $this->completed($this->sadia, 12, 3, 'an older booking: pay its commission', oldTerms: true);
        $booking->commission->update(['due_on' => today()->addDays(30)]); // not overdue soon, that would hide Karim's venues
        $this->guide($booking, 'karim', 'Payouts and commission: pay the commission of this older booking with the test card');

        $tanvir = User::where('email', 'tanvir@ayojon.test')->firstOrFail();
        $this->completed($this->farhan, 25, 12, 'an older booking whose commission is overdue', $tanvir, oldTerms: true);
        $this->guide(null, 'tanvir', 'Commission overdue (older booking): these venues are hidden until it is paid');
    }

    private function messagesAndLeads(): void
    {
        $venue = Venue::where('slug', 'grand-celebration-hall')->firstOrFail();

        // A venue Rahim hasn't written to yet, so an existing chat stays as it is.
        $unused = Venue::whereIn('slug', self::VENUES)->where('owner_id', $this->karim->id)->orderBy('id')->get()
            ->first(fn (Venue $v) => ! Conversation::between($v, $this->rahim)->exists);
        if ($unused) {
            $this->at(now()->subDays(3), fn () => Conversation::between($unused, $this->rahim)->send($this->rahim, 'Hello, can we bring our own decorator?', null));
            $chat = Conversation::between($unused, $this->rahim);
            $chat->markRead($this->karim, $chat->latestMessage->id);
        } else {
            $chat = Conversation::between($venue, $this->rahim);
        }
        $this->at(now()->subMinutes(50), fn () => $chat->send($this->karim, 'Yes, of course. They can come in from 9 AM.', null));
        $this->at(now()->subMinutes(48), fn () => $chat->send($this->karim, 'Shall I keep the small room free for them?', null));
        $this->guide('Messages', 'rahim', 'Two new messages from the owner: answer with Enter');

        $chat = Conversation::between($venue, $this->account('nadia@ayojon.test', 'Nadia Rahman'));
        $this->at(now()->subMinutes(20), fn () => $chat->send($chat->customer, 'Hi! Is Hall A free for a wedding in March? About 350 guests.', null));
        $this->guide('Messages, Leads', 'karim', 'New message from Nadia, who is also a new lead');

        $nusrat = User::where('email', 'nusrat@ayojon.test')->firstOrFail();
        if (! Venue::where('name', 'Lakeside Garden')->where('status', VenueStatus::Pending)->exists()) {
            $new = new Venue([
                'name' => 'Lakeside Garden', 'category_id' => VenueCategory::value('id'), 'city_id' => City::where('slug', 'chattogram')->value('id'),
                'address' => 'Foy\'s Lake Road', 'description' => 'A quiet garden by the lake for up to 200 guests.', 'contact_phone' => '01811000000',
            ]);
            $new->owner_id = $nusrat->id;
            $new->status = VenueStatus::Pending;
            $new->save();
            $new->spaces()->create(['name' => 'Garden', 'capacity_min' => 50, 'capacity_max' => 200, 'booking_mode' => 'full_day', 'base_price' => 30000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);
        }
        $this->guide('Lakeside Garden', 'admin', 'Venue approvals: approve or reject this venue');

        Prospect::firstOrCreate(['email' => 'hello@padma-hall.test'], ['business_name' => 'Padma Hall', 'contact_name' => 'Imran Hossain', 'phone' => '01911000000']);
        $this->guide('Padma Hall', 'admin', 'Leads: follow up this business');
    }

    /** Demo news from before yesterday counts as read, so the new news stands out. */
    private function readOldNews(): void
    {
        foreach ([$this->karim, $this->rahim, $this->sadia, $this->farhan] as $user) {
            $user->unreadNotifications()->whereNotIn('id', $this->oldNews)->where('created_at', '<', now()->subDay())->update(['read_at' => now()]);
        }
    }

    // --- the steps of a booking

    /** On the first free day between $from and $to days from now (negative: ago), in a hall of the owner that is booked per day. */
    private function book(User $customer, User $owner, int $from, int $to, string $note): Booking
    {
        $spaces = Space::where('booking_mode', 'full_day')->where('is_active', true)
            ->whereHas('venue', fn ($q) => $q->where('owner_id', $owner->id)->whereIn('slug', self::VENUES)->where('status', VenueStatus::Approved))->orderBy('id')->get();
        $today = Carbon::getTestNow() ? $this->realToday : today();

        foreach (range($from, $to) as $days) {
            foreach ($spaces as $space) {
                try {
                    return app(RequestBooking::class)->handle($customer, $space, [
                        'date' => $today->copy()->addDays($days), 'slot' => null, 'start' => null, 'end' => null,
                        'guest_count' => $space->capacity_min + 20, 'event_type' => 'wedding', 'customer_note' => "Demo: $note.",
                    ]);
                } catch (SlotTakenException) {
                    // try the next hall or day
                }
            }
        }

        throw new RuntimeException("No free day left for the demo booking \"$note\".");
    }

    private function approved(User $customer, int $from, int $to, string $note, int $hoursAgo = 1, ?User $owner = null): Booking
    {
        $owner ??= $this->karim;

        return $this->at(now()->subHours($hoursAgo), function () use ($customer, $owner, $from, $to, $note): Booking {
            $booking = $this->book($customer, $owner, $from, $to, $note);
            $booking->approve($owner);

            return $booking;
        });
    }

    private function confirmed(User $customer, int $from, int $to, string $note): Booking
    {
        $booking = $this->approved($customer, $from, $to, $note);
        $this->confirm($booking);

        return $booking;
    }

    /**
     * An event that was between $from and $to days ago.
     * $oldTerms: made under the rule before 21 Dec 2026, so the owner still owes the commission (unpaid).
     */
    private function completed(User $customer, int $from, int $to, string $note, ?User $owner = null, bool $oldTerms = false): Booking
    {
        $owner ??= $this->karim;
        $booking = $this->at(now()->subDays($from + 14), function () use ($customer, $owner, $from, $to, $note, $oldTerms): Booking {
            $booking = $this->book($customer, $owner, -$from, -$to, $note);
            if ($oldTerms) {
                $booking->forceFill(['owner_payout_amount' => $booking->down_payment_amount])->save();
            }
            $booking->approve($owner);
            $this->confirm($booking);

            return $booking;
        });
        $this->at($booking->booking_date->copy()->addDay()->setTime(9, 0), fn () => $booking->complete());

        $booking->markBalancePaid($owner);
        $booking->payout->forceFill(['status' => PayoutStatus::Ready])->save();

        return $booking->load(['payout', 'commission']);
    }

    private function confirm(Booking $booking): void
    {
        $this->pay($booking);
        $booking->confirm('Down payment of '.taka($booking->amount_paid_online).' paid online');
        $booking->notifyConfirmed();
        $booking->load(['payments', 'payout']);
    }

    /** A real payment in Stripe's test mode, with Stripe's own test card. */
    private function pay(Booking $booking): Payment
    {
        $payment = $booking->payments()->create([
            'gateway' => 'stripe', 'invoice_number' => $booking->booking_code.'-'.Str::upper(Str::random(8)), 'amount' => $booking->amount_paid_online,
        ]);
        $intent = Http::withToken(config('services.stripe.secret'))->withHeaders(['Stripe-Version' => StripeClient::VERSION])->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]])
            ->asForm()->timeout(20)->post('https://api.stripe.com/v1/payment_intents', [
                'amount' => $payment->paisa(), 'currency' => 'bdt', 'payment_method_types' => ['card'], 'payment_method' => 'pm_card_visa',
                'confirm' => 'true', 'description' => 'Demo payment '.$booking->booking_code,
            ])->throw()->json('id');
        $payment->forceFill(['status' => PaymentStatus::Completed, 'gateway_trx_id' => $intent, 'checked_at' => now(), 'paid_at' => now()])->save();

        return $payment;
    }

    private function needsCheck(Payment $payment, string $why): void
    {
        $payment->forceFill(['status' => PaymentStatus::Review, 'failure_reason' => $why, 'needs_attention' => true])->save();
    }

    private function cancel(Booking $booking): void
    {
        app(RefundPayment::class)->cancelBooking($booking, $booking->customer, 'Change of plans', $booking->refundOffer()['paisa']);
    }

    // --- helpers

    private Carbon $realToday;

    /** Does something as if it were that moment. */
    private function at(Carbon $moment, callable $do): mixed
    {
        $this->realToday = today();
        Carbon::setTestNow($moment);
        try {
            return $do();
        } finally {
            Carbon::setTestNow();
        }
    }

    private function account(string $email, string $name, ?string $kind = null): User
    {
        $factory = User::factory();

        return User::where('email', $email)->first() ?? ($kind ? $factory->$kind() : $factory)->create(compact('email', 'name'));
    }

    private function guide(Booking|string|null $what, string $who, string $try): void
    {
        $this->guide[] = [$what instanceof Booking ? $what->booking_code : ($what ?? ''), "$who@ayojon.test", $try];
    }
}
