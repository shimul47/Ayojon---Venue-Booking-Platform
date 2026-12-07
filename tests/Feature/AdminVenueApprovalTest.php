<?php

namespace Tests\Feature;

use App\Enums\VenueStatus;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\Permission;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminVenueApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->owner->ownerProfile()->create(['business_name' => 'Nibir Events']);
        $this->admin = User::factory()->superAdmin()->create();
    }

    private function venue(VenueStatus $status = VenueStatus::Pending, string $name = 'Nibir Community Centre'): Venue
    {
        $venue = new Venue([
            'name' => $name, 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id,
            'address' => 'Mirpur 10', 'area' => 'Mirpur 10',
        ]);
        $venue->owner_id = $this->owner->id;
        $venue->status = $status;
        $venue->save();

        return $venue;
    }

    private function moderator(array $permissions): User
    {
        $moderator = User::factory()->moderator()->create();
        $moderator->permissions()->attach(Permission::whereIn('key', $permissions)->pluck('id'));

        return $moderator;
    }

    public function test_queue_lists_pending_venues_with_new_badge(): void
    {
        $this->venue();
        $this->venue(VenueStatus::Approved, 'Already Live Hall');

        $this->actingAs($this->admin)->get(route('admin.venues.index'))
            ->assertOk()
            ->assertSee('Nibir Community Centre')->assertSee('New venue')
            ->assertDontSee('Already Live Hall')
            ->assertSee('Waiting (1)')->assertSee('Approved (1)');
    }

    public function test_approve_makes_the_venue_public_and_logs_it(): void
    {
        $venue = $this->venue();

        $this->actingAs($this->admin)->post(route('admin.venues.approve', $venue))->assertSessionHas('status');

        $venue->refresh();
        $this->assertSame(VenueStatus::Approved, $venue->status);
        $this->assertSame($this->admin->id, $venue->reviewed_by);
        $this->assertNotNull($venue->reviewed_at);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->admin->id, 'action' => 'venue.approved', 'subject_type' => Venue::class, 'subject_id' => $venue->id,
        ]);
    }

    public function test_reject_needs_a_reason_which_the_owner_sees(): void
    {
        $venue = $this->venue();

        $this->actingAs($this->admin)->post(route('admin.venues.reject', $venue), [])
            ->assertSessionHasErrors('reason_'.$venue->id);
        $this->assertSame(VenueStatus::Pending, $venue->fresh()->status);

        $this->post(route('admin.venues.reject', $venue), ['reason_'.$venue->id => 'Please add at least 5 photos and the full address.'])
            ->assertSessionHas('status');

        $venue->refresh();
        $this->assertSame(VenueStatus::Rejected, $venue->status);
        $this->assertSame('rejected', ActivityLog::latest('id')->first()->properties['reason'] ? 'rejected' : null);

        $this->actingAs($this->owner)->get(route('owner.venues.index'))->assertSee('Please add at least 5 photos and the full address.');
    }

    public function test_edited_approved_venue_shows_as_edited_in_the_queue(): void
    {
        $venue = $this->venue();
        $this->actingAs($this->admin)->post(route('admin.venues.approve', $venue));

        // The owner edits the live venue, so it goes back to review.
        $venue->refresh()->markChangedByOwner();
        $this->assertSame(VenueStatus::Pending, $venue->status);

        $this->actingAs($this->admin)->get(route('admin.venues.index'))->assertSee('Edited')->assertDontSee('New venue');
    }

    public function test_suspend_and_reactivate(): void
    {
        $venue = $this->venue(VenueStatus::Approved);

        $this->actingAs($this->admin)->post(route('admin.venues.suspend', $venue), ['reason_'.$venue->id => 'Fake photos reported by customers']);
        $this->assertSame(VenueStatus::Suspended, $venue->fresh()->status);

        $this->post(route('admin.venues.reactivate', $venue));
        $venue->refresh();
        $this->assertSame(VenueStatus::Approved, $venue->status);
        $this->assertNull($venue->rejection_reason);
        $this->assertSame(['venue.reactivated', 'venue.suspended'], $venue->activityLogs()->pluck('action')->all());
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $draft = $this->venue(VenueStatus::Draft);
        $approved = $this->venue(VenueStatus::Approved, 'Live Hall');

        $this->actingAs($this->admin)->post(route('admin.venues.approve', $draft))->assertStatus(422);
        $this->post(route('admin.venues.reactivate', $approved))->assertStatus(422);
        $this->assertSame(VenueStatus::Draft, $draft->fresh()->status);
    }

    public function test_moderator_needs_the_venues_permission(): void
    {
        $venue = $this->venue();

        $without = $this->moderator(['reviews.moderate']);
        $this->actingAs($without)->get(route('admin.venues.index'))->assertForbidden();
        $this->actingAs($without)->post(route('admin.venues.approve', $venue))->assertForbidden();

        $with = $this->moderator(['venues.moderate']);
        $this->actingAs($with)->get(route('admin.venues.index'))->assertOk();
        $this->actingAs($with)->post(route('admin.venues.approve', $venue))->assertSessionHas('status');
    }

    public function test_owner_and_customer_cannot_moderate(): void
    {
        $venue = $this->venue();

        $this->actingAs($this->owner)->post(route('admin.venues.approve', $venue))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.venues.index'))->assertForbidden();
    }

    public function test_preview_page_shows_everything(): void
    {
        $venue = $this->venue();
        $venue->spaces()->create([
            'name' => 'Hall A', 'capacity_min' => 50, 'capacity_max' => 400, 'booking_mode' => 'full_day',
            'base_price' => 30000, 'down_payment_type' => 'percent', 'down_payment_value' => 15,
        ]);

        $this->actingAs($this->admin)->get(route('admin.venues.show', $venue))
            ->assertOk()->assertSee('Nibir Community Centre')->assertSee('Hall A')->assertSee('৳30,000 / day')
            ->assertSee('Nibir Events')->assertSee('Approve');
    }

    public function test_dashboard_shows_pending_count(): void
    {
        $this->venue();
        $this->venue(name: 'Second Hall');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('2 venues');
    }
}
