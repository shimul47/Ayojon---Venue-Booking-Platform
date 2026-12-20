<?php

namespace Tests\Feature;

use App\Enums\VenueStatus;
use App\Models\City;
use App\Models\Space;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use Database\Seeders\CitySeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerVenueTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlatformSettingSeeder::class, CitySeeder::class, VenueLookupSeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->owner->ownerProfile()->create(['business_name' => 'Test Halls']);
    }

    private function venueData(array $overrides = []): array
    {
        return [
            'name' => 'Grand Celebration Hall',
            'category_id' => VenueCategory::first()->id,
            'city_id' => City::first()->id,
            'area' => 'Gulshan 2',
            'address' => 'House 12, Road 45',
            'amenities' => [1, 2],
            ...$overrides,
        ];
    }

    private function makeVenue(VenueStatus $status = VenueStatus::Draft, ?User $owner = null): Venue
    {
        $venue = new Venue($this->venueData());
        $venue->owner_id = ($owner ?? $this->owner)->id;
        $venue->status = $status;
        $venue->save();

        return $venue;
    }

    private function slotSpace(array $overrides = []): array
    {
        return [
            'name' => 'Hall B', 'capacity_min' => 50, 'capacity_max' => 150, 'booking_mode' => 'slot',
            'slots' => [
                ['name' => 'Morning', 'start_time' => '09:00', 'end_time' => '13:00', 'price' => 15000, 'weekend_price' => 18000],
                ['name' => 'Evening', 'start_time' => '17:00', 'end_time' => '00:00', 'price' => 20000, 'weekend_price' => ''],
            ],
            'down_payment_type' => 'percent', 'down_payment_value' => 20, 'is_active' => '1',
            ...$overrides,
        ];
    }

    public function test_owner_creates_a_draft_venue_with_amenities(): void
    {
        $this->actingAs($this->owner)->post(route('owner.venues.store'), $this->venueData())
            ->assertRedirect();

        $venue = Venue::firstOrFail();
        $this->assertSame(VenueStatus::Draft, $venue->status);
        $this->assertSame($this->owner->id, $venue->owner_id);
        $this->assertSame('grand-celebration-hall', $venue->slug);
        $this->assertCount(2, $venue->amenities);

        $this->get(route('owner.venues.edit', $venue))->assertOk()->assertSee('Grand Celebration Hall');
    }

    public function test_slugs_are_unique(): void
    {
        $this->makeVenue();
        $this->assertSame('grand-celebration-hall-2', $this->makeVenue()->slug);
    }

    public function test_owner_cannot_touch_another_owners_venue(): void
    {
        $other = User::factory()->owner()->create();
        $venue = $this->makeVenue(owner: $other);

        $this->actingAs($this->owner)->get(route('owner.venues.edit', $venue))->assertForbidden();
        $this->actingAs($this->owner)->put(route('owner.venues.update', $venue), $this->venueData())->assertForbidden();
        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $this->slotSpace())->assertForbidden();
    }

    public function test_customer_cannot_open_the_venue_editor(): void
    {
        $this->actingAs(User::factory()->create())->get(route('owner.venues.index'))->assertForbidden();
    }

    public function test_slot_space_is_saved_with_midnight_as_24_00(): void
    {
        $venue = $this->makeVenue();

        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $this->slotSpace())
            ->assertRedirect(route('owner.venues.edit', $venue));

        $space = $venue->spaces()->with('slots')->firstOrFail();
        $this->assertNull($space->base_price);
        $this->assertCount(2, $space->slots);
        $this->assertSame('24:00:00', $space->slots[1]->end_time);
        $this->assertNull($space->slots[1]->weekend_price);
        $this->assertSame('from ৳15,000 / slot', $space->priceLabel());
        $this->assertSame('Slots: Morning 9:00 AM–1:00 PM, Evening 5:00 PM–12:00 AM', $space->bookedByLabel());
    }

    public function test_editing_slots_updates_creates_and_deletes_rows(): void
    {
        $venue = $this->makeVenue();
        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $this->slotSpace());
        $space = Space::firstOrFail();
        $morning = $space->slots()->where('name', 'Morning')->first();

        $this->put(route('owner.venues.spaces.update', [$venue, $space]), $this->slotSpace(['slots' => [
            ['id' => $morning->id, 'name' => 'Morning', 'start_time' => '10:00', 'end_time' => '14:00', 'price' => 16000],
            ['name' => 'Night', 'start_time' => '19:00', 'end_time' => '23:00', 'price' => 22000],
        ]]))->assertRedirect();

        $this->assertSame(['Morning', 'Night'], $space->slots()->pluck('name')->all());
        $this->assertSame('10:00:00', $morning->fresh()->start_time);
    }

    public function test_slot_must_end_after_it_starts(): void
    {
        $venue = $this->makeVenue();

        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $this->slotSpace(['slots' => [
            ['name' => 'Bad', 'start_time' => '18:00', 'end_time' => '17:00', 'price' => 1000],
        ]]))->assertSessionHasErrors('slots.0.end_time');
    }

    public function test_hourly_space_rules(): void
    {
        $venue = $this->makeVenue();
        $hourly = [
            'name' => 'Rooftop', 'capacity_min' => 30, 'capacity_max' => 120, 'booking_mode' => 'hourly',
            'base_price' => 4000, 'weekend_price' => 5000, 'open_time' => '16:00', 'close_time' => '00:00',
            'min_hours' => 3, 'max_hours' => 8, 'down_payment_type' => 'fixed', 'down_payment_value' => 3000,
        ];

        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $hourly)->assertSessionHasNoErrors();
        $space = Space::firstOrFail();
        $this->assertSame('24:00:00', $space->close_time);
        $this->assertSame(12000.0, $space->cheapestTotal()); // 3 h × ৳4,000

        // Minimum booking longer than the opening hours
        $this->post(route('owner.venues.spaces.store', $venue), [...$hourly, 'open_time' => '22:00', 'min_hours' => 3])
            ->assertSessionHasErrors('min_hours');
    }

    public function test_down_payment_limits(): void
    {
        $venue = $this->makeVenue();
        $fullDay = [
            'name' => 'Hall A', 'capacity_min' => 200, 'capacity_max' => 500, 'booking_mode' => 'full_day',
            'base_price' => 45000, 'weekend_price' => 55000, 'down_payment_type' => 'percent', 'down_payment_value' => 120,
        ];

        $this->actingAs($this->owner)->post(route('owner.venues.spaces.store', $venue), $fullDay)
            ->assertSessionHasErrors('down_payment_value'); // over 100%

        $this->post(route('owner.venues.spaces.store', $venue), [...$fullDay, 'down_payment_type' => 'fixed', 'down_payment_value' => 50000])
            ->assertSessionHasErrors('down_payment_value'); // more than the cheapest booking (৳45,000)

        // Any down payment is fine otherwise. Below the commission, customers pay the commission as the down payment.
        $this->post(route('owner.venues.spaces.store', $venue), [...$fullDay, 'down_payment_type' => 'percent', 'down_payment_value' => 1])
            ->assertSessionHasNoErrors();
    }

    public function test_submit_requires_a_space_and_a_photo(): void
    {
        Storage::fake('public');
        $venue = $this->makeVenue();

        $this->actingAs($this->owner)->put(route('owner.venues.update', $venue), [...$this->venueData(), 'action' => 'submit'])
            ->assertSessionHas('error');
        $this->assertSame(VenueStatus::Draft, $venue->fresh()->status);

        $this->post(route('owner.venues.spaces.store', $venue), $this->slotSpace());
        $this->post(route('owner.venues.media.store', $venue), [
            'files' => [UploadedFile::fake()->create('hall.jpg', 200, 'image/jpeg')],
        ])->assertSessionHasNoErrors();

        $media = $venue->media()->firstOrFail();
        $this->assertTrue($media->is_cover);
        Storage::disk('public')->assertExists($media->path);

        $this->put(route('owner.venues.update', $venue), [...$this->venueData(), 'action' => 'submit'])
            ->assertSessionHas('status');
        $this->assertSame(VenueStatus::Pending, $venue->fresh()->status);
    }

    public function test_editing_an_approved_venue_sends_it_back_to_review(): void
    {
        $venue = $this->makeVenue(VenueStatus::Approved);

        $this->actingAs($this->owner)->put(route('owner.venues.update', $venue), $this->venueData(['name' => 'New name']));

        $this->assertSame(VenueStatus::Pending, $venue->fresh()->status);
    }

    public function test_deleting_the_cover_promotes_the_next_photo(): void
    {
        Storage::fake('public');
        $venue = $this->makeVenue();

        $this->actingAs($this->owner)->post(route('owner.venues.media.store', $venue), ['files' => [
            UploadedFile::fake()->create('a.jpg', 100, 'image/jpeg'),
            UploadedFile::fake()->create('b.jpg', 100, 'image/jpeg'),
        ]]);
        [$first, $second] = $venue->media()->orderBy('id')->get();

        $this->delete(route('owner.venues.media.destroy', [$venue, $first]))->assertRedirect();

        Storage::disk('public')->assertMissing($first->path);
        $this->assertTrue($second->fresh()->is_cover);
    }

    public function test_only_draft_or_rejected_venues_can_be_deleted(): void
    {
        $approved = $this->makeVenue(VenueStatus::Approved);
        $draft = $this->makeVenue();

        $this->actingAs($this->owner)->delete(route('owner.venues.destroy', $approved))->assertForbidden();
        $this->delete(route('owner.venues.destroy', $draft))->assertRedirect(route('owner.venues.index'));
        $this->assertSoftDeleted($draft);
    }

    public function test_business_profile_can_be_updated(): void
    {
        $this->actingAs($this->owner)->put(route('owner.profile.update'), [
            'business_name' => 'Karim Halls Ltd.', 'business_phone' => '01711-000000', 'city_id' => City::first()->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Karim Halls Ltd.', $this->owner->ownerProfile->fresh()->business_name);
        $this->assertSame('01711000000', $this->owner->ownerProfile->fresh()->business_phone);
    }

    public function test_space_editor_page_renders(): void
    {
        $venue = $this->makeVenue();

        $this->actingAs($this->owner)->get(route('owner.venues.spaces.create', $venue))
            ->assertOk()->assertSee('How customers book this space')->assertSee('5% of the total booking price');
    }
}
