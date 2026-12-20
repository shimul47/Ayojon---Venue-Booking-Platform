<?php

namespace Tests\Feature;

use App\Actions\Payments\RefundPayment;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Payment;
use App\Models\Permission;
use App\Models\Refund;
use App\Models\SpaceOccupancy;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Notifications\BookingUpdate;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\RefundPolicySeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private User $admin;

    private Booking $booking; // confirmed, 14 days from now, ৳9,000 paid

    private Payment $payment;

    /** Refunds at the fake Stripe: id => refund. */
    private array $atStripe = [];

    /** 'ok', 'down', 'lost' (Stripe refunds, but its answer never arrives), 'refuse', 'badkey', 'pending' or 'bank-says-no' */
    private string $stripe = 'ok';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);
        config(['services.stripe.secret' => 'sk_test_fake']);
        $this->travelTo(today()->setTime(10, 0));

        $this->owner = User::factory()->owner()->create();
        $this->customer = User::factory()->create();
        $this->admin = User::factory()->superAdmin()->create();

        $venue = new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $venue->owner_id = $this->owner->id;
        $venue->status = VenueStatus::Approved;
        $venue->save();
        $space = $venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 50, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 45000, 'weekend_price' => 45000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);

        $this->actingAs($this->customer)->post(route('bookings.store', $venue), ['space_id' => $space->id, 'guest_count' => 200, 'date' => today()->addDays(14)->toDateString()])->assertSessionHasNoErrors();
        $this->booking = Booking::firstOrFail();
        $this->booking->approve($this->owner);
        $this->payment = $this->paid(PaymentStatus::Completed);
        $this->booking->confirm('paid');
        $this->fakeStripe();
    }

    private function paid(PaymentStatus $status): Payment
    {
        $payment = $this->booking->payments()->make(['invoice_number' => 'INV-'.fake()->unique()->numberBetween(1, 99999), 'amount' => '9000.00']);
        $payment->forceFill(['status' => $status, 'gateway_trx_id' => 'pi_'.$payment->invoice_number, 'paid_at' => now(),
            'needs_attention' => $status === PaymentStatus::Review, 'failure_reason' => $status === PaymentStatus::Review ? 'Paid late' : null])->save();

        return $payment;
    }

    private function fakeStripe(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($this->stripe === 'down') {
                return Http::failedConnection();
            }
            if ($this->stripe === 'badkey') {
                return Http::response(['error' => ['message' => 'Invalid API Key']], 401);
            }
            $id = explode('/', parse_url($request->url(), PHP_URL_PATH))[3] ?? null;
            if ($request->method() === 'GET') {
                return Http::response($id ? $this->atStripe[$id] : ['data' => array_values(array_filter($this->atStripe, fn ($r) => $r['payment_intent'] === $request['payment_intent']))]);
            }
            if ($this->stripe === 'refuse') {
                return Http::response(['error' => ['message' => 'Charge has already been refunded']], 400);
            }

            $id = 're_'.(count($this->atStripe) + 1);
            $this->assertSame($request['metadata']['refund'], $request->header('Idempotency-Key')[0]);
            $this->atStripe[$id] = ['id' => $id, 'payment_intent' => $request['payment_intent'], 'amount' => (int) $request['amount'], 'metadata' => $request['metadata'],
                'status' => ['pending' => 'pending', 'bank-says-no' => 'failed'][$this->stripe] ?? 'succeeded'];

            return $this->stripe === 'lost' ? Http::failedConnection() : Http::response($this->atStripe[$id]);
        });
    }

    private function daysBefore(int $days): void
    {
        $this->travelTo($this->booking->booking_date->copy()->subDays($days)->setTime(10, 0));
    }

    private function cancel(int $taka)
    {
        return $this->actingAs($this->customer)->post(route('bookings.cancel-paid', $this->booking), ['refund' => $taka * 100, 'reason' => 'Plans changed'])
            ->assertRedirect(route('bookings.show', $this->booking));
    }

    private function adminRefund(string $amount, int $left = 900000, ?Payment $payment = null)
    {
        return $this->actingAs($this->admin)->post(route('admin.payments.refund', $payment ?? $this->payment), ['amount' => $amount, 'left' => $left, 'reason' => 'Goodwill refund']);
    }

    private function bookingStatus(): BookingStatus
    {
        return $this->booking->fresh()->status;
    }

    private function sentToStripe(): array
    {
        return array_column($this->atStripe, 'amount');
    }

    public function test_cancelling_a_week_before_gives_everything_back(): void
    {
        $this->daysBefore(7);
        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertOk()->assertSee('৳9,000')->assertSee('100% of what you paid online');
        $this->cancel(9000)->assertSessionHas('status');

        $this->assertSame([BookingStatus::Cancelled, 0, [900000]], [$this->bookingStatus(), SpaceOccupancy::count(), $this->sentToStripe()]);
        $refund = Refund::sole();
        $this->assertSame([RefundStatus::Succeeded, 're_1', '9000.00'], [$refund->status, $refund->gateway_refund_id, $refund->amount]);
        Notification::assertSentTo($this->customer, BookingUpdate::class, fn ($n) => $n->event === 'refunded' && str_contains($n->toArray($this->customer)['message'], '৳9,000'));
        Notification::assertSentTo($this->owner, BookingUpdate::class, fn ($n) => $n->event === 'cancelled' && str_contains($n->toArray($this->owner)['message'], 'cancelled the booking'));

        $this->get(route('bookings.show', $this->booking))->assertOk()->assertSee('Refunded to the card')->assertDontSee('bookings/cancel-paid');
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $this->booking))->assertOk()->assertSee('cancelled after it was paid');
    }

    public function test_the_policy_decides_by_days_before_the_event(): void
    {
        foreach ([14 => 100.0, 7 => 100.0, 6 => 50.0, 3 => 50.0, 2 => 0.0, 1 => 0.0] as $days => $percent) {
            $this->daysBefore($days);
            $this->assertSame([$days, $percent, (int) ($percent * 9000)], array_values($this->booking->fresh()->refundOffer()), "$days days");
        }
    }

    public function test_half_and_no_refund(): void
    {
        $this->daysBefore(6);
        $this->cancel(4500);
        $this->assertSame([[450000], BookingStatus::Cancelled], [$this->sentToStripe(), $this->bookingStatus()]);
    }

    public function test_cancelling_late_refunds_nothing(): void
    {
        $this->daysBefore(2);
        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertSee('no refund');
        $this->cancel(0)->assertSessionHas('status', 'Your booking is cancelled.');
        $this->assertSame([0, BookingStatus::Cancelled], [Refund::count(), $this->bookingStatus()]);
    }

    public function test_nothing_is_cancelled_when_the_promised_amount_is_outdated(): void
    {
        $this->daysBefore(6); // the page still showed 100%
        $this->cancel(9000)->assertSessionHas('error');
        $this->assertSame([BookingStatus::Confirmed, 0], [$this->bookingStatus(), Refund::count()]);
    }

    public function test_who_and_when(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.cancel-paid', $this->booking), ['refund' => 900000])->assertForbidden();
        $this->cancel(9000);
        $this->cancel(9000)->assertSessionHas('error'); // clicked twice
        $this->assertSame(1, Refund::count());
    }

    public function test_a_started_event_cannot_be_cancelled(): void
    {
        $this->travelTo($this->booking->startsAt()->addMinute());
        $this->cancel(0)->assertSessionHas('error');
        $this->assertSame(BookingStatus::Confirmed, $this->bookingStatus());
    }

    public function test_an_outage_delays_the_refund_but_never_loses_it(): void
    {
        $this->stripe = 'down';
        $this->cancel(9000)->assertSessionHas('status');
        $this->assertSame([BookingStatus::Cancelled, RefundStatus::Pending], [$this->bookingStatus(), Refund::sole()->status]);
        $this->get(route('bookings.show', $this->booking))->assertSee('Refund on its way');

        $this->travel(4)->minutes();
        $this->artisan('refunds:process')->assertSuccessful();
        $this->stripe = 'badkey'; // says nothing about the refund either
        $this->travel(4)->minutes();
        $this->artisan('refunds:process')->assertSuccessful();
        $this->assertSame(RefundStatus::Pending, Refund::sole()->status);

        $this->stripe = 'ok';
        $this->travel(4)->minutes();
        $this->artisan('refunds:process');
        $this->artisan('refunds:process');
        $this->assertSame([RefundStatus::Succeeded, [900000]], [Refund::sole()->status, $this->sentToStripe()]);
    }

    public function test_a_lost_answer_never_refunds_twice(): void
    {
        $this->stripe = 'lost';
        $this->adminRefund('4000');
        $this->assertSame(RefundStatus::Pending, Refund::sole()->status);

        $this->stripe = 'ok';
        $this->travel(3)->days(); // Stripe has forgotten the idempotency key
        $this->artisan('refunds:process');
        $this->assertSame([RefundStatus::Succeeded, 're_1', [400000]], [Refund::sole()->status, Refund::sole()->gateway_refund_id, $this->sentToStripe()]);
    }

    public function test_a_slow_refund_is_followed_until_it_is_done(): void
    {
        $this->stripe = 'pending';
        $this->cancel(9000);
        $this->assertSame([RefundStatus::Pending, 're_1'], [Refund::sole()->status, Refund::sole()->gateway_refund_id]);
        Notification::assertNotSentTo($this->customer, BookingUpdate::class, fn ($n) => $n->event === 'refunded');

        $this->atStripe['re_1']['status'] = 'succeeded';
        $this->travel(4)->minutes();
        $this->artisan('refunds:process');
        $this->assertSame(RefundStatus::Succeeded, Refund::sole()->status);
        Notification::assertSentToTimes($this->customer, BookingUpdate::class, 2); // approved and refunded
    }

    public function test_a_refund_the_bank_rejects_days_later_is_noticed(): void
    {
        $this->cancel(9000);
        $this->atStripe['re_1'] = [...$this->atStripe['re_1'], 'status' => 'failed', 'failure_reason' => 'expired_or_canceled_card'];
        $this->travel(5)->hours();
        $this->artisan('refunds:process');
        $this->assertSame(RefundStatus::Succeeded, Refund::sole()->status); // looked at once a day
        $this->travel(1)->days();
        $this->artisan('refunds:process')->assertSuccessful();
        $this->assertSame([RefundStatus::Failed, true, 900000], [Refund::sole()->status, $this->payment->fresh()->needs_attention, $this->payment->refundablePaisa()]);
    }

    public function test_a_failed_refund_comes_to_the_admin_who_can_try_again_or_close_it(): void
    {
        $this->stripe = 'bank-says-no';
        $this->cancel(9000);
        $this->assertSame([RefundStatus::Failed, true], [Refund::sole()->status, $this->payment->fresh()->needs_attention]);
        $this->get(route('bookings.show', $this->booking))->assertSee('Refund delayed');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('1 payment');
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('A refund of ৳9,000 failed');
        $this->get(route('admin.payments.show', $this->payment))->assertOk()->assertSee('Mark as handled');

        $this->stripe = 'refuse';
        $this->adminRefund('9000')->assertSessionHas('error');
        $this->assertTrue($this->payment->fresh()->needs_attention);

        $this->stripe = 'ok';
        $this->adminRefund('9000')->assertSessionHas('status');
        $this->assertSame([false, 0], [$this->payment->fresh()->needs_attention, $this->payment->fresh()->refundablePaisa()]);
    }

    public function test_admin_refunds_a_part_and_cannot_refund_too_much(): void
    {
        $this->adminRefund('9000.01')->assertSessionHasErrors('amount');
        $this->adminRefund('0')->assertSessionHasErrors('amount');
        $this->adminRefund('1000.50')->assertSessionHas('status');
        $this->adminRefund('1000.50')->assertSessionHas('error'); // sent twice by a double click
        $this->assertSame([[100050], 799950, BookingStatus::Confirmed], [$this->sentToStripe(), $this->payment->refundablePaisa(), $this->bookingStatus()]);
        $this->adminRefund('8000', 799950)->assertSessionHasErrors('amount');

        // Cancelling afterwards gives back the percentage of what is left.
        $this->daysBefore(5);
        $this->assertSame(399975, $this->booking->fresh()->refundOffer()['paisa']);
        $this->actingAs($this->customer)->post(route('bookings.cancel-paid', $this->booking), ['refund' => 399975]);
        $this->assertSame([100050, 399975], $this->sentToStripe());
    }

    public function test_admin_cancels_a_booking_with_a_full_refund(): void
    {
        $this->daysBefore(1);
        $this->actingAs($this->admin)->get(route('admin.payments.show', $this->payment))->assertOk()->assertSee('Cancel and refund');
        $this->post(route('admin.payments.cancel-booking', $this->payment), ['cancel_reason' => 'Flood at the venue'])->assertSessionHas('status');

        $this->assertSame([BookingStatus::Cancelled, [900000]], [$this->bookingStatus(), $this->sentToStripe()]);
        foreach ([$this->customer, $this->owner] as $user) {
            Notification::assertSentTo($user, BookingUpdate::class, fn ($n) => $n->event === 'cancelled' && str_contains($n->toArray($user)['message'], config('app.name')));
        }
        $this->get(route('admin.payments.show', $this->payment))->assertOk()->assertDontSee('Cancel and refund');
    }

    public function test_a_payment_in_review_can_confirm_the_booking(): void
    {
        $this->payment->delete();
        $this->booking->forceFill(['status' => BookingStatus::Approved])->save();
        $review = $this->paid(PaymentStatus::Review);

        $this->actingAs($this->admin)->get(route('admin.payments.show', $review))->assertOk()->assertSee('Confirm the booking')->assertDontSee('Mark as handled');
        $this->post(route('admin.payments.handled', $review), ['note' => 'Ignore it'])->assertSessionHas('error');
        $this->post(route('admin.payments.accept', $review))->assertSessionHas('status');
        $this->assertSame([BookingStatus::Confirmed, PaymentStatus::Completed, false], [$this->bookingStatus(), $review->fresh()->status, $review->fresh()->needs_attention]);
        $this->post(route('admin.payments.accept', $review))->assertSessionHas('error');
    }

    public function test_refunding_a_payment_in_review_releases_the_booking(): void
    {
        $this->payment->delete();
        $this->booking->forceFill(['status' => BookingStatus::Approved])->save();
        $review = $this->paid(PaymentStatus::Review);
        $this->assertTrue($this->customer->cannot('pay', $this->booking->fresh()));

        $this->adminRefund('9000', 900000, $review)->assertSessionHas('status');
        $this->assertTrue($this->customer->can('pay', $this->booking->fresh()));
        $this->actingAs($this->customer)->get(route('bookings.show', $this->booking))->assertOk()->assertDontSee('check it by hand')->assertSee('Refunded to the card');
        $this->travel(13)->hours();
        $this->artisan('bookings:process');
        $this->assertSame(BookingStatus::Expired, $this->bookingStatus());
    }

    public function test_a_payment_for_a_closed_booking_can_be_marked_as_handled(): void
    {
        $this->cancel(9000);
        $review = $this->paid(PaymentStatus::Review);
        $this->actingAs($this->admin)->post(route('admin.payments.handled', $review), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.payments.handled', $review), ['note' => 'Refunded in Stripe'])->assertSessionHas('status');
        $this->assertFalse($review->fresh()->needs_attention);
        $this->assertDatabaseHas('activity_logs', ['action' => 'payment.handled', 'actor_id' => $this->admin->id]);
    }

    public function test_only_admins_with_the_permission_get_in(): void
    {
        $moderator = User::factory()->moderator()->create();
        foreach ([$moderator, $this->customer, $this->owner] as $user) {
            $this->actingAs($user)->get(route('admin.payments.index'))->assertForbidden();
            $this->post(route('admin.payments.refund', $this->payment), ['amount' => 1, 'left' => 900000, 'reason' => 'Please'])->assertForbidden();
        }
        $moderator->permissions()->attach(Permission::where('key', 'refunds.manage')->value('id'));
        $this->actingAs($moderator->fresh())->get(route('admin.payments.index', ['tab' => 'all', 'q' => $this->booking->booking_code]))->assertOk()->assertSee($this->customer->name);
        $this->get(route('admin.payments.index', ['tab' => 'all', 'q' => 'AJ-0']))->assertOk()->assertSee('Nothing found');
        $this->assertSame(0, Refund::count());
    }

    public function test_a_mail_problem_does_not_undo_anything(): void
    {
        Notification::swap(new class extends \Illuminate\Support\Testing\Fakes\NotificationFake
        {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('mail server down');
            }
        });
        $this->assertSame(900000, app(RefundPayment::class)->cancelBooking($this->booking, $this->customer, null, 900000));
        $this->assertSame(RefundStatus::Succeeded, Refund::sole()->status);
    }
}
