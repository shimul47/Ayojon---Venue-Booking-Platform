<?php

namespace Tests\Feature;

use App\Actions\Payments\RefundPayment;
use App\Enums\BookingStatus;
use App\Enums\CommissionStatus;
use App\Enums\PayoutStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Commission;
use App\Models\Payout;
use App\Models\Permission;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Notifications\BookingUpdate;
use App\Notifications\OwnerMoneyUpdate;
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

class OwnerMoneyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private User $admin;

    private Venue $venue;

    private Booking $booking; // ৳45,000 total, ৳9,000 down payment, ৳2,250 commission kept from it, ৳6,750 payout

    private array $sessions = []; // by idempotency key

    private bool $down = false;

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
        $this->venue = new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $this->venue->owner_id = $this->owner->id;
        $this->venue->status = VenueStatus::Approved;
        $this->venue->save();
        $this->venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 50, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 45000, 'weekend_price' => 45000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);
        $this->booking = $this->confirmedBooking();
        $this->fakeStripe();
    }

    private function confirmedBooking(int $days = 14, string $paid = '9000.00'): Booking
    {
        $this->actingAs($this->customer)->post(route('bookings.store', $this->venue), ['space_id' => $this->venue->spaces()->first()->id, 'guest_count' => 200, 'date' => today()->addDays($days)->toDateString()])->assertSessionHasNoErrors();
        $booking = Booking::latest('id')->first();
        $booking->approve($this->owner);
        $booking->forceFill(['coupon_discount' => $booking->down_payment_amount - $paid, 'amount_paid_online' => $paid])->save();
        $booking->payments()->make(['invoice_number' => 'INV-'.$booking->id, 'amount' => $paid])
            ->forceFill(['status' => 'completed', 'gateway_trx_id' => 'pi_down_'.$booking->id, 'paid_at' => now()])->save();
        $this->assertTrue($booking->confirm('paid'));

        return $booking;
    }

    private function fakeStripe(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($this->down) {
                return Http::failedConnection();
            }
            $path = explode('/', trim(parse_url($request->url(), PHP_URL_PATH), '/'));
            if ($path[1] === 'refunds') {
                return Http::response(['id' => 're_'.$request['metadata']['refund'], 'status' => 'succeeded']);
            }
            if ($request->method() === 'POST' && count($path) === 3) {
                $key = $request->header('Idempotency-Key')[0];

                return Http::response($this->sessions[$key] ??= ['id' => 'cs_'.$key, 'url' => 'https://stripe.test/'.$key, 'status' => 'open', 'payment_status' => 'unpaid', 'payment_intent' => null,
                    'client_reference_id' => $request['client_reference_id'], 'currency' => 'bdt', 'amount_total' => (int) $request['line_items'][0]['price_data']['unit_amount']]);
            }
            $key = substr($path[3], 3);
            if (($path[4] ?? null) === 'expire') {
                if ($this->sessions[$key]['status'] !== 'open') {
                    return Http::response(['error' => ['message' => 'Not open']], 400);
                }
                $this->sessions[$key]['status'] = 'expired';
            }

            return Http::response($this->sessions[$key]);
        });
    }

    private function payAtStripe(array $data = []): void
    {
        $key = array_key_last($this->sessions);
        $this->sessions[$key] = [...$this->sessions[$key], 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_commission', ...$data];
    }

    /** An older booking (before 21 Dec 2026): the whole down payment went to the owner, who pays the commission after the event. */
    private function commission(): Commission
    {
        $this->booking->forceFill(['owner_payout_amount' => '9000.00'])->save();
        Payout::sole()->update(['amount' => '9000.00']);
        $this->travelTo($this->booking->booking_date->copy()->addDay()->setTime(10, 0));
        $this->artisan('bookings:process');

        return $this->booking->commission()->sole();
    }

    private function payOnline(Commission $commission)
    {
        return $this->actingAs($this->owner)->post(route('owner.commissions.pay', $commission));
    }

    private function account(array $data = [])
    {
        return $this->actingAs($this->owner)->put(route('owner.payout-account.update'), ['method' => 'bkash', 'account_name' => 'Nusrat Events', 'account_number' => '01712-345678', ...$data]);
    }

    private function markPaid(Payout $payout, array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.payouts.paid', $payout), ['transaction_id' => 'TRX12345', 'expected' => 675000,
            'account' => $this->owner->payoutAccount()->first()?->fingerprint() ?? 'none', ...$data]);
    }

    private function cancelByCustomer(int $refundPaisa): void
    {
        $this->assertSame($refundPaisa, app(RefundPayment::class)->cancelBooking($this->booking->fresh(), $this->customer, null, $refundPaisa));
    }

    public function test_a_payout_is_held_until_the_day_after_the_event_and_then_paid(): void
    {
        $payout = Payout::sole();
        $this->assertSame(['6750.00', PayoutStatus::OnHold, $this->owner->id], [$payout->amount, $payout->status, $payout->owner_id]);
        $this->account()->assertSessionHasNoErrors();

        $this->travelTo($this->booking->booking_date->copy()->setTime(23, 0));
        $this->artisan('payouts:release');
        $this->markPaid($payout)->assertSessionHas('error');
        $this->assertSame(PayoutStatus::OnHold, $payout->fresh()->status);

        $this->travel(2)->hours();
        $this->artisan('payouts:release');
        $this->assertSame(PayoutStatus::Ready, $payout->fresh()->status);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('1 payout');
        $this->get(route('admin.payouts.index'))->assertOk()->assertSee($this->booking->booking_code);
        $this->get(route('admin.payouts.show', $payout))->assertOk()->assertSee('01712345678');
        $this->markPaid($payout)->assertSessionHas('status');
        $this->markPaid($payout, ['transaction_id' => 'OTHER999'])->assertSessionHas('error'); // twice

        $payout->refresh();
        $this->assertSame([PayoutStatus::Paid, 'TRX12345', 'bKash, 01712345678, Nusrat Events', $this->admin->id], [$payout->status, $payout->transaction_id, $payout->paid_to, $payout->paid_by]);
        Notification::assertSentTo($this->owner, OwnerMoneyUpdate::class, fn ($n) => str_contains($n->lines[0], '৳6,750') && $n->toMail($this->owner) && $n->toArray($this->owner));
        $this->get(route('admin.payouts.show', $payout))->assertOk()->assertSee('TRX12345')->assertDontSee('Mark as paid');
        $this->actingAs($this->owner)->get(route('owner.money.index'))->assertOk()->assertSee('TRX12345')->assertSee('৳9,000 − ৳2,250 commission')->assertDontSee('Commission to pay');
        $this->get(route('owner.bookings.show', $this->booking))->assertOk()->assertSee('(paid)');
    }

    public function test_a_payout_is_not_marked_paid_when_the_account_changed_or_is_missing(): void
    {
        $payout = Payout::sole();
        $payout->forceFill(['status' => 'ready'])->save();
        $this->actingAs($this->admin)->get(route('admin.payouts.show', $payout))->assertOk()->assertSee('not added a payout account')->assertDontSee('Mark as paid');
        $this->markPaid($payout)->assertSessionHas('error');

        $this->account();
        $seen = $this->owner->payoutAccount()->first()->fingerprint();
        $this->account(['account_number' => '01898765432']);
        Notification::assertSentTo($this->owner, OwnerMoneyUpdate::class, fn ($n) => str_contains($n->subject, 'account was changed'));
        $this->markPaid($payout, ['account' => $seen])->assertSessionHas('error');
        $this->assertSame(PayoutStatus::Ready, $payout->fresh()->status);
    }

    public function test_payout_account_rules(): void
    {
        $this->account(['account_number' => '12345'])->assertSessionHasErrors('account_number');
        $this->account(['method' => 'cash'])->assertSessionHasErrors('method');
        $this->account(['method' => 'bank', 'account_number' => '1234567890'])->assertSessionHasErrors(['bank_name', 'branch']);
        $this->account(['method' => 'bank', 'account_number' => '1234 5678 90', 'bank_name' => 'City Bank', 'branch' => 'Gulshan', 'routing_number' => '225261732'])->assertSessionHasNoErrors();
        $this->assertSame('Bank transfer, City Bank (Gulshan), routing 225261732, 1234567890, Nusrat Events', $this->owner->payoutAccount()->first()->summary());
        $this->account(); // the bank details of the old account don't stay behind
        $this->assertSame('bKash, 01712345678, Nusrat Events', $this->owner->payoutAccount()->first()->summary());
    }

    public function test_the_owner_keeps_what_the_customer_does_not_get_back(): void
    {
        $this->travelTo($this->booking->booking_date->copy()->subDays(5)->setTime(10, 0));
        $this->cancelByCustomer(450000);
        $payout = Payout::sole();
        $this->assertSame(['4500.00', PayoutStatus::OnHold], [$payout->amount, $payout->status]); // half of ৳9,000, no commission
        Notification::assertSentTo($this->owner, BookingUpdate::class, fn ($n) => $n->event === 'cancelled' && str_contains(implode(' ', $n->toMail($this->owner)->introLines), 'still receive ৳4,500'));
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $this->booking))->assertOk()->assertSee('You receive ৳4,500');

        $this->travelTo($this->booking->booking_date->copy()->addDay()->setTime(10, 0));
        $this->artisan('bookings:process');
        $this->artisan('payouts:release');
        $this->assertSame([PayoutStatus::Ready, 0], [$payout->fresh()->status, Commission::count()]); // no event, no commission
    }

    public function test_late_and_early_cancellations(): void
    {
        $this->cancelByCustomer(900000);
        $this->assertSame(PayoutStatus::Cancelled, Payout::sole()->status);

        // Nothing back: the owner gets what the customer paid, with no commission. The coupon part was never paid by anyone.
        $this->booking = $this->confirmedBooking(2, '7000.00');
        $this->assertSame('6750.00', $this->booking->payout->amount);
        $this->cancelByCustomer(0);
        $this->assertSame(['7000.00', PayoutStatus::OnHold], [$this->booking->payout()->first()->amount, $this->booking->payout()->first()->status]);
    }

    public function test_a_booking_cancelled_after_its_payout_leaves_a_note(): void
    {
        Payout::sole()->forceFill(['status' => 'paid'])->save();
        $this->cancelByCustomer(900000);
        $this->assertSame([PayoutStatus::Paid, '6750.00'], [Payout::sole()->status, Payout::sole()->amount]);
        $this->assertStringContainsString('৳6,750 to get back', Payout::sole()->note);
    }

    public function test_the_whole_down_payment_when_cancelled_with_nothing_back(): void
    {
        $this->travelTo($this->booking->booking_date->copy()->subDay()->setTime(10, 0));
        $this->cancelByCustomer(0);
        $payout = Payout::sole();
        $this->assertSame(['9000.00', PayoutStatus::OnHold, 'The booking was cancelled, so no commission is taken'], [$payout->amount, $payout->status, $payout->note]);
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $this->booking))->assertOk()->assertSee('৳9,000 of the down payment, with no commission taken');

        $this->travelTo($this->booking->booking_date->copy()->addDays(2));
        $this->artisan('bookings:process');
        $this->artisan('payouts:release');
        $this->assertSame([PayoutStatus::Ready, 0], [$payout->fresh()->status, Commission::count()]);
    }

    public function test_the_down_payment_is_never_less_than_the_commission(): void
    {
        $space = $this->venue->spaces()->first();
        $space->update(['down_payment_value' => 1]); // ৳450, less than the ৳2,250 commission
        $booking = $this->confirmedBooking(20, '2250.00');
        $this->assertSame(['2250.00', '2250.00', '0.00', '42750.00'], [$booking->down_payment_amount, $booking->commission_amount, $booking->owner_payout_amount, $booking->balance_due_at_venue]);
        $this->assertNull($booking->payout); // all of it is our commission: nothing to pay out, nothing to owe
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $booking))->assertOk()->assertSee('−৳2,250')->assertDontSee('you pay after the event');

        // Cancelled late: no event, no commission, so the owner gets what the customer doesn't get back.
        $this->booking = $booking;
        $this->travelTo($booking->booking_date->copy()->subDays(5)->setTime(10, 0));
        $this->cancelByCustomer(112500);
        $this->assertSame(['1125.00', PayoutStatus::OnHold], [$booking->payout()->first()->amount, $booking->payout()->first()->status]);

        $space->update(['down_payment_type' => 'fixed', 'down_payment_value' => 1000]);
        $this->assertSame('৳1,000 fixed, at least 5%', $space->fresh()->downPaymentLabel());
        $this->assertSame('5%', $space->fresh()->forceFill(['down_payment_type' => 'percent', 'down_payment_value' => 2])->downPaymentLabel());
    }

    public function test_a_completed_booking_has_no_commission_to_pay(): void
    {
        $this->travelTo($this->booking->booking_date->copy()->addDay()->setTime(10, 0));
        $this->artisan('bookings:process');
        $this->assertSame([BookingStatus::Completed, 0], [$this->booking->fresh()->status, Commission::count()]);
        $this->actingAs($this->owner)->get(route('owner.money.index'))->assertOk()->assertDontSee('Commission to pay')->assertSee("You don't pay us anything", false);
        $this->get(route('owner.reports.index'))->assertOk()->assertSee('৳42,750'); // 6,750 + 36,000 at the venue
    }

    public function test_admin_changes_an_amount(): void
    {
        $payout = Payout::sole();
        $adjust = fn (string $amount, int $expected) => $this->actingAs($this->admin)->post(route('admin.payouts.adjust', $payout), ['amount' => $amount, 'expected' => $expected, 'note' => 'Air conditioning broke']);
        $adjust('9000.01', 675000)->assertSessionHasErrors('amount'); // up to the whole down payment: that gives the commission back
        $adjust('7000', 675000)->assertSessionHas('status');
        $adjust('5000', 675000)->assertSessionHas('error'); // an old page
        $this->assertSame(['7000.00', 'Air conditioning broke'], [$payout->fresh()->amount, $payout->fresh()->note]);
        $adjust('0', 700000)->assertSessionHas('status');
        $this->assertSame(PayoutStatus::Cancelled, $payout->fresh()->status);
    }

    public function test_commission_is_due_a_week_after_the_event_and_paid_online(): void
    {
        $this->assertSame(0, Commission::count());
        $commission = $this->commission();
        $this->assertSame(['2250.00', $this->booking->booking_date->addDays(7)->toDateString()], [$commission->amount, $commission->due_on->toDateString()]);
        $this->actingAs($this->owner)->get(route('owner.money.index'))->assertOk()->assertSee('Pay ৳2,250 online');

        $first = $this->payOnline($commission)->assertRedirectContains('https://stripe.test/')->headers->get('Location');
        $this->assertSame($first, $this->payOnline($commission)->headers->get('Location')); // clicking again: the same page
        $this->get(route('owner.commissions.return', $commission))->assertRedirect(route('owner.money.index'));
        $this->assertSame(CommissionStatus::Unpaid, $commission->fresh()->status);

        $this->assertSame(225000, $this->sessions[array_key_last($this->sessions)]['amount_total']);
        $this->payAtStripe();
        $this->get(route('owner.commissions.return', $commission))->assertSessionHas('status', 'Commission paid. Thank you!');
        $commission->refresh();
        $this->assertSame([CommissionStatus::Paid, 'stripe', 'pi_commission'], [$commission->status, $commission->method, $commission->transaction_id]);
        $this->payOnline($commission)->assertRedirect(route('owner.money.index'));
        $this->get(route('owner.money.index'))->assertOk()->assertSee('online');
        $this->assertCount(1, $this->sessions);
    }

    public function test_an_owner_who_never_comes_back_and_a_page_that_expired(): void
    {
        $commission = $this->commission();
        $this->payOnline($commission);
        $this->sessions[array_key_last($this->sessions)]['status'] = 'expired';
        $this->travel(4)->minutes();
        $this->artisan('commissions:process')->assertSuccessful();
        $this->assertSame([null, 2], [$commission->fresh()->session_id, $commission->fresh()->attempt]);

        $this->payOnline($commission);
        $this->assertCount(2, $this->sessions);
        $this->payAtStripe();
        $this->travel(4)->minutes();
        $this->artisan('commissions:process');
        $this->assertSame(CommissionStatus::Paid, $commission->fresh()->status);
    }

    public function test_a_payment_that_does_not_match_is_not_accepted(): void
    {
        $commission = $this->commission();
        $this->payOnline($commission);
        $this->payAtStripe(['amount_total' => 100]);
        $this->get(route('owner.commissions.return', $commission));
        $this->assertSame(CommissionStatus::Unpaid, $commission->fresh()->status);
        $this->assertStringContainsString('pi_commission', $commission->fresh()->note);
    }

    public function test_overdue_commission_hides_the_venues_until_it_is_paid(): void
    {
        $commission = $this->commission();
        $visible = fn () => [Venue::publiclyVisible()->count(), $this->venue->fresh()->isPubliclyVisible()];
        $this->travelTo($commission->due_on->copy()->setTime(23, 0));
        $this->assertSame([1, true], $visible()); // the due date itself is in time
        $this->travel(2)->hours();
        $this->assertSame([0, false], $visible());
        $this->actingAs($this->customer)->get(route('home'))->assertOk()->assertDontSee('Grand Hall');
        $this->get(route('bookings.create', $this->venue))->assertNotFound();
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertOk()->assertSee('৳2,250 commission is overdue');

        $this->actingAs($this->admin)->get(route('admin.commissions.index'))->assertOk()->assertSee($this->booking->booking_code);
        $this->get(route('admin.commissions.show', $commission))->assertOk()->assertSee('Record a payment');
        $this->post(route('admin.commissions.paid', $commission), ['method' => 'nagad', 'transaction_id' => 'NGD777'])->assertSessionHas('status');
        $this->assertSame([1, true], $visible());
        $this->get(route('admin.commissions.show', $commission))->assertOk()->assertSee('NGD777');
        $this->post(route('admin.commissions.waive', $commission), ['note' => 'Changed my mind'])->assertSessionHas('error');
    }

    public function test_recording_a_payment_closes_the_online_page_first(): void
    {
        $commission = $this->commission();
        $this->payOnline($commission);
        $record = fn () => $this->actingAs($this->admin)->post(route('admin.commissions.paid', $commission), ['method' => 'bank', 'transaction_id' => 'BANK1']);

        $this->down = true;
        $record()->assertSessionHas('error');
        $this->assertSame(CommissionStatus::Unpaid, $commission->fresh()->status);

        $this->down = false;
        $record()->assertSessionHas('status');
        $this->assertSame('expired', $this->sessions[array_key_last($this->sessions)]['status']);
        $this->assertSame('bank', $commission->fresh()->method);
    }

    public function test_an_online_payment_wins_over_recording_it_by_hand(): void
    {
        $commission = $this->commission();
        $this->payOnline($commission);
        $this->payAtStripe();
        $this->actingAs($this->admin)->post(route('admin.commissions.waive', $commission), ['note' => 'No event'])->assertSessionHas('error');
        $this->assertSame([CommissionStatus::Paid, 'stripe'], [$commission->fresh()->status, $commission->fresh()->method]);
    }

    public function test_reminders_before_the_due_date_after_it_and_then_weekly(): void
    {
        $due = $this->commission()->due_on;
        $sent = fn () => Notification::sent($this->owner, OwnerMoneyUpdate::class)->count();
        $run = function (int $day, int $hour = 10) use ($due) {
            $this->travelTo($due->copy()->addDays($day)->setTime($hour, 0));
            $this->artisan('commissions:process')->assertSuccessful();
        };

        $counts = [];
        foreach ([[-3, 10], [-2, 3], [-2, 10], [-1, 10], [0, 10], [1, 10], [1, 11], [5, 10], [8, 10], [9, 10]] as [$day, $hour]) {
            $run($day, $hour);
            $counts[] = $sent();
        }
        $this->assertSame([0, 0, 1, 1, 1, 2, 2, 2, 3, 3], $counts);
        $this->assertStringContainsString('hidden', Notification::sent($this->owner, OwnerMoneyUpdate::class)->last()->lines[0]);
    }

    public function test_who_gets_in(): void
    {
        $commission = $this->commission();
        $payout = Payout::sole();
        $this->actingAs(User::factory()->owner()->create())->post(route('owner.commissions.pay', $commission))->assertForbidden();
        $this->get(route('owner.money.index'))->assertOk()->assertDontSee($this->booking->booking_code);
        $this->actingAs($this->customer)->get(route('owner.money.index'))->assertForbidden();

        $moderator = User::factory()->moderator()->create();
        $this->actingAs($moderator)->get(route('admin.payouts.index'))->assertForbidden();
        $this->post(route('admin.payouts.paid', $payout))->assertForbidden();
        $this->post(route('admin.commissions.waive', $commission))->assertForbidden();
        $moderator->permissions()->attach(Permission::where('key', 'payouts.manage')->value('id'));
        $this->actingAs($moderator->fresh())->get(route('admin.commissions.index', ['tab' => 'unpaid']))->assertOk()->assertSee($this->booking->booking_code);
        $this->assertSame(BookingStatus::Completed, $this->booking->fresh()->status);
    }
}
