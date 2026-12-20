<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ReportStatus;
use App\Enums\ReviewStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Permission;
use App\Models\Review;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use App\Notifications\ReviewUpdate;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Venue $venue;

    private Booking $booking;

    private int $day = 10;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->customer = User::factory()->create(['name' => 'Rahim Uddin']);
        $this->venue = new Venue(['name' => 'Grand Hall', 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $this->venue->owner_id = $this->owner->id;
        $this->venue->status = VenueStatus::Approved;
        $this->venue->save();
        $this->venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 1, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 45000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);
        $this->booking = $this->completed($this->customer);
    }

    private function completed(User $customer): Booking
    {
        $this->actingAs($customer)->post(route('bookings.store', $this->venue), ['space_id' => $this->venue->spaces()->first()->id, 'guest_count' => 200, 'date' => today()->addDays($this->day++)->toDateString()])->assertSessionHasNoErrors();
        $booking = Booking::latest('id')->first();
        $booking->forceFill(['status' => BookingStatus::Completed])->save();

        return $booking;
    }

    private function review(int $rating = 4, ?Booking $booking = null, string $comment = 'Lovely hall and friendly staff.')
    {
        $booking ??= $this->booking;

        return $this->actingAs($booking->customer)->post(route('bookings.review', $booking), ['rating' => $rating, 'comment' => $comment]);
    }

    private function asAdmin(): static
    {
        $moderator = User::factory()->moderator()->create();
        $moderator->permissions()->attach(Permission::where('key', 'reviews.moderate')->value('id'));

        return $this->actingAs($moderator);
    }

    private function rating(): array
    {
        $venue = $this->venue->fresh();

        return [$venue->avg_rating, $venue->review_count];
    }

    public function test_a_customer_reviews_a_completed_booking_once(): void
    {
        $this->actingAs($this->customer)->get(route('bookings.index', ['tab' => 'past']))->assertSee('Leave a review');
        $this->get(route('bookings.show', $this->booking))->assertOk()->assertSee('How was it?')->assertSee('Rahim U.');
        $this->review()->assertSessionHas('status');
        $this->review(1)->assertSessionHas('error');

        $this->assertSame([1, ['4.00', 1]], [Review::count(), $this->rating()]);
        Notification::assertSentToTimes($this->owner, ReviewUpdate::class, 1);
        $this->get(route('bookings.show', $this->booking))->assertSee('Your review')->assertDontSee('How was it?');
        $this->get(route('bookings.index', ['tab' => 'past']))->assertDontSee('Leave a review');

        auth()->logout();
        $this->get(route('venues.show', $this->venue))->assertOk()->assertSee('Lovely hall')->assertSee('Rahim U.')->assertDontSee('Rahim Uddin')->assertSee('★ 4.0');
    }

    public function test_public_names(): void
    {
        foreach (['Rahim Uddin' => 'Rahim U.', 'Md. Rahim Uddin' => 'Rahim U.', 'Md Karim' => 'Karim', 'Nusrat' => 'Nusrat', 'করিম উদ্দিন' => 'করিম উ.'] as $name => $public) {
            $this->assertSame($public, Review::publicName(new User(['name' => $name])));
        }
    }

    public function test_input_is_checked_and_shown_safely(): void
    {
        foreach ([0, 6, 'x', '4.5', null] as $rating) {
            $this->actingAs($this->customer)->post(route('bookings.review', $this->booking), ['rating' => $rating, 'comment' => 'Lovely hall and staff'])->assertSessionHasErrors('rating');
        }
        $this->review(4, null, 'short')->assertSessionHasErrors('comment');
        $this->assertSame(0, Review::count());
        $this->review(4, null, '<script>alert(1)</script> hello');
        $this->get(route('venues.show', $this->venue))->assertDontSee('<script>alert(1)</script>', false)->assertSee('<script>alert(1)</script> hello');
    }

    public function test_only_own_and_completed_bookings(): void
    {
        $this->actingAs(User::factory()->create())->post(route('bookings.review', $this->booking), ['rating' => 5, 'comment' => 'Never been there'])->assertForbidden();
        foreach ([BookingStatus::Pending, BookingStatus::Cancelled] as $status) {
            $this->booking->forceFill(['status' => $status])->save();
            $this->review()->assertSessionHas('error');
            $this->get(route('bookings.show', $this->booking))->assertOk()->assertDontSee('How was it?');
        }
        $this->assertSame(0, Review::count());
    }

    public function test_the_average_counts_only_visible_reviews_and_search_uses_it(): void
    {
        $updated = $this->venue->fresh()->updated_at;
        $this->travel(1)->hours();
        $this->review(5);
        $this->review(5, $this->completed(User::factory()->create()));
        $this->review(1, $bad = $this->completed(User::factory()->create()), 'Terrible, terrible place.');
        $this->assertSame(['3.67', 3], $this->rating());
        $this->assertEquals($updated, $this->venue->fresh()->updated_at);
        $this->get('/?filtered=1&rating=4')->assertDontSee('Grand Hall');

        $review = $bad->review()->first();
        $this->asAdmin()->post(route('admin.reviews.remove', $review), ['reason_'.$review->id => 'Insulting'])->assertSessionHas('status');
        $this->assertSame(['5.00', 2], $this->rating());
        $this->get('/?filtered=1&rating=4')->assertSee('Grand Hall');
        $this->get(route('venues.show', $this->venue))->assertDontSee('Terrible');

        $this->actingAs($bad->customer)->get(route('bookings.show', $bad))->assertSee('An admin removed this review')->assertSee('Insulting');
        $this->review(5, $bad)->assertSessionHas('error'); // no second try
        Notification::assertSentTo($bad->customer, ReviewUpdate::class, fn ($n) => $n->event === 'removed');

        $this->asAdmin()->get(route('admin.reviews.index', ['tab' => 'removed']))->assertOk()->assertSee('Terrible');
        $this->post(route('admin.reviews.restore', $review))->assertSessionHas('status');
        $this->assertSame(['3.67', 3], $this->rating());
    }

    public function test_the_owner_replies_once(): void
    {
        $this->review();
        $review = Review::sole();
        $reply = fn (string $text) => $this->actingAs($this->owner)->post(route('owner.reviews.reply', $review), ['reply_'.$review->id => $text]);
        $this->actingAs($this->owner)->get(route('owner.reviews.index', ['tab' => 'unanswered']))->assertOk()->assertSee('Lovely hall')->assertSee('Post reply');
        $reply('')->assertSessionHasErrors('reply_'.$review->id);
        $reply('Thank you, come again!')->assertSessionHas('status');
        $reply('Second reply')->assertSessionHas('error');
        $this->assertSame('Thank you, come again!', $review->fresh()->owner_reply);
        Notification::assertSentTo($this->customer, ReviewUpdate::class, fn ($n) => $n->event === 'replied');
        $this->get(route('owner.reviews.index', ['tab' => 'unanswered']))->assertDontSee('Lovely hall');
        $this->get(route('venues.show', $this->venue))->assertSee('come again!');
    }

    public function test_a_report_is_kept_or_accepted(): void
    {
        $this->review();
        $review = Review::sole();
        $report = fn (Review $r) => $this->actingAs($this->owner)->post(route('owner.reviews.report', $r), ['report_'.$r->id => 'This guest was never here']);
        $report($review)->assertSessionHas('status');
        $report($review)->assertSessionHas('error');
        $this->get(route('venues.show', $this->venue))->assertSee('Lovely hall'); // stays public until an admin decides

        $this->asAdmin()->get(route('admin.dashboard'))->assertSee('1 review');
        $this->get(route('admin.reviews.index'))->assertOk()->assertSee('never here')->assertSee('Keep the review');
        $this->post(route('admin.reviews.keep', $review))->assertSessionHas('status');
        $this->post(route('admin.reviews.keep', $review))->assertSessionHas('error');
        $this->assertSame([ReportStatus::Kept, ReviewStatus::Visible], [$review->fresh()->report_status, $review->fresh()->status]);
        $report($review)->assertSessionHas('error'); // can't report it again
        Notification::assertSentTo($this->owner, ReviewUpdate::class, fn ($n) => $n->event === 'kept');

        $this->review(1, $booking = $this->completed(User::factory()->create()));
        $other = $booking->review()->first();
        $report($other);
        $this->asAdmin()->post(route('admin.reviews.remove', $other), ['reason_'.$other->id => ''])->assertSessionHasErrors('reason_'.$other->id);
        $this->post(route('admin.reviews.remove', $other), ['reason_'.$other->id => 'Insulting'])->assertSessionHas('status');
        $this->assertSame(ReportStatus::Removed, $other->fresh()->report_status);
        Notification::assertSentTo($this->owner, ReviewUpdate::class, fn ($n) => $n->event === 'report_accepted');
        $this->assertDatabaseHas('activity_logs', ['action' => 'review.removed']);
        $this->actingAs($this->owner)->get(route('owner.reviews.index'))->assertOk()->assertSee('an admin kept it');
    }

    public function test_every_message_can_be_written(): void
    {
        $this->review();
        $review = Review::sole();
        $review->forceFill(['owner_reply' => 'Thanks', 'removal_reason' => 'Insulting'])->save();
        foreach (['posted', 'replied', 'removed', 'kept', 'report_accepted'] as $event) {
            $notification = new ReviewUpdate($review, $event);
            $this->assertNotEmpty((string) $notification->toMail($this->owner)->render());
            $this->assertNotEmpty($notification->toArray($this->owner)['message']);
        }
    }

    public function test_who_gets_in(): void
    {
        $this->review();
        $review = Review::sole();
        $this->actingAs(User::factory()->owner()->create())->post(route('owner.reviews.reply', $review), ['reply_'.$review->id => 'Not my venue'])->assertForbidden();
        $this->post(route('owner.reviews.report', $review), ['report_'.$review->id => 'Not my venue at all'])->assertForbidden();
        $this->get(route('owner.reviews.index'))->assertOk()->assertDontSee('Lovely hall');
        foreach ([$this->customer, $this->owner, User::factory()->moderator()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.reviews.index'))->assertForbidden();
            $this->post(route('admin.reviews.remove', $review), ['reason_'.$review->id => 'Because'])->assertForbidden();
        }
    }

    public function test_the_venue_page_shows_reviews_in_pages(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->review(4, $this->completed(User::factory()->create()), "Review number $i of the hall");
        }
        $this->get(route('venues.show', $this->venue))->assertSee('Review number 6')->assertDontSee('Review number 1 ');
        $this->get(route('venues.show', $this->venue).'?reviews=2')->assertSee('Review number 1 ')->assertDontSee('Review number 6');
    }
}
