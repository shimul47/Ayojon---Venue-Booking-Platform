<?php

namespace Tests\Feature;

use App\Enums\VenueStatus;
use App\Exceptions\SlotTakenException;
use App\Models\AvailabilityBlock;
use App\Models\City;
use App\Models\Space;
use App\Models\SpaceOccupancy;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Queries\VenueSearch;
use App\Support\Occupancy;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\RefundPolicySeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->owner->ownerProfile()->create(['business_name' => 'Nibir Events']);
        $this->date = today()->addDays(10)->toDateString();
    }

    private function space(string $mode = 'full_day', array $attributes = [], string $venueName = 'Test Hall'): Space
    {
        $venue = new Venue([
            'name' => $venueName, 'category_id' => VenueCategory::first()->id,
            'city_id' => City::first()->id, 'address' => 'Road 1', 'area' => 'Gulshan',
        ]);
        $venue->owner_id = $this->owner->id;
        $venue->status = VenueStatus::Approved;
        $venue->save();

        $space = $venue->spaces()->create(array_merge([
            'name' => 'Hall A', 'capacity_min' => 1, 'capacity_max' => 300, 'booking_mode' => $mode,
            'base_price' => 4000, 'down_payment_type' => 'percent', 'down_payment_value' => 20,
        ], $mode === 'hourly' ? ['open_time' => '16:00', 'close_time' => '24:00', 'min_hours' => 3] : [], $attributes));

        if ($mode === 'slot') {
            $space->slots()->createMany([
                ['name' => 'Morning', 'start_time' => '09:00', 'end_time' => '13:00', 'price' => 15000],
                ['name' => 'Evening', 'start_time' => '17:00', 'end_time' => '23:00', 'price' => 20000],
            ]);
        }

        return $space;
    }

    private function block(Space $space, array $data = [])
    {
        return $this->actingAs($this->owner)->post(route('owner.blocks.store'), array_merge([
            'space_id' => $space->id, 'date' => $this->date, 'kind' => 'day',
        ], $data));
    }

    public function test_units_split_the_day_into_half_hours(): void
    {
        $this->assertSame(range(34, 45), Occupancy::units('17:00', '23:00'));
        $this->assertSame([46, 47], Occupancy::units('23:00:00', '24:00:00'));
        $this->assertCount(48, Occupancy::wholeDay());
        $this->assertSame('17:30', Occupancy::unitStart(35));
    }

    public function test_the_unique_key_rejects_overlapping_units(): void
    {
        $space = $this->space();
        Occupancy::lock($space, $this->date, Occupancy::units('17:00', '20:00'));
        Occupancy::lock($space, $this->date, Occupancy::units('20:00', '22:00')); // touching, not overlapping

        $this->expectException(SlotTakenException::class);
        Occupancy::lock($space, $this->date, Occupancy::units('21:30', '23:00'));
    }

    public function test_owner_blocks_a_whole_day_and_the_venue_drops_out_of_date_search(): void
    {
        $space = $this->space();

        $this->block($space, ['reason' => 'Offline wedding'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(48, SpaceOccupancy::where('space_id', $space->id)->count());
        $this->assertSame('full', $space->dayStatus(Occupancy::takenOn($space, $this->date)));

        $this->get(route('home', ['date' => $this->date]))->assertSee('No venues match your search.');
        $this->get(route('home', ['date' => today()->addDays(11)->toDateString()]))->assertSee('Test Hall');
    }

    public function test_a_time_that_is_already_taken_cannot_be_blocked_again(): void
    {
        $space = $this->space();
        $this->block($space, ['kind' => 'time', 'start_time' => '17:00', 'end_time' => '20:00']);

        $this->block($space, ['kind' => 'time', 'start_time' => '19:00', 'end_time' => '23:00'])
            ->assertSessionHasErrors('date');

        $this->assertSame(1, AvailabilityBlock::count());
        $this->assertSame(6, SpaceOccupancy::count()); // the failed block left nothing behind
    }

    public function test_slot_space_is_partly_booked_until_every_slot_is_blocked(): void
    {
        $space = $this->space('slot');
        $morning = $space->slots()->where('name', 'Morning')->first();
        $evening = $space->slots()->where('name', 'Evening')->first();

        $this->block($space, ['kind' => 'slot', 'slot_id' => $morning->id])->assertSessionHasNoErrors();
        $space->load('slots');
        $taken = Occupancy::takenOn($space, $this->date);
        $this->assertSame('partial', $space->dayStatus($taken));
        $this->assertSame('Evening free', $space->availabilityNote($taken));
        $this->get(route('home', ['date' => $this->date]))->assertSee('Test Hall');

        $this->block($space, ['kind' => 'slot', 'slot_id' => $evening->id])->assertSessionHasNoErrors();
        $this->assertSame('full', $space->dayStatus(Occupancy::takenOn($space, $this->date)));
        $this->get(route('home', ['date' => $this->date]))->assertSee('No venues match your search.');
    }

    public function test_hourly_space_is_full_when_no_gap_fits_the_minimum_hours(): void
    {
        $space = $this->space('hourly'); // 4 PM – midnight, min 3 h

        $this->block($space, ['kind' => 'time', 'start_time' => '20:00', 'end_time' => '00:00'])->assertSessionHasNoErrors();
        $taken = Occupancy::takenOn($space, $this->date);
        $this->assertSame('partial', $space->dayStatus($taken));
        $this->assertSame('Free 4:00 PM – 8:00 PM', $space->availabilityNote($taken));

        // 4–6 PM left: shorter than 3 hours, so nothing can be booked.
        $this->block($space, ['kind' => 'time', 'start_time' => '18:00', 'end_time' => '20:00'])->assertSessionHasNoErrors();
        $this->assertSame('full', $space->dayStatus(Occupancy::takenOn($space, $this->date)));
        $this->assertContains($space->id, Occupancy::fullSpaceIds($this->date));
    }

    public function test_removing_a_block_frees_the_time(): void
    {
        $space = $this->space();
        $this->block($space);
        $block = AvailabilityBlock::first();

        $this->delete(route('owner.blocks.destroy', $block))->assertRedirect();

        $this->assertSame(0, SpaceOccupancy::count());
        $this->assertSame('free', $space->dayStatus(Occupancy::takenOn($space, $this->date)));
    }

    public function test_owners_can_only_block_their_own_spaces(): void
    {
        $space = $this->space();
        $this->block($space);
        $other = User::factory()->owner()->create();

        $this->actingAs($other)->post(route('owner.blocks.store'), ['space_id' => $space->id, 'date' => $this->date, 'kind' => 'day'])
            ->assertForbidden();
        $this->actingAs($other)->delete(route('owner.blocks.destroy', AvailabilityBlock::first()))->assertForbidden();
        $this->assertSame(1, AvailabilityBlock::count());
    }

    public function test_block_validation(): void
    {
        $space = $this->space();

        $this->block($space, ['date' => today()->subDay()->toDateString()])->assertSessionHasErrors('date');
        $this->block($space, ['kind' => 'time', 'start_time' => '20:00', 'end_time' => '18:00'])->assertSessionHasErrors('end_time');
        $this->block($space, ['kind' => 'time', 'start_time' => '17:15', 'end_time' => '18:00'])->assertSessionHasErrors('start_time');
        $this->block($space, ['kind' => 'slot', 'slot_id' => 999])->assertSessionHasErrors('kind');
        $this->assertSame(0, AvailabilityBlock::count());
    }

    public function test_owner_calendar_and_public_calendar_show_the_block(): void
    {
        $space = $this->space('slot');
        $this->block($space, ['kind' => 'slot', 'slot_id' => $space->slots()->where('name', 'Morning')->value('id'), 'reason' => 'Maintenance']);
        $month = substr($this->date, 0, 7);

        $this->actingAs($this->owner)
            ->get(route('owner.calendar', ['venue' => $space->venue_id, 'space' => $space->id, 'month' => $month]))
            ->assertOk()->assertSee('Upcoming blocks')->assertSee('Maintenance')->assertSee('Evening free');

        auth()->logout();
        $this->get(route('venues.show', ['venue' => $space->venue, 'month' => $month]))
            ->assertOk()->assertSee('Availability')->assertSee('Evening free')->assertDontSee('Maintenance');
    }

    public function test_bad_or_past_dates_are_ignored_by_search(): void
    {
        $this->assertArrayNotHasKey('date', VenueSearch::clean(['date' => '2026-02-30']));
        $this->assertArrayNotHasKey('date', VenueSearch::clean(['date' => today()->subDay()->toDateString()]));
        $this->assertSame($this->date, VenueSearch::clean(['date' => $this->date])['date']);
    }
}
