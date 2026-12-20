<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\SpaceOccupancy;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Notifications\BookingUpdate;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Booking $booking; // approved, ৳45,000 total, ৳9,000 down payment

    /** Checkout sessions at the fake Stripe: id => session. */
    private array $sessions = [];

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class]);
        config(['services.stripe.secret' => 'sk_test_fake']);

        $this->owner = User::factory()->owner()->create();
        $this->customer = User::factory()->create();
        $this->booking = $this->approvedBooking($this->customer);
        $this->fakeStripe();
    }

    private function approvedBooking(User $customer, int $week = 0): Booking
    {
        $venue = Venue::first() ?? tap(new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']), function (Venue $venue) {
            $venue->owner_id = $this->owner->id;
            $venue->status = VenueStatus::Approved;
            $venue->save();
            $venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 50, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 45000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);
        });

        $this->actingAs($customer)->post(route('bookings.store', $venue), [
            'space_id' => $venue->spaces()->first()->id, 'guest_count' => 200,
            'date' => today()->addDays(10)->next(Carbon::MONDAY)->addWeeks($week)->toDateString(),
        ])->assertSessionHasNoErrors();
        $booking = Booking::latest('id')->first();
        $this->assertTrue($booking->approve($this->owner));

        return $booking;
    }

    private function fakeStripe(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($this->down) {
                return Http::failedConnection();
            }
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer sk_test_fake'));
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/v1/checkout/sessions') {
                $id = 'cs_test_'.(count($this->sessions) + 1);

                return Http::response($this->sessions[$id] = [
                    'id' => $id, 'url' => "https://stripe.test/$id", 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null,
                    'client_reference_id' => $request['client_reference_id'], 'currency' => $request['line_items'][0]['price_data']['currency'],
                    'amount_total' => (int) $request['line_items'][0]['price_data']['unit_amount'], 'expires_at' => (int) $request['expires_at'],
                ]);
            }

            $id = explode('/', $path)[4];
            if (! isset($this->sessions[$id])) {
                return Http::response(['error' => ['message' => 'No such session']], 404);
            }
            if ($this->sessions[$id]['status'] === 'open' && $this->sessions[$id]['expires_at'] <= now()->getTimestamp()) {
                $this->sessions[$id]['status'] = 'expired';
            }
            if (str_ends_with($path, '/expire')) {
                if ($this->sessions[$id]['status'] !== 'open') {
                    return Http::response(['error' => ['message' => 'Only open sessions can be expired']], 400);
                }
                $this->sessions[$id]['status'] = 'expired';
            }

            return Http::response($this->sessions[$id]);
        });
    }

    private function pay(): Payment
    {
        $response = $this->actingAs($this->customer)->post(route('bookings.pay', $this->booking));
        $payment = Payment::latest('id')->first();
        $response->assertRedirect("https://stripe.test/{$payment->session_id}");

        return $payment;
    }

    /** The customer pays on Stripe's page. */
    private function payAtStripe(Payment $payment, array $data = []): void
    {
        $this->sessions[$payment->session_id] = [...$this->sessions[$payment->session_id], 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_'.$payment->id, ...$data];
    }

    private function comeBack()
    {
        return $this->actingAs($this->customer)->get(route('bookings.payment.return', $this->booking))->assertRedirect(route('bookings.show', $this->booking));
    }

    private function bookingStatus(): BookingStatus
    {
        return $this->booking->fresh()->status;
    }

    private function coupon(array $data = []): Coupon
    {
        return Coupon::create(['code' => 'SAVE', 'type' => 'fixed', 'value' => 2000, 'is_active' => true, ...$data]);
    }

    private function applyCoupon(string $code = 'save', ?Booking $booking = null)
    {
        $booking ??= $this->booking;

        return $this->actingAs($booking->customer)->from(route('bookings.show', $booking))->post(route('bookings.coupon.apply', $booking), ['coupon' => $code]);
    }

    public function test_paying_confirms_the_booking_and_tells_both_sides(): void
    {
        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertOk()->assertSee('Pay ৳9,000 online');
        $payment = $this->pay();
        $session = $this->sessions[$payment->session_id];
        $this->assertSame([900000, 'bdt', $payment->invoice_number, $this->booking->pay_by->getTimestamp()], [$session['amount_total'], $session['currency'], $session['client_reference_id'], $session['expires_at']]);
        $this->assertSame(BookingStatus::Approved, $this->bookingStatus());

        $this->payAtStripe($payment);
        $this->comeBack()->assertSessionHas('status');
        $this->comeBack();

        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
        $payment->refresh();
        $this->assertSame([PaymentStatus::Completed, 'pi_'.$payment->id], [$payment->status, $payment->gateway_trx_id]);
        $this->assertSame(48, SpaceOccupancy::count());
        $this->assertSame(1, $this->booking->histories()->where('to_status', 'confirmed')->count());
        foreach ([$this->customer, $this->owner] as $user) {
            Notification::assertSentTo($user, BookingUpdate::class, fn ($n) => $n->event === 'confirmed' && $n->toArray($user)['message'] !== '');
        }
        $this->get(route('bookings.show', $this->booking))->assertSee($payment->gateway_trx_id)->assertDontSee('Pay ৳9,000 online');
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $this->booking))->assertOk()->assertSee($payment->gateway_trx_id);
    }

    public function test_going_back_without_paying_confirms_nothing_and_continues_on_the_same_page(): void
    {
        $payment = $this->pay();
        $this->comeBack();
        $this->assertSame([BookingStatus::Approved, PaymentStatus::Initiated], [$this->bookingStatus(), $payment->fresh()->status]);
        $this->get(route('bookings.show', $this->booking))->assertSee('not finished yet');

        $this->assertTrue($this->pay()->is($payment));
        $this->assertCount(1, $this->sessions);
    }

    public function test_others_cannot_use_the_return_address(): void
    {
        $this->actingAs(User::factory()->create())->get(route('bookings.payment.return', $this->booking))->assertForbidden();
    }

    public function test_a_customer_who_never_comes_back_is_confirmed_by_the_scheduler(): void
    {
        $this->payAtStripe($this->pay());
        $this->travel(4)->minutes();
        $this->artisan('payments:check')->assertSuccessful();

        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
    }

    public function test_paying_again_or_cancelling_first_finds_an_earlier_payment(): void
    {
        $this->payAtStripe($this->pay());
        $this->post(route('bookings.pay', $this->booking))->assertRedirect(route('bookings.show', $this->booking));
        $this->assertSame([BookingStatus::Confirmed, 1], [$this->bookingStatus(), Payment::count()]);

        $this->booking = $this->approvedBooking($this->customer, 1);
        $this->payAtStripe($this->pay());
        $this->post(route('bookings.cancel', $this->booking))->assertSessionHas('error');
        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
    }

    public function test_cancelling_closes_the_payment_page_first(): void
    {
        $payment = $this->pay();
        $this->down = true;
        $this->post(route('bookings.cancel', $this->booking))->assertSessionHas('error');
        $this->assertSame(BookingStatus::Approved, $this->bookingStatus());

        $this->down = false;
        $this->post(route('bookings.cancel', $this->booking))->assertSessionHas('status');
        $this->assertSame(BookingStatus::Cancelled, $this->bookingStatus());
        $this->assertSame('expired', $this->sessions[$payment->session_id]['status']);
    }

    public function test_a_page_opened_just_before_the_deadline_can_still_be_paid(): void
    {
        $this->travelTo($this->booking->pay_by->subMinutes(5));
        $payment = $this->pay();
        $this->travel(15)->minutes();
        $this->artisan('payments:check');
        $this->artisan('bookings:process');
        $this->assertSame(BookingStatus::Approved, $this->bookingStatus());

        $this->payAtStripe($payment);
        $this->comeBack();
        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
    }

    public function test_an_unpaid_booking_expires_after_stripe_closed_the_page(): void
    {
        $payment = $this->pay();
        $this->travel(13)->hours();
        $this->down = true;
        $this->artisan('payments:check')->assertSuccessful();
        $this->artisan('bookings:process');
        $this->assertSame(BookingStatus::Approved, $this->bookingStatus()); // held: they may have paid

        $this->down = false;
        $this->artisan('payments:check');
        $this->artisan('bookings:process');
        $this->assertSame([BookingStatus::Expired, PaymentStatus::Failed], [$this->bookingStatus(), $payment->fresh()->status]);
    }

    public function test_a_hold_does_not_last_forever(): void
    {
        $this->pay();
        $this->down = true;
        $this->travel(37)->hours();
        $this->artisan('bookings:process');
        $this->assertSame(BookingStatus::Expired, $this->bookingStatus());
    }

    public function test_one_unknown_page_does_not_stop_the_other_checks(): void
    {
        $lost = $this->pay();
        unset($this->sessions[$lost->session_id]);
        $this->sessions['cs_test_gone'] = []; // keeps the numbering going
        $this->booking = $this->approvedBooking($this->customer, 1);
        $this->payAtStripe($this->pay());
        $this->travel(4)->minutes();
        $this->artisan('payments:check')->assertSuccessful();

        $this->assertSame([PaymentStatus::Failed, BookingStatus::Confirmed], [$lost->fresh()->status, $this->bookingStatus()]);
    }

    public function test_money_the_booking_cannot_take_is_kept_for_review(): void
    {
        // Paid, but the booking was cancelled behind our back.
        $late = $this->pay();
        $this->booking->fresh()->cancel($this->customer, null);
        $this->payAtStripe($late);
        $this->comeBack();
        $this->assertSame([PaymentStatus::Review, BookingStatus::Cancelled], [$late->fresh()->status, $this->bookingStatus()]);

        // Wrong amount: the booking stays reserved, but can't be paid again, cancelled or expire.
        $this->booking = $this->approvedBooking($this->customer, 1);
        $wrong = $this->pay();
        $this->payAtStripe($wrong, ['amount_total' => 100]);
        $this->comeBack();
        $this->assertSame([PaymentStatus::Review, BookingStatus::Approved], [$wrong->fresh()->status, $this->bookingStatus()]);
        $this->get(route('bookings.show', $this->booking))->assertSee('check it by hand');
        $this->post(route('bookings.pay', $this->booking))->assertForbidden();
        $this->post(route('bookings.cancel', $this->booking))->assertForbidden();
        $this->travel(40)->hours();
        $this->artisan('bookings:process');
        $this->assertSame(BookingStatus::Approved, $this->bookingStatus());
    }

    public function test_an_outage_shows_a_friendly_error(): void
    {
        $this->down = true;
        $this->actingAs($this->customer)->post(route('bookings.pay', $this->booking))
            ->assertRedirect(route('bookings.show', $this->booking))->assertSessionHas('error');
        $this->assertSame(PaymentStatus::Failed, Payment::first()->status);

        $this->down = false;
        $this->payAtStripe($this->pay());
        $this->down = true;
        $this->comeBack()->assertSessionHas('status', 'We are checking your payment. Please look here again in a few minutes.');
    }

    public function test_only_the_customer_can_pay(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.pay', $this->booking))->assertForbidden();
        $this->actingAs($this->owner)->post(route('bookings.pay', $this->booking))->assertForbidden();
        $this->assertSame(0, Payment::count());
    }

    public function test_missing_credentials_show_a_friendly_error(): void
    {
        config(['services.stripe.secret' => null]);
        $this->actingAs($this->customer)->post(route('bookings.pay', $this->booking))
            ->assertRedirect(route('bookings.show', $this->booking))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_a_coupon_lowers_only_the_online_payment(): void
    {
        $this->coupon();
        $this->applyCoupon()->assertSessionHasNoErrors();

        $booking = $this->booking->fresh();
        $this->assertSame(['2000.00', '7000.00', '9000.00', '36000.00'], [$booking->coupon_discount, $booking->amount_paid_online, $booking->owner_payout_amount, $booking->balance_due_at_venue]);
        $this->assertSame('7000.00', $this->pay()->amount);

        $this->actingAs($this->customer)->delete(route('bookings.coupon.remove', $this->booking));
        $this->assertSame('9000.00', $this->booking->fresh()->amount_paid_online);
    }

    public function test_changing_the_coupon_closes_the_page_with_the_old_amount(): void
    {
        $this->coupon();
        $old = $this->pay();
        $this->applyCoupon()->assertSessionHasNoErrors();
        $this->assertSame('expired', $this->sessions[$old->session_id]['status']);

        $new = $this->pay();
        $this->assertSame(700000, $this->sessions[$new->session_id]['amount_total']);
        $this->payAtStripe($new);
        $this->comeBack();
        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
    }

    public function test_percent_coupons_respect_the_maximum_and_full_discounts_confirm_without_paying(): void
    {
        $this->coupon(['type' => 'percent', 'value' => 50, 'max_discount' => 1500]);
        $this->applyCoupon();
        $this->assertSame('7500.00', $this->booking->fresh()->amount_paid_online);

        $this->coupon(['code' => 'FREE', 'value' => 50000]);
        $this->applyCoupon('FREE');
        $this->assertSame('0.00', $this->booking->fresh()->amount_paid_online);
        $this->post(route('bookings.pay', $this->booking))->assertRedirect(route('bookings.show', $this->booking));
        $this->assertSame(BookingStatus::Confirmed, $this->booking->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_coupon_conditions(): void
    {
        $otherCategory = VenueCategory::where('id', '!=', $this->booking->venue->category_id)->first();
        $bad = [
            ['is_active' => false], ['starts_on' => today()->addDay()], ['ends_on' => today()->subDay()],
            ['min_booking_total' => 45001], ['category_id' => $otherCategory->id],
        ];
        foreach ($bad as $i => $conditions) {
            $this->coupon(['code' => "BAD$i", ...$conditions]);
            $this->assertNotNull(Coupon::where('code', "BAD$i")->first()->problemFor($this->booking->fresh()), "BAD$i");
        }
        $this->applyCoupon('BAD0')->assertSessionHasErrors('coupon');
        $this->applyCoupon('NOPE')->assertSessionHasErrors('coupon');

        $this->coupon(['starts_on' => today(), 'ends_on' => today(), 'min_booking_total' => 45000, 'venue_id' => $this->booking->venue_id, 'category_id' => $this->booking->venue->category_id]);
        $this->applyCoupon()->assertSessionHasNoErrors();
    }

    public function test_coupon_limits_and_expired_bookings_giving_the_use_back(): void
    {
        $this->coupon(['usage_limit' => 1]);
        $this->applyCoupon()->assertSessionHasNoErrors();
        $this->applyCoupon()->assertSessionHasNoErrors(); // the same booking again is still one use
        $other = $this->approvedBooking(User::factory()->create(), 1);
        $this->applyCoupon('SAVE', $other)->assertSessionHasErrors('coupon');
        $this->booking->fresh()->cancel($this->customer, null);
        $this->applyCoupon('SAVE', $other)->assertSessionHasNoErrors();

        $this->coupon(['code' => 'ONCE', 'per_customer_limit' => 1]);
        $mine = $this->approvedBooking($this->customer, 2);
        $mineToo = $this->approvedBooking($this->customer, 3);
        $this->applyCoupon('ONCE', $mine)->assertSessionHasNoErrors();
        $this->applyCoupon('ONCE', $mineToo)->assertSessionHasErrors('coupon');
    }

    public function test_admins_manage_coupons_and_others_cannot(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->get(route('admin.coupons.index'))->assertForbidden();
        $this->actingAs($this->customer)->get(route('admin.coupons.index'))->assertForbidden();

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get(route('admin.coupons.create'))->assertOk();
        $this->post(route('admin.coupons.store'), ['code' => 'eid-26', 'type' => 'percent', 'value' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $coupon = Coupon::firstWhere('code', 'EID-26');
        $this->get(route('admin.coupons.index'))->assertOk()->assertSee('EID-26')->assertSee('10% off');
        $this->get(route('admin.coupons.edit', $coupon))->assertOk();
        $this->put(route('admin.coupons.update', $coupon), ['code' => 'EID-26', 'type' => 'percent', 'value' => 15])->assertSessionHasNoErrors();
        $this->assertSame(['15.00', false], [$coupon->fresh()->value, $coupon->fresh()->is_active]);

        $this->post(route('admin.coupons.store'), ['code' => 'EID-26', 'type' => 'percent', 'value' => 150])->assertSessionHasErrors(['code', 'value']);
    }
}
