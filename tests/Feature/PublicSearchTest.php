<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Enums\VenueStatus;
use App\Models\Amenity;
use App\Models\City;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Queries\VenueSearch;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\RefundPolicySeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->owner->ownerProfile()->create(['business_name' => 'Nibir Events', 'business_phone' => '01711000000']);
    }

    /** A venue with one full-day space (৳45,000 weekday / ৳55,000 weekend, 500 guests) unless spaces are given. */
    private function venue(string $name, array $attributes = [], ?array $spaces = null, VenueStatus $status = VenueStatus::Approved, ?User $owner = null): Venue
    {
        $venue = new Venue(array_merge([
            'name' => $name,
            'category_id' => VenueCategory::first()->id,
            'city_id' => City::where('slug', 'dhaka')->value('id'),
            'address' => 'Road 1', 'area' => 'Gulshan',
            'contact_phone' => '01999888777',
        ], $attributes));
        $venue->owner_id = ($owner ?? $this->owner)->id;
        $venue->status = $status;
        $venue->save();

        $spaces ??= [['booking_mode' => 'full_day', 'base_price' => 45000, 'weekend_price' => 55000, 'capacity_max' => 500]];
        foreach ($spaces as $space) {
            $slots = $space['slots'] ?? [];
            unset($space['slots']);
            $created = $venue->spaces()->create(array_merge([
                'name' => 'Hall '.uniqid(), 'capacity_min' => 1, 'capacity_max' => 300,
                'down_payment_type' => 'percent', 'down_payment_value' => 20,
            ], $space));
            foreach ($slots as $slot) {
                $created->slots()->create($slot);
            }
        }

        return $venue;
    }

    private function customer(): User
    {
        return User::factory()->create();
    }

    public function test_home_lists_only_public_venues(): void
    {
        $this->venue('Live Hall');
        $this->venue('Waiting Hall', status: VenueStatus::Pending);
        $suspendedOwner = User::factory()->owner()->create(['status' => UserStatus::Suspended]);
        $this->venue('Banned Owner Hall', owner: $suspendedOwner);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Live Hall')
            ->assertDontSee('Waiting Hall')
            ->assertDontSee('Banned Owner Hall')
            ->assertSee('From')->assertSee('৳45,000');
    }

    public function test_filters_by_city_area_guests_category_and_amenities(): void
    {
        $parking = Amenity::first();
        $ac = Amenity::skip(1)->first();
        $big = $this->venue('Big Hall');
        $big->amenities()->attach([$parking->id, $ac->id]);
        $small = $this->venue('Small Hall', ['area' => 'Mirpur'], [['booking_mode' => 'full_day', 'base_price' => 10000, 'capacity_max' => 80]]);
        $small->amenities()->attach($parking->id);
        $this->venue('Ctg Hall', ['city_id' => City::where('slug', 'chattogram')->value('id')]);

        $this->get(route('home', ['filtered' => 1, 'guests' => 200]))->assertSee('Big Hall')->assertDontSee('Small Hall');
        $this->get(route('home', ['area' => 'mirpur']))->assertSee('Small Hall')->assertDontSee('Big Hall');
        $this->get(route('home', ['city' => City::where('slug', 'chattogram')->value('id')]))
            ->assertSee('Ctg Hall')->assertDontSee('Big Hall');
        $this->get(route('home', ['amenities' => [$parking->id, $ac->id]]))->assertSee('Big Hall')->assertDontSee('Small Hall');
        $this->get(route('home', ['categories' => [VenueCategory::skip(1)->first()->id]]))->assertSee('No venues match your search.');
    }

    public function test_budget_uses_min_hours_for_hourly_and_slot_prices(): void
    {
        // Hourly: 3 h minimum × ৳4,000 = ৳12,000 cheapest booking.
        $this->venue('Sky Terrace', spaces: [[
            'booking_mode' => 'hourly', 'base_price' => 4000, 'open_time' => '16:00', 'close_time' => '24:00', 'min_hours' => 3, 'max_hours' => 8,
        ]]);
        $this->venue('Slot Hall', spaces: [[
            'booking_mode' => 'slot',
            'slots' => [['name' => 'Morning', 'start_time' => '09:00', 'end_time' => '13:00', 'price' => 15000, 'weekend_price' => 18000]],
        ]]);
        $this->venue('Expensive Hall'); // ৳45,000 – ৳55,000

        $this->get(route('home', ['max_budget' => 11000]))->assertSee('No venues match your search.');
        $this->get(route('home', ['max_budget' => 12000]))->assertSee('Sky Terrace')->assertDontSee('Slot Hall');
        $this->get(route('home', ['min_budget' => 16000, 'max_budget' => 20000]))->assertSee('Slot Hall')->assertDontSee('Sky Terrace');
        // Weekend price ৳55,000 falls inside 50k–60k even though the weekday price doesn't.
        $this->get(route('home', ['min_budget' => 50000, 'max_budget' => 60000]))->assertSee('Expensive Hall')->assertDontSee('Slot Hall');
        $this->get(route('home', ['modes' => ['hourly']]))->assertSee('Sky Terrace')->assertDontSee('Expensive Hall');
    }

    public function test_sort_by_price_and_from_price(): void
    {
        $this->venue('Pricey Hall');
        $this->venue('Cheap Hall', spaces: [['booking_mode' => 'full_day', 'base_price' => 9000, 'weekend_price' => 12000]]);

        $this->get(route('home', ['sort' => 'price_low']))->assertSeeInOrder(['Cheap Hall', 'Pricey Hall']);
        $this->get(route('home', ['sort' => 'price_high']))->assertSeeInOrder(['Pricey Hall', 'Cheap Hall']);

        $prices = VenueSearch::query([], 'price_low')->pluck('from_price', 'name');
        $this->assertEquals(9000, (float) $prices['Cheap Hall']);
    }

    public function test_bad_query_values_are_ignored(): void
    {
        $this->venue('Live Hall');

        $this->get('/?guests[]=x&city=abc&modes=nonsense&min_budget=-5&rating=9&sort=drop&area[]=x')
            ->assertOk()->assertSee('Live Hall');

        $this->assertSame(['min_budget' => 1000, 'max_budget' => 5000], VenueSearch::clean(['min_budget' => 5000, 'max_budget' => 1000]));
    }

    public function test_venue_page_shows_details_refund_policy_and_hides_contact_from_guests(): void
    {
        $venue = $this->venue('Live Hall', ['house_rules' => 'No fireworks.']);

        $this->get(route('venues.show', $venue))
            ->assertOk()
            ->assertSee('Live Hall')->assertSee('No fireworks.')
            ->assertSee('৳45,000 / day')->assertSee('৳55,000 / day')->assertSee('20%')
            ->assertSee('7 or more days before the event: 100% of the down payment back')
            ->assertSee('Less than 3 days before the event: no refund')
            ->assertSee('Nibir Events')
            ->assertDontSee('01999888777')
            ->assertSee("to see the owner's contact details", false);

        $this->actingAs($this->customer())->get(route('venues.show', $venue))->assertSee('01999888777');
    }

    public function test_hidden_venue_is_404_for_public_but_owner_can_preview(): void
    {
        $venue = $this->venue('Waiting Hall', status: VenueStatus::Pending);

        $this->get(route('venues.show', $venue))->assertNotFound();
        $this->actingAs($this->customer())->get(route('venues.show', $venue))->assertNotFound();
        $this->actingAs($this->owner)->get(route('venues.show', $venue))->assertOk()->assertSee('Preview: this venue is');
    }

    public function test_customer_can_save_and_unsave_a_venue(): void
    {
        $venue = $this->venue('Live Hall');
        $customer = $this->customer();

        $this->actingAs($customer)->postJson(route('wishlist.toggle', $venue))->assertJson(['saved' => true]);
        $this->assertTrue($customer->wishlist()->whereKey($venue->id)->exists());

        $this->get(route('wishlist.index'))->assertOk()->assertSee('Live Hall');

        $this->post(route('wishlist.toggle', $venue))->assertRedirect()->assertSessionHas('status', 'Removed from your wishlist.');
        $this->assertFalse($customer->wishlist()->exists());
    }

    public function test_wishlist_is_for_customers_and_public_venues_only(): void
    {
        $venue = $this->venue('Live Hall');
        $pending = $this->venue('Waiting Hall', status: VenueStatus::Pending);

        $this->post(route('wishlist.toggle', $venue))->assertRedirect(route('login'));
        $this->actingAs($this->owner)->post(route('wishlist.toggle', $venue))->assertForbidden();
        $this->actingAs($this->customer())->post(route('wishlist.toggle', $pending))->assertNotFound();
    }

    public function test_customer_preset_filters_home_until_turned_off(): void
    {
        $this->venue('Big Hall');
        $this->venue('Small Hall', spaces: [['booking_mode' => 'full_day', 'base_price' => 10000, 'capacity_max' => 80]]);
        $customer = $this->customer();

        $this->actingAs($customer)->put(route('preset.update'), [
            'city' => City::where('slug', 'dhaka')->value('id'), 'guests' => 200, 'max_budget' => 60000, 'event_type' => 'wedding',
        ])->assertSessionHasNoErrors()->assertRedirect(route('home'));

        $this->assertSame(200, $customer->preset->guest_count);

        // Preset on: only matching venues, with the chips.
        $this->get(route('home'))->assertSee('Your preset is on')->assertSee('200 guests')->assertSee('Up to ৳60,000')
            ->assertSee('Big Hall')->assertDontSee('Small Hall');

        // A search by hand pauses the preset.
        $this->get(route('home', ['filtered' => 1]))->assertSee('paused')->assertSee('Small Hall');

        // Switched off: everything.
        $this->patch(route('preset.toggle'))->assertRedirect(route('home'));
        $this->get(route('home'))->assertSee('Your preset is off')->assertSee('Small Hall');

        $this->delete(route('preset.destroy'))->assertRedirect(route('home'));
        $this->assertNull($customer->fresh()->preset);
    }

    public function test_preset_validation(): void
    {
        $this->actingAs($this->customer())->from(route('preset.edit'))
            ->put(route('preset.update'), ['min_budget' => 50000, 'max_budget' => 1000, 'mode' => 'weekly'])
            ->assertSessionHasErrors(['max_budget', 'mode']);
    }

    public function test_guest_preset_page_and_from_preset_results(): void
    {
        $this->venue('Big Hall');

        $this->get(route('preset.edit'))->assertOk()->assertSee('saved in this browser only')->assertSee('data-guest-preset', false);
        $this->get(route('home', ['guests' => 200, 'from_preset' => 1]))->assertSee('Your preset is on')->assertSee('200 guests');
        $this->actingAs($this->owner)->get(route('preset.edit'))->assertForbidden();
    }
}
