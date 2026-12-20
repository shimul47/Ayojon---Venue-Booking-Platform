<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\VenueStatus;
use App\Models\ActivityLog;
use App\Models\Amenity;
use App\Models\Booking;
use App\Models\City;
use App\Models\Page;
use App\Models\Permission;
use App\Models\RefundPolicyRule;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Notifications\BookingUpdate;
use App\Notifications\ModeratorInvite;
use App\Support\Settings;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\RefundPolicySeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Users and moderators, all bookings, platform rules, content, activity log and notifications. */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private User $customer;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class, RefundPolicySeeder::class]);
        $this->admin = User::factory()->superAdmin()->create(['name' => 'Boss']);
        $this->owner = User::factory()->owner()->create(['name' => 'Karim Mia']);
        $this->customer = User::factory()->create(['name' => 'Rahim Uddin', 'email' => 'rahim@e.test']);
        $this->venue = new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $this->venue->owner_id = $this->owner->id;
        $this->venue->status = VenueStatus::Approved;
        $this->venue->save();
        $this->venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 1, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 50000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);
    }

    private function booking(int $days = 10): Booking
    {
        $this->actingAs($this->customer)->post(route('bookings.store', $this->venue), ['space_id' => $this->venue->spaces()->first()->id, 'guest_count' => 200, 'date' => today()->addDays($days)->toDateString()])->assertSessionHasNoErrors();

        return Booking::latest('id')->first();
    }

    private function moderator(string ...$permissions): User
    {
        $moderator = User::factory()->moderator()->create();
        $moderator->permissions()->attach(Permission::whereIn('key', $permissions)->pluck('id'));

        return $moderator;
    }

    /** The whole rules form, with some values changed. */
    private function rules(array $changes = []): array
    {
        return [...[
            'commission_rate' => '5', 'commission_due_days_after_event' => 7, 'owner_response_hours' => 24, 'payment_window_hours' => 12,
            'weekend_days' => [5, 6], 'payout_release_days_after_event' => 1, 'support_email' => 'support@example.com',
        ], ...$changes];
    }

    public function test_each_page_needs_its_permission(): void
    {
        $pages = [
            'users.manage' => [route('admin.users.index'), route('admin.users.show', $this->customer)],
            'bookings.view' => [route('admin.bookings.index'), route('admin.bookings.show', $this->booking())],
            'settings.manage' => [route('admin.settings.edit')],
            'content.manage' => [route('admin.content.pages'), route('admin.content.pages.edit', 'terms'), route('admin.content.index', 'types'), route('admin.content.index', 'cities'), route('admin.content.index', 'amenities')],
        ];
        $nobody = $this->moderator();
        foreach ($pages as $permission => $urls) {
            $allowed = $this->moderator($permission);
            foreach ($urls as $url) {
                $this->actingAs($allowed)->get($url)->assertOk();
                $this->actingAs($nobody)->get($url)->assertForbidden();
                $this->actingAs($this->customer)->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->moderator(...array_keys(Permission::ALL)))->get(route('admin.activity'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.activity'))->assertOk();
    }

    public function test_search_and_suspend_a_user(): void
    {
        $moderator = $this->moderator('users.manage');
        $this->actingAs($moderator)->get(route('admin.users.index', ['q' => 'rahim@']))->assertSee('Rahim Uddin')->assertDontSee('Team (');
        $this->get(route('admin.users.index', ['q' => '%']))->assertDontSee('Rahim Uddin');
        $this->get(route('admin.users.index', ['tab' => 'owners']))->assertSee('Karim Mia')->assertDontSee('Rahim Uddin');

        $this->post(route('admin.users.suspend', $this->customer))->assertSessionHasErrors('reason');
        $this->post(route('admin.users.suspend', $this->customer), ['reason' => 'Fake requests'])->assertSessionHas('status');
        $this->post(route('admin.users.suspend', $this->customer), ['reason' => 'Fake requests'])->assertSessionHas('error');
        $this->get(route('admin.users.index', ['tab' => 'suspended']))->assertSee('Rahim Uddin');
        $this->get(route('admin.users.show', $this->customer))->assertSee('Fake requests')->assertSee('Reactivate');

        $this->actingAs($this->customer->fresh())->get('/')->assertRedirect(route('login'))->assertSessionHas('error', 'Your account is suspended: Fake requests. Contact support if you think this is a mistake.');
        $this->post('/login', ['email' => $this->customer->email, 'password' => 'password']);
        $this->assertGuest();

        $this->actingAs($moderator)->post(route('admin.users.reactivate', $this->customer))->assertSessionHas('status');
        $this->assertSame([UserStatus::Active, null], [$this->customer->fresh()->status, $this->customer->fresh()->suspension_reason]);
        $this->assertSame(['user.reactivated', 'user.suspended'], $this->customer->activityLogs()->pluck('action')->all());
    }

    public function test_suspending_an_owner_hides_the_venues_and_keeps_bookings(): void
    {
        $booking = $this->booking();
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->owner))->assertOk()->assertSee('Grand Hall')->assertSee('1 waiting');
        $this->post(route('admin.users.suspend', $this->owner), ['reason' => 'Fake venue']);
        auth()->logout();
        $this->get(route('home'))->assertDontSee('Grand Hall');
        $this->assertSame(BookingStatus::Pending, $booking->fresh()->status);
    }

    public function test_moderators_cannot_touch_the_team_or_give_themselves_rights(): void
    {
        $moderator = $this->moderator('users.manage');
        $other = $this->moderator();
        $this->actingAs($moderator);
        foreach ([$moderator, $other, $this->admin] as $target) {
            $this->get(route('admin.users.show', $target))->assertForbidden();
            $this->post(route('admin.users.suspend', $target), ['reason' => 'Because I can'])->assertForbidden();
            $this->put(route('admin.users.permissions', $target), ['permissions' => ['settings.manage']])->assertForbidden();
        }
        $this->get(route('admin.users.create'))->assertForbidden();
        $this->post(route('admin.users.store'), ['name' => 'X', 'email' => 'x@e.test'])->assertForbidden();

        // Super admins can't be suspended, not even by themselves.
        $second = User::factory()->superAdmin()->create();
        $this->actingAs($this->admin)->post(route('admin.users.suspend', $this->admin), ['reason' => 'Holiday'])->assertForbidden();
        $this->post(route('admin.users.suspend', $second), ['reason' => 'Holiday'])->assertForbidden();
        $this->post(route('admin.users.suspend', $other), ['reason' => 'Left the team'])->assertSessionHas('status');
        $this->assertSame(UserStatus::Suspended, $other->fresh()->status);
    }

    public function test_a_super_admin_adds_a_moderator_who_chooses_a_password(): void
    {
        Notification::fake();
        $this->actingAs($this->admin)->get(route('admin.users.create'))->assertOk()->assertSee('Process refunds');
        $this->post(route('admin.users.store'), ['name' => 'Mahin', 'email' => 'RAHIM@e.test'])->assertSessionHasErrors('email');
        $this->post(route('admin.users.store'), ['name' => 'Mahin', 'email' => 'Mahin@E.test', 'permissions' => ['everything']])->assertSessionHasErrors('permissions.0');
        $this->post(route('admin.users.store'), ['name' => 'Mahin', 'email' => 'Mahin@E.test', 'permissions' => ['reviews.moderate', 'leads.manage']])->assertSessionHas('status');

        $mahin = User::firstWhere('email', 'mahin@e.test');
        $this->assertSame(UserRole::Moderator, $mahin->role);
        $this->assertTrue($mahin->hasPermission('leads.manage'));
        $this->assertFalse($mahin->hasPermission('refunds.manage'));
        $this->get(route('admin.users.show', $mahin))->assertSee('Send the link again');

        $link = null;
        Notification::assertSentTo($mahin, ModeratorInvite::class, function (ModeratorInvite $invite) use ($mahin, &$link) {
            $link = $invite->toMail($mahin)->actionUrl;

            return true;
        });
        auth()->logout();
        $this->get($link)->assertOk();
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->post(route('password.store'), ['token' => $token, 'email' => 'mahin@e.test', 'password' => 'my-secret-1', 'password_confirmation' => 'my-secret-1'])->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'mahin@e.test', 'password' => 'my-secret-1'])->assertRedirect(route('admin.dashboard'));
        $this->actingAs($this->admin)->post(route('admin.users.invite', $mahin))->assertNotFound(); // has a password now
    }

    public function test_permissions_can_be_changed_and_apply_at_once(): void
    {
        $moderator = $this->moderator('reviews.moderate');
        $this->actingAs($this->admin)->put(route('admin.users.permissions', $moderator), ['permissions' => ['coupons.manage']])->assertSessionHas('status');
        $this->assertSame(['coupons.manage'], $moderator->permissions()->pluck('key')->all());
        $this->assertSame(['from' => ['reviews.moderate'], 'to' => ['coupons.manage']], ActivityLog::latest('id')->first()->properties);
        $this->put(route('admin.users.permissions', $this->customer), ['permissions' => ['coupons.manage']])->assertNotFound();

        // A failed "suspend" on the same page must not show the rights as empty.
        $this->from(route('admin.users.show', $moderator))->followingRedirects()->post(route('admin.users.suspend', $moderator), ['reason' => ''])
            ->assertSeeInOrder(['value="coupons.manage"', 'checked', 'value="payouts.manage"'], false);

        $this->actingAs($moderator->fresh())->get(route('admin.coupons.index'))->assertOk();
        $this->get(route('admin.reviews.index'))->assertForbidden();
    }

    public function test_all_bookings_can_be_searched_and_opened(): void
    {
        $first = $this->booking(10);
        $second = $this->booking(40);
        $this->actingAs($this->moderator('bookings.view'))->get(route('admin.bookings.index'))->assertSee($first->booking_code)->assertSee($second->booking_code);
        $this->get(route('admin.bookings.index', ['q' => $first->booking_code]))->assertSee('Hall A')->assertDontSee($second->booking_code);
        $this->get(route('admin.bookings.index', ['q' => 'rahim@e.test', 'from' => today()->addDays(30)->toDateString()]))->assertSee($second->booking_code)->assertDontSee($first->booking_code);
        $this->get(route('admin.bookings.index', ['q' => 'Grand Hall', 'tab' => 'closed']))->assertSee('No bookings found');
        $this->get(route('admin.bookings.index', ['from' => '2026-99-99', 'to' => ['x'], 'q' => ['y'], 'tab' => 'zzz']))->assertOk();
        $this->get(route('admin.bookings.show', $first))->assertOk()->assertSee('The owner receives')->assertDontSee('You receive')->assertSee('rahim@e.test')->assertSee('Karim Mia')->assertDontSee('Open account');
    }

    public function test_platform_rules_apply_to_new_bookings_only(): void
    {
        $old = $this->booking();
        $this->actingAs($this->moderator('settings.manage'))->put(route('admin.settings.update'), $this->rules(['commission_rate' => '7.5', 'owner_response_hours' => 48, 'weekend_days' => ['4', '5'], 'support_email' => 'help@e.test']))->assertSessionHas('status', 'Platform rules saved.');
        $this->assertSame([7.5, 48, [4, 5], 'help@e.test'], [Settings::commissionRate(), Settings::ownerResponseHours(), Settings::weekendDays(), Settings::supportEmail()]);
        $this->assertEqualsCanonicalizing(['commission_rate', 'owner_response_hours', 'weekend_days', 'support_email'], array_keys(ActivityLog::latest('id')->first()->properties));
        $this->put(route('admin.settings.update'), $this->rules(['commission_rate' => '7.5', 'owner_response_hours' => 48, 'weekend_days' => ['5', '4'], 'support_email' => 'help@e.test']))->assertSessionHas('status', 'Nothing was changed.');
        $this->get(route('pages.show', 'contact'))->assertSee('help@e.test');

        $new = $this->booking(11);
        $this->assertSame(['2500.00', '3750.00'], [$old->fresh()->commission_amount, $new->commission_amount]);

        $this->actingAs($this->admin);
        foreach (['commission_rate' => '101', 'owner_response_hours' => 0, 'weekend_days' => [], 'payout_release_days_after_event' => 0, 'support_email' => 'x'] as $field => $bad) {
            $this->put(route('admin.settings.update'), $this->rules([$field => $bad]))->assertSessionHasErrors($field);
        }
        // Owners are paid only after the event, so a booking cancelled late is never paid out in full.
        $this->put(route('admin.settings.update'), $this->rules(['payout_release_days_after_event' => 3]))->assertSessionHasNoErrors();
        $this->assertSame(today()->addDays(12)->toDateString(), Settings::payoutReleaseDate(today()->addDays(9))->toDateString());
        $this->get(route('admin.settings.edit'))->assertOk()->assertDontSee('payout_release_trigger');
    }

    public function test_a_new_refund_policy_does_not_touch_existing_bookings(): void
    {
        $old = $this->booking(10);
        $save = fn (array $rules) => $this->actingAs($this->admin)->put(route('admin.settings.refund-policy'), ['rules' => $rules]);
        $save([['days' => 10, 'percent' => 20], ['days' => 5, 'percent' => 80]])->assertSessionHasErrors('rules');
        $save([['days' => 10, 'percent' => 50], ['days' => 10, 'percent' => 60]])->assertSessionHasErrors('rules.0.days');
        $save([])->assertSessionHasErrors('rules');
        $this->assertSame(3, RefundPolicyRule::count());
        $save([['days' => 14, 'percent' => 25], ['days' => 30, 'percent' => 90]])->assertSessionHas('status');

        $this->assertSame(['30 or more days before the event: 90% of the down payment back', '14 to 29 days before the event: 25% of the down payment back', 'Less than 14 days before the event: no refund'],
            RefundPolicyRule::active()->get()->map->sentence()->all());
        $this->get(route('pages.show', 'refund-policy'))->assertOk()->assertSee('14 to 29 days');

        $new = $this->booking(11);
        foreach ([$old, $new] as $booking) {
            $booking->approve($this->owner);
            $booking->confirm('paid');
            $booking->payments()->make()->forceFill(['amount' => $booking->amount_paid_online, 'status' => PaymentStatus::Completed, 'invoice_number' => 'T'.$booking->id, 'gateway_trx_id' => 'pi_'.$booking->id, 'paid_at' => now()])->save();
        }
        $this->assertSame([100.0, 1000000], [$old->fresh()->refundOffer()['percent'], $old->fresh()->refundOffer()['paisa']]);
        $this->assertSame(0, $new->fresh()->refundOffer()['paisa']);
        $this->actingAs($this->customer)->get(route('bookings.show', $old))->assertSee('7 or more days before')->assertDontSee('14 to 29');
    }

    public function test_a_venue_can_have_its_own_commission(): void
    {
        $save = fn (?string $rate) => $this->actingAs($this->admin)->put(route('admin.settings.venue-commission'), ['venue_id' => $this->venue->id, 'rate' => $rate]);
        $save('120')->assertSessionHasErrors('rate');
        $save('3')->assertSessionHas('status', 'Grand Hall now pays 3% commission on new bookings.');
        $this->get(route('admin.settings.edit'))->assertSee('3%');
        $this->assertSame('1500.00', $this->booking()->commission_amount);
        $save(null)->assertSessionHas('status', 'Grand Hall now pays 5% commission on new bookings.');
    }

    public function test_content_pages_show_the_original_text_until_it_is_edited(): void
    {
        foreach (Page::TITLES as $slug => $title) {
            $this->get("/$slug")->assertOk()->assertSee($title);
        }
        $this->get('/nothing')->assertNotFound();
        $this->actingAs($this->moderator('content.manage'))->put(route('admin.content.pages.update', 'terms'), ['body' => "## New terms\n\n- **One**\n\n<script>alert(1)</script> [x](javascript:alert(2))"])->assertSessionHas('status');
        $this->get('/terms')->assertSee('<h2>New terms</h2>', false)->assertSee('<strong>One</strong>', false)->assertDontSee('<script>alert', false)->assertDontSee('javascript:', false)->assertDontSee('What Ayojon does');
        $this->put(route('admin.content.pages.update', 'nothing'), ['body' => 'x'])->assertNotFound();
        auth()->logout();
        $this->get(route('register'))->assertOk()->assertSee('href="'.route('pages.show', 'terms').'"', false)->assertDontSee('href="#"', false);
    }

    public function test_lists_can_be_extended_and_switched_off(): void
    {
        $this->actingAs($this->moderator('content.manage'))->post(route('admin.content.store', 'cities'), ['name' => 'Gazipur', 'extra' => 'Dhaka'])->assertSessionHas('status');
        $this->assertSame(['gazipur', 'Dhaka', true], array_values(City::firstWhere('name', 'Gazipur')->only('slug', 'division', 'is_active')));
        $this->post(route('admin.content.store', 'cities'), ['name' => 'Gazipur'])->assertSessionHasErrors('name');
        $this->post(route('admin.content.store', 'types'), ['name' => 'Boat', 'extra' => 'first'])->assertSessionHasErrors('extra');
        $this->post(route('admin.content.store', 'planets'), ['name' => 'Mars'])->assertNotFound();

        $amenity = Amenity::first();
        $this->put(route('admin.content.update', ['amenities', $amenity->id]), ["name_{$amenity->id}" => 'Free parking'])->assertSessionHasNoErrors();
        $this->assertSame(['Free parking', false], [$amenity->fresh()->name, $amenity->fresh()->is_active]);
        $this->get(route('admin.content.pages')); // shows the "saved" message
        $this->get(route('home'))->assertDontSee('Free parking')->assertSee('Gazipur');
        $type = VenueCategory::first();
        $this->put(route('admin.content.update', ['types', $type->id]), ["name_{$type->id}" => $type->name, "extra_{$type->id}" => 3, "active_{$type->id}" => 1])->assertSessionHasNoErrors();
        $this->assertSame([3, true], [(int) $type->fresh()->sort_order, $type->fresh()->is_active]);
    }

    public function test_the_activity_log_shows_who_did_what(): void
    {
        $moderator = $this->moderator('users.manage', 'settings.manage');
        $this->actingAs($moderator)->post(route('admin.users.suspend', $this->customer), ['reason' => 'Fake requests']);
        $this->put(route('admin.settings.update'), $this->rules(['commission_rate' => '6']));
        $this->put(route('admin.settings.venue-commission'), ['venue_id' => $this->venue->id, 'rate' => '4']);
        $this->actingAs($this->admin)->put(route('admin.content.pages.update', 'about'), ['body' => 'Hello']);

        $this->get(route('admin.activity'))->assertOk()->assertSee('User suspended')->assertSee('Rahim Uddin')->assertSee('5 → 6')->assertSee('Venue commission changed')->assertSee('About us');
        $this->get(route('admin.activity', ['person' => $this->admin->id]))->assertSee('Page updated')->assertDontSee('User suspended');
    }

    public function test_notifications_are_listed_and_opened(): void
    {
        $booking = $this->booking();
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertSeeTextInOrder(['Notifications', '1 new']);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Rahim Uddin requested Hall A');
        $id = $this->owner->notifications()->first()->id;
        $this->actingAs($this->customer)->get(route('notifications.open', $id))->assertNotFound(); // somebody else's
        $this->actingAs($this->owner)->get(route('notifications.open', $id))->assertRedirect(route('owner.bookings.show', $booking));
        $this->assertSame(0, $this->owner->unreadNotifications()->count());

        $this->customer->notify(new BookingUpdate($booking, 'rejected'));
        $this->actingAs($this->customer)->get('/')->assertSeeTextInOrder(['Notifications', '1 new']);
        $this->post(route('notifications.read'))->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $this->customer->unreadNotifications()->count());
        $this->actingAs($this->admin)->get(route('notifications.index'))->assertForbidden();
    }
}
