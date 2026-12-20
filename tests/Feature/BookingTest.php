<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ExpiryReason;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Space;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Venue $venue;

    private Space $hall;     // full day ৳45,000 / ৳55,000 weekend, 20% down payment

    private Space $slots;    // Morning ৳15,000, Evening ৳20,000

    private Space $rooftop;  // hourly 4 PM – midnight, ৳4,000/h, 3–8 h, ৳3,000 fixed down payment

    private string $weekday;

    private string $friday;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);

        $this->owner = User::factory()->owner()->create();
        $this->owner->ownerProfile()->create(['business_name' => 'Nibir Events']);
        $this->customer = User::factory()->create(['name' => 'Rahim']);

        $this->venue = new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $this->venue->owner_id = $this->owner->id;
        $this->venue->status = VenueStatus::Approved;
        $this->venue->save();

        $common = ['capacity_min' => 50, 'capacity_max' => 500, 'down_payment_type' => 'percent', 'down_payment_value' => 20];
        $this->hall = $this->venue->spaces()->create([...$common, 'name' => 'Hall A', 'booking_mode' => 'full_day', 'base_price' => 45000, 'weekend_price' => 55000]);
        $this->slots = $this->venue->spaces()->create([...$common, 'name' => 'Hall B', 'booking_mode' => 'slot']);
        $this->slots->slots()->createMany([
            ['name' => 'Morning', 'start_time' => '09:00', 'end_time' => '13:00', 'price' => 15000],
            ['name' => 'Evening', 'start_time' => '17:00', 'end_time' => '23:00', 'price' => 20000],
        ]);
        $this->rooftop = $this->venue->spaces()->create([
            ...$common, 'name' => 'Rooftop', 'booking_mode' => 'hourly', 'base_price' => 4000,
            'open_time' => '16:00', 'close_time' => '24:00', 'min_hours' => 3, 'max_hours' => 8,
            'down_payment_type' => 'fixed', 'down_payment_value' => 3000,
        ]);

        $this->weekday = today()->addDays(10)->next(Carbon::MONDAY)->toDateString();
        $this->friday = today()->addDays(10)->next(Carbon::FRIDAY)->toDateString();
    }

    private function request(Space $space, array $data = [])
    {
        return $this->actingAs($this->customer)->post(route('bookings.store', $this->venue), array_merge([
            'space_id' => $space->id, 'date' => $this->weekday, 'guest_count' => 200, 'event_type' => 'wedding',
        ], $data));
    }

    private function booking(): Booking
    {
        return Booking::latest('id')->firstOrFail();
    }

    public function test_venue_page_shows_the_booking_form_to_customers_and_login_to_guests(): void
    {
        $this->get(route('venues.show', $this->venue))->assertSee('Log in to book');
        $this->actingAs($this->customer)->get(route('venues.show', $this->venue))->assertSee('Check availability');
        $this->actingAs($this->owner)->get(route('venues.show', $this->venue))->assertSee('Only customer accounts can book');
    }

    public function test_request_page_shows_prices_for_the_chosen_date(): void
    {
        $this->actingAs($this->customer)
            ->get(route('bookings.create', ['venue' => $this->venue, 'space' => $this->slots->id, 'date' => $this->weekday]))
            ->assertOk()->assertSee('Morning')->assertSee('৳15,000')->assertSee('Send booking request');

        $this->get(route('bookings.create', ['venue' => $this->venue, 'space' => $this->hall->id, 'date' => $this->friday]))
            ->assertSee('৳55,000')->assertSee('weekend price');
    }

    public function test_full_day_request_locks_the_day_and_copies_the_amounts(): void
    {
        $this->request($this->hall)->assertSessionHasNoErrors()->assertRedirect();

        $booking = $this->booking();
        $this->assertSame(BookingStatus::Pending, $booking->status);
        $this->assertSame(Booking::codeFor($booking->id), $booking->booking_code);
        $this->assertMatchesRegularExpression('/^AJ-\d{4}-\d{6}$/', $booking->booking_code);
        $this->assertSame(48, SpaceOccupancy::where('booking_id', $booking->id)->count());

        // Agreed rule: commission 5% of the total, kept from the down payment; the owner receives the rest.
        $this->assertEquals(45000, $booking->total_price);
        $this->assertEquals(9000, $booking->down_payment_amount);
        $this->assertEquals(9000, $booking->amount_paid_online);
        $this->assertEquals(6750, $booking->owner_payout_amount);
        $this->assertEquals(2250, $booking->commissionWithheld());
        $this->assertEquals(0, $booking->commissionOwed());
        $this->assertEquals(2250, $booking->commission_amount);
        $this->assertEquals(36000, $booking->balance_due_at_venue);
        $this->assertTrue($booking->respond_by->between(now()->addHours(23), now()->addHours(25)));
        $this->assertSame(1, $booking->histories()->count());

        Notification::assertSentTo($this->owner, BookingUpdate::class, fn ($n) => $n->event === 'requested');
    }

    public function test_weekend_price_is_used_on_weekend_days(): void
    {
        $this->request($this->hall, ['date' => $this->friday])->assertSessionHasNoErrors();

        $this->assertTrue($this->booking()->is_weekend);
        $this->assertEquals(55000, $this->booking()->total_price);
    }

    public function test_the_same_time_cannot_be_requested_twice(): void
    {
        $this->request($this->hall)->assertSessionHasNoErrors();

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('bookings.store', $this->venue), [
            'space_id' => $this->hall->id, 'date' => $this->weekday, 'guest_count' => 100,
        ])->assertSessionHasErrors('date');

        $this->assertSame(1, Booking::count());
    }

    public function test_hourly_request_prices_the_hours_and_locks_only_them(): void
    {
        $this->request($this->rooftop, ['start_time' => '17:00', 'end_time' => '20:00'])->assertSessionHasNoErrors();

        $booking = $this->booking();
        $this->assertEquals(12000, $booking->total_price);
        $this->assertEquals(3, (float) $booking->billable_units);
        $this->assertEquals(3000, $booking->down_payment_amount);
        $this->assertSame(range(34, 39), SpaceOccupancy::where('booking_id', $booking->id)->orderBy('unit')->pluck('unit')->all());

        // 8 PM – midnight is still free for someone else.
        $this->request($this->rooftop, ['start_time' => '20:00', 'end_time' => '24:00'])->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());
    }

    public function test_hourly_rules(): void
    {
        $this->request($this->rooftop, ['start_time' => '17:00', 'end_time' => '19:00'])->assertSessionHasErrors('end_time');   // < 3 h
        $this->request($this->rooftop, ['start_time' => '14:00', 'end_time' => '18:00'])->assertSessionHasErrors('start_time'); // before opening
        $this->request($this->rooftop, ['start_time' => '17:15', 'end_time' => '20:15'])->assertSessionHasErrors('start_time'); // not on the half hour
        $this->request($this->rooftop)->assertSessionHasErrors('start_time');                                                    // no times
        $this->assertSame(0, Booking::count());
    }

    public function test_slot_request_and_general_validation(): void
    {
        $morning = $this->slots->slots()->where('name', 'Morning')->first();
        $this->request($this->slots, ['slot_id' => $morning->id])->assertSessionHasNoErrors();
        $this->assertEquals(15000, $this->booking()->total_price);
        $this->assertSame('Morning, 9:00 AM – 1:00 PM', $this->booking()->timeLabel());

        $this->request($this->slots, ['slot_id' => $morning->id])->assertSessionHasErrors('date'); // taken
        $this->request($this->slots)->assertSessionHasErrors('slot_id');
        $this->request($this->hall, ['guest_count' => 900])->assertSessionHasErrors('guest_count');
        $this->request($this->hall, ['date' => today()->toDateString()])->assertSessionHasErrors('date');
        $this->assertSame(1, Booking::count());
    }

    public function test_owners_cannot_book(): void
    {
        $this->actingAs($this->owner)->post(route('bookings.store', $this->venue), ['space_id' => $this->hall->id])->assertForbidden();
    }

    public function test_owner_approves_and_the_customer_is_told_to_pay(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();

        $this->actingAs($this->owner)->get(route('owner.bookings.index'))->assertOk()->assertSee($booking->booking_code)->assertSee('New requests (1)');
        $this->post(route('owner.bookings.approve', $booking))->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingStatus::Approved, $booking->status);
        $this->assertTrue($booking->pay_by->between(now()->addHours(11), now()->addHours(13)));
        $this->assertSame(48, SpaceOccupancy::count()); // still held
        Notification::assertSentTo($this->customer, BookingUpdate::class, fn ($n) => $n->event === 'approved');

        $this->actingAs($this->customer)->get(route('bookings.show', $booking))->assertSee('Pay the down payment of');
    }

    public function test_owner_rejects_with_a_reason_and_the_time_is_released(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();

        $this->actingAs($this->owner)->post(route('owner.bookings.reject', $booking))->assertSessionHasErrors('reason');
        $this->post(route('owner.bookings.reject', $booking), ['reason' => 'Booked offline'])->assertRedirect();

        $this->assertSame(BookingStatus::Rejected, $booking->fresh()->status);
        $this->assertSame(0, SpaceOccupancy::count());
        Notification::assertSentTo($this->customer, BookingUpdate::class, fn ($n) => $n->event === 'rejected');

        // The day can be requested again.
        $this->request($this->hall)->assertSessionHasNoErrors();
    }

    public function test_only_the_right_people_see_and_answer_a_booking(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();
        $otherOwner = User::factory()->owner()->create();

        $this->actingAs($otherOwner)->post(route('owner.bookings.approve', $booking))->assertForbidden();
        $this->actingAs($otherOwner)->get(route('owner.bookings.show', $booking))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('bookings.show', $booking))->assertForbidden();
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $booking))->assertOk()->assertSee('Answer this request')
            ->assertSee('Commission kept from the down payment (5% of the total)')->assertDontSee('Commission you pay after the event');
    }

    public function test_customer_cancels_before_paying(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();

        $this->actingAs($this->customer)->post(route('bookings.cancel', $booking), ['reason' => 'Changed plans'])->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame(0, SpaceOccupancy::count());
        Notification::assertSentTo($this->owner, BookingUpdate::class, fn ($n) => $n->event === 'cancelled');

        $this->post(route('bookings.cancel', $booking))->assertForbidden(); // already closed
    }

    public function test_scheduler_expires_unanswered_and_unpaid_requests(): void
    {
        $this->request($this->hall);
        $unanswered = $this->booking();
        $this->request($this->rooftop, ['start_time' => '17:00', 'end_time' => '20:00']);
        $unpaid = $this->booking();
        $unpaid->approve($this->owner);

        $this->travel(25)->hours();
        $this->artisan('bookings:process')->assertSuccessful();

        $this->assertSame(ExpiryReason::OwnerNoResponse, $unanswered->fresh()->expiry_reason);
        $this->assertSame(ExpiryReason::PaymentTimeout, $unpaid->fresh()->expiry_reason);
        $this->assertSame(0, SpaceOccupancy::count());
        Notification::assertSentTo($this->customer, BookingUpdate::class, fn ($n) => $n->event === 'expired');
    }

    public function test_approving_too_late_expires_the_request_instead(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();
        $this->travel(25)->hours();

        $this->actingAs($this->owner)->post(route('owner.bookings.approve', $booking))->assertSessionHas('error');
        $this->assertSame(BookingStatus::Expired, $booking->fresh()->status);
    }

    public function test_confirmed_bookings_complete_after_the_event_and_balance_can_be_marked_paid(): void
    {
        $this->request($this->hall);
        $booking = $this->booking();
        $booking->forceFill(['status' => BookingStatus::Confirmed, 'confirmed_at' => now()])->save(); // payment comes in Phase 8

        $this->actingAs($this->owner)->post(route('owner.bookings.balance-paid', $booking))->assertRedirect();
        $this->assertSame('paid', $booking->fresh()->balance_status);

        $this->travelTo(Carbon::parse($this->weekday)->addDay()->setTime(1, 0));
        $this->artisan('bookings:process')->assertSuccessful();
        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
        $this->assertSame(48, SpaceOccupancy::count()); // a completed booking keeps its date
    }

    public function test_owner_cannot_block_a_time_a_customer_requested(): void
    {
        $this->request($this->hall);

        $this->actingAs($this->owner)->post(route('owner.blocks.store'), [
            'space_id' => $this->hall->id, 'date' => $this->weekday, 'kind' => 'day',
        ])->assertSessionHasErrors('date');
    }
}
