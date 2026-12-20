<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Permission;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Queries\BookingReport;
use Carbon\CarbonImmutable;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\RefundPolicySeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Dashboard figures, report pages, CSV and PDF. Every booking: ৳50,000, ৳10,000 down payment, ৳2,500 commission kept from it. */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);
        $this->travelTo('2026-06-15 10:00');
        $this->owner = User::factory()->owner()->create(['name' => 'Karim Mia']);
        $this->customer = User::factory()->create(['name' => 'Rahim Uddin']);
        $this->venue = $this->venue($this->owner, 'Grand Hall');
    }

    private function venue(User $owner, string $name): Venue
    {
        $venue = new Venue(['name' => $name, 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $venue->owner_id = $owner->id;
        $venue->status = VenueStatus::Approved;
        $venue->save();
        $venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 1, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 50000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);

        return $venue;
    }

    /**
     * A booking for this day, made and confirmed shortly before; completed if the day is over on 15 June 2026.
     * $old: made before 21 Dec 2026, when the owner got the whole down payment and paid the commission after the event.
     */
    private function booking(string $day, ?Venue $venue = null, bool $confirm = true, bool $old = false): Booking
    {
        $venue ??= $this->venue;
        $this->travelTo(CarbonImmutable::parse($day)->subDays(10)->setTime(10, 0));
        $this->actingAs($this->customer)->post(route('bookings.store', $venue), ['space_id' => $venue->spaces()->first()->id, 'guest_count' => 200, 'date' => $day])->assertSessionHasNoErrors();
        $booking = Booking::latest('id')->first();
        $old && $booking->forceFill(['owner_payout_amount' => $booking->down_payment_amount])->save();
        if ($confirm) {
            $this->assertTrue($booking->approve($venue->owner) && $booking->confirm('paid'));
        }
        $this->travelTo('2026-06-15 10:00');
        if ($confirm && $day < '2026-06-15') {
            $this->assertTrue($booking->complete());
            $booking->commission?->forceFill(['status' => 'paid'])->save(); // overdue, it would hide the venue
        }

        return $booking->fresh();
    }

    private function report(?User $owner = null, string $from = '2026-01-01', string $to = '2026-12-31'): BookingReport
    {
        return new BookingReport(CarbonImmutable::parse($from), CarbonImmutable::parse($to), $owner);
    }

    public function test_totals_count_what_the_owner_really_keeps(): void
    {
        $this->booking('2026-03-10', old: true);           // older booking: 10,000 + 40,000 − 2,500 paid afterwards = 47,500
        $waived = $this->booking('2026-04-10');
        $waived->payout->forceFill(['amount' => 10000])->save();       // an admin gave the commission back: 50,000
        $reduced = $this->booking('2026-05-10');
        $reduced->payout->forceFill(['amount' => 4000])->save();        // the owner bore part of a refund: 4,000 + 40,000 = 44,000
        $this->booking('2026-07-01');                       // still to come
        $this->booking('2026-07-20', confirm: false);       // only a request
        $late = $this->booking('2026-06-20');
        $late->cancelPaid($this->customer, null);
        $late->payout->forceFill(['amount' => 5000])->save();           // cancelled late: the owner keeps 5,000
        $early = $this->booking('2026-06-25');
        $early->cancelPaid($this->customer, null);
        $early->payout->forceFill(['amount' => 0, 'status' => 'cancelled'])->save(); // the customer got everything back
        $this->booking('2025-12-31');                       // another year

        $this->assertEquals([
            'completed' => 3, 'upcoming' => 1, 'cancelled' => 1, 'value' => 150000, 'commission' => 5000,
            'earned' => 146500, 'upcoming_value' => 50000, 'expected' => 47500,
        ], $this->report($this->owner)->totals());

        $months = $this->report($this->owner)->months();
        $this->assertCount(12, $months);
        $this->assertSame([0, 1, 0, 1], [$months['2026-01']['count'], $months['2026-03']['count'], $months['2026-06']['count'], $months['2026-07']['count']]);
        $this->assertSame(44000.0, $months['2026-05']['earned']);
        $this->assertEqualsWithDelta(146500 + 47500, $this->report($this->owner)->bookings()->get()->sum('earned'), 0.001); // the list adds up to the totals
    }

    public function test_the_first_and_last_day_belong_to_the_period(): void
    {
        $this->booking('2026-03-01');
        $this->booking('2026-03-31');
        $this->booking('2026-04-01');
        $this->assertSame(2, $this->report(null, '2026-03-01', '2026-03-31')->totals()['completed']);
        $this->assertSame(2, $this->report(null, '2026-03-01', '2026-03-31')->months()['2026-03']['count']);
    }

    public function test_owners_see_and_export_only_their_own_bookings(): void
    {
        $mine = $this->booking('2026-03-10');
        $other = $this->venue(User::factory()->owner()->create(), 'Other Hall');
        $theirs = $this->booking('2026-03-11', $other);

        $this->actingAs($this->owner)->get(route('owner.reports.index'))->assertOk()->assertSee($mine->booking_code)->assertSee('৳47,500')->assertDontSee($theirs->booking_code)->assertDontSee('Other Hall');
        $this->get(route('owner.reports.index', ['venue' => $other->id]))->assertOk()->assertDontSee($theirs->booking_code);
        $csv = $this->get(route('owner.reports.csv', ['venue' => $other->id]))->assertOk()->streamedContent();
        $this->assertStringNotContainsString($theirs->booking_code, $csv);
        $this->actingAs($this->customer)->get(route('owner.reports.csv'))->assertForbidden();
        auth()->logout();
        $this->get(route('owner.reports.pdf'))->assertRedirect(route('login'));
    }

    public function test_csv_opens_safely_in_excel(): void
    {
        $this->customer->update(['name' => '=HYPERLINK("http://bad.test","রহিম")']);
        $booking = $this->booking('2026-03-10');
        $response = $this->actingAs($this->owner)->get(route('owner.reports.csv', ['from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk()->assertDownload('bookings-2026-03-01-to-2026-03-31.csv');
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim(substr($csv, 3))));
        $this->assertCount(2, $lines);
        $row = array_combine($lines[0], $lines[1]);
        $this->assertSame([$booking->booking_code, '2026-03-10', 'Grand Hall', '50000.00', '10000.00', '2500.00', '47500.00'],
            [$row['Booking'], $row['Event date'], $row['Venue'], $row['Total (BDT)'], $row['Down payment (BDT)'], $row['Commission (BDT)'], $row['Owner earns (BDT)']]);
        $this->assertSame('\'=HYPERLINK("http://bad.test","রহিম")', $row['Customer']);
    }

    public function test_pdf_is_made(): void
    {
        $this->booking('2026-03-10');
        $this->actingAs($this->owner);
        foreach ([[], ['from' => '2024-01-01', 'to' => '2024-02-01']] as $query) { // with a booking, and empty
            $pdf = $this->get(route('owner.reports.pdf', $query))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        }
    }

    public function test_strange_filters_do_no_harm(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('owner.reports.index', ['from' => '2026-02-31', 'to' => ['x'], 'venue' => 'abc']))->assertOk()->assertSee('1 Jan 2026 – 31 Dec 2026');
        $this->get(route('owner.reports.index', ['from' => '2026-05-01', 'to' => '2026-03-01']))->assertSee('1 Mar 2026 – 1 May 2026');
        $this->get(route('owner.reports.index', ['from' => '2020-01-01', 'to' => '2026-01-01']))->assertSee('1 Jan 2020 – 31 Dec 2021');
    }

    public function test_admin_reports_need_the_permission_and_hide_customers_without_bookings_view(): void
    {
        $booking = $this->booking('2026-03-10');
        $this->booking('2026-03-11', $this->venue(User::factory()->owner()->create(), 'Other Hall'));
        $with = function (string ...$keys): User {
            $moderator = User::factory()->moderator()->create();
            $moderator->permissions()->attach(Permission::whereIn('key', $keys)->pluck('id'));

            return $moderator;
        };

        $this->actingAs($with('reports.view'))->get(route('admin.reports.index'))->assertOk()->assertSee('Top venues')->assertSee('Other Hall')->assertSee('৳5,000')->assertDontSee('Rahim Uddin');
        $this->assertStringNotContainsString('Rahim', $this->get(route('admin.reports.csv'))->streamedContent());
        $this->get(route('admin.reports.pdf'))->assertOk();
        $this->get(route('admin.dashboard'))->assertSee('Booking value this month')->assertSee('Active venues');

        $this->actingAs($with('reports.view', 'bookings.view'))->get(route('admin.reports.index'))->assertSee('Rahim Uddin')->assertSee(route('admin.bookings.show', $booking));
        $this->actingAs($with('bookings.view'))->get(route('admin.reports.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Active venues');
    }

    public function test_the_owner_dashboard_shows_requests_bookings_earnings_and_rating(): void
    {
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertOk()->assertSee('No open requests')->assertSee('No reviews yet')->assertSee('No bookings in these months');

        $this->booking('2026-03-10');
        $this->booking('2026-07-01');
        $request = $this->booking('2026-06-24', confirm: false);
        $request->forceFill(['respond_by' => now()->addHours(3)])->save();
        $second = $this->venue($this->owner, 'Second Hall');
        $this->venue->forceFill(['avg_rating' => 5, 'review_count' => 1])->save();
        $second->forceFill(['avg_rating' => 4, 'review_count' => 3])->save();

        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertSeeInOrder(['Requests waiting for you', '1', 'Answer the first by 15 Jun, 1:00 PM', 'Upcoming bookings', '1', 'Next: 1 Jul 2026', 'Earned in 2026', '৳47,500', '4.3 of 5', '4 reviews', 'March 2026: 1']);
        $this->from(route('owner.dashboard'))->post(route('owner.bookings.approve', $request))->assertRedirect(route('owner.dashboard'));
        $this->assertSame(BookingStatus::Approved, $request->fresh()->status);
    }
}
