<?php

namespace Tests\Feature;

use App\Actions\Auth\RegisterUser;
use App\Enums\BookingStatus;
use App\Enums\LeadStatus;
use App\Enums\UserRole;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\City;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Permission;
use App\Models\Prospect;
use App\Models\User;
use App\Models\Venue;
use App\Models\VenueCategory;
use Database\Seeders\CitySeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Messages between customers and owners, and both kinds of leads. */
class MessageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([PlatformSettingSeeder::class, PermissionSeeder::class, CitySeeder::class, VenueLookupSeeder::class]);
        $this->owner = User::factory()->owner()->create();
        $this->customer = User::factory()->create(['name' => 'Rahim Uddin']);
        $this->venue = $this->venue($this->owner, 'Grand Hall', VenueStatus::Approved);
    }

    private function venue(User $owner, string $name, VenueStatus $status): Venue
    {
        $venue = new Venue(['name' => $name, 'category_id' => VenueCategory::first()->id, 'city_id' => City::first()->id, 'address' => 'Road 1']);
        $venue->owner_id = $owner->id;
        $venue->status = $status;
        $venue->save();
        $venue->spaces()->create(['name' => 'Hall A', 'capacity_min' => 1, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 45000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);

        return $venue;
    }

    private function booking(): Booking
    {
        $this->actingAs($this->customer)->post(route('bookings.store', $this->venue), ['space_id' => $this->venue->spaces()->first()->id, 'guest_count' => 200, 'date' => today()->addDays(10 + Booking::count())->toDateString()])->assertSessionHasNoErrors();

        return Booking::latest('id')->first();
    }

    private function ask(string $body = 'Is there parking?', array $data = [])
    {
        return $this->actingAs($this->customer)->post(route('messages.start', $this->venue), ['body' => $body, ...$data]);
    }

    private function answer(string $body = 'Yes, for 80 cars.')
    {
        return $this->actingAs($this->owner)->post(route('messages.reply', Conversation::sole()), ['body' => $body]);
    }

    private function moderator(): User
    {
        $moderator = User::factory()->moderator()->create();
        $moderator->permissions()->attach(Permission::where('key', 'leads.manage')->value('id'));

        return $moderator;
    }

    public function test_one_conversation_per_customer_and_venue_with_unread_counts_and_no_emails(): void
    {
        $this->actingAs($this->customer)->get(route('venues.show', $this->venue))->assertSee('Message the owner');
        $this->get(route('messages.start', $this->venue))->assertOk()->assertSee('Your message');
        $this->assertSame(0, Conversation::count()); // looking creates nothing

        $this->ask()->assertRedirect(route('messages.show', Conversation::sole()));
        $this->ask('And a generator?');
        $this->assertSame([1, 2], [Conversation::count(), Message::count()]);
        $this->get(route('messages.start', $this->venue))->assertRedirect(route('messages.show', Conversation::sole()));

        $this->assertSame([2, 0], [Conversation::unreadFor($this->owner), Conversation::unreadFor($this->customer)]);
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertSeeTextInOrder(['Messages', '2 new']);
        $this->get(route('messages.index'))->assertOk()->assertSee('Rahim Uddin')->assertSeeText('2 new');
        $this->get(route('messages.show', Conversation::sole()))->assertOk()->assertSee('Is there parking?');
        $this->assertSame(0, Conversation::unreadFor($this->owner));

        $this->answer()->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [Conversation::unreadFor($this->owner), Conversation::unreadFor($this->customer)]);
        $this->actingAs($this->customer)->get(route('home'))->assertSeeTextInOrder(['Messages', '1 new']);
        Notification::assertNothingSent();
    }

    public function test_an_open_chat_gets_only_new_messages(): void
    {
        $this->ask();
        $this->answer('First answer');
        $seen = Message::latest('id')->value('id');
        $this->answer('Second <b>answer</b>');
        $url = route('messages.show', Conversation::sole());

        $new = $this->actingAs($this->customer)->getJson("$url?after=$seen")->assertOk()->json();
        $this->assertStringContainsString('Second &lt;b&gt;answer', $new['html']);
        $this->assertStringNotContainsString('First answer', $new['html']);
        $this->assertSame(0, Conversation::unreadFor($this->customer));
        $this->assertNull($this->getJson("$url?after={$new['last']}")->json('last'));
    }

    public function test_long_conversations_show_older_messages_on_request(): void
    {
        $this->ask('The very first one');
        for ($i = 0; $i < 50; $i++) {
            Conversation::sole()->messages()->create(['from_customer' => true, 'body' => "Message $i"]);
        }
        $url = route('messages.show', Conversation::sole());
        $this->get($url)->assertSee('Older messages')->assertSee('Message 49')->assertDontSee('The very first one');
        $this->get($url.'?before='.Message::skip(1)->first()->id)->assertSee('The very first one')->assertDontSee('Message 49');
    }

    public function test_strangers_and_hidden_venues(): void
    {
        $this->ask();
        $conversation = Conversation::sole();
        foreach ([User::factory()->create(), User::factory()->owner()->create()] as $stranger) {
            $this->actingAs($stranger)->get(route('messages.show', $conversation))->assertForbidden();
            $this->getJson(route('messages.show', $conversation).'?after=0')->assertForbidden();
            $this->post(route('messages.reply', $conversation), ['body' => 'Hi'])->assertForbidden();
            $this->get(route('messages.index'))->assertOk()->assertDontSee('parking');
        }
        $this->actingAs(User::factory()->superAdmin()->create())->get(route('messages.show', $conversation))->assertForbidden();

        $this->venue->forceFill(['status' => VenueStatus::Suspended])->save();
        $this->actingAs(User::factory()->create())->get(route('messages.start', $this->venue))->assertNotFound();
        $this->ask('Still here?')->assertRedirect(); // an existing conversation goes on
        auth()->logout();
        $this->get(route('messages.index'))->assertRedirect(route('login'));
    }

    public function test_a_message_can_be_about_an_own_booking_at_this_venue(): void
    {
        $booking = $this->booking();
        $this->get(route('bookings.show', $booking))->assertSee('Message the owner');
        $this->ask('About the stage', ['booking_id' => $booking->id])->assertSessionHasNoErrors();
        $this->get(route('messages.show', Conversation::sole()))->assertSee('About '.$booking->booking_code);

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('messages.start', $this->venue), ['body' => 'Hi', 'booking_id' => $booking->id])->assertSessionHasErrors('booking_id');
        $this->ask('')->assertSessionHasErrors('body');
        $this->ask(str_repeat('a', 2001))->assertSessionHasErrors('body');
    }

    public function test_the_owner_can_write_first_to_a_customer_with_a_booking(): void
    {
        $booking = $this->booking();
        $this->actingAs($this->owner)->get(route('owner.bookings.show', $booking))->assertSee('Message the customer');
        $this->get(route('owner.bookings.message', $booking))->assertOk()->assertSee('Rahim Uddin');
        $this->post(route('owner.bookings.message', $booking), ['body' => 'When do you arrive?', 'booking_id' => $booking->id])->assertRedirect(route('messages.show', Conversation::sole()));
        $this->assertSame([1, 0], [Conversation::unreadFor($this->customer), Lead::count()]);
        $this->get(route('owner.bookings.message', $booking))->assertRedirect();
        $this->actingAs(User::factory()->owner()->create())->get(route('owner.bookings.message', $booking))->assertForbidden();
    }

    public function test_a_question_becomes_a_lead_that_follows_the_customer(): void
    {
        $this->ask();
        $lead = Lead::sole();
        $this->assertSame(LeadStatus::New, $lead->status);
        $this->actingAs($this->owner)->get(route('owner.dashboard'))->assertSee('1 new lead');
        $this->get(route('owner.leads.index'))->assertOk()->assertSee('Rahim Uddin');
        $this->answer();
        $this->assertSame(LeadStatus::Contacted, $lead->fresh()->status);

        $save = fn (array $data) => $this->actingAs($this->owner)->put(route('owner.leads.update', $lead), $data);
        $save(['status' => 'lost'])->assertSessionHasErrors('lost_reason');
        $save(['status' => 'nonsense'])->assertSessionHasErrors('status');
        $save(['status' => 'lost', 'lost_reason' => 'Too expensive'])->assertSessionHasNoErrors();
        $this->get(route('owner.leads.show', $lead))->assertOk()->assertSee('Too expensive');
        $this->ask('Maybe for 100 guests?'); // interested again
        $this->assertSame([LeadStatus::New, null], [$lead->fresh()->status, $lead->fresh()->lost_reason]);

        $save(['status' => 'negotiating', 'follow_up_on' => today()->toDateString()]);
        $this->get(route('owner.leads.index', ['tab' => 'due']))->assertSee('Rahim Uddin');
        $this->post(route('owner.leads.note', $lead), ['note' => 'Wants a discount'])->assertSessionHas('status');

        $booking = $this->booking();
        $booking->approve($this->owner);
        $this->assertSame(LeadStatus::Negotiating, $lead->fresh()->status);
        $booking->confirm('paid');
        $this->assertSame(LeadStatus::Converted, $lead->fresh()->status);
        $this->actingAs($this->customer)->get(route('messages.show', Conversation::sole()))->assertDontSee('discount')->assertDontSee('Open lead');
    }

    public function test_customers_with_a_booking_are_no_leads_but_closed_requests_do_not_count(): void
    {
        $booking = $this->booking();
        $this->ask();
        $this->assertSame(0, Lead::count());
        $booking->forceFill(['status' => BookingStatus::Expired])->save();
        $this->ask('Can I still get that date?');
        $this->assertSame(1, Lead::count());
    }

    public function test_leads_are_private_to_the_owner(): void
    {
        $this->ask();
        $this->actingAs(User::factory()->owner()->create())->get(route('owner.leads.show', Lead::sole()))->assertForbidden();
        $this->put(route('owner.leads.update', Lead::sole()), ['status' => 'contacted'])->assertForbidden();
        $this->post(route('owner.leads.note', Lead::sole()), ['note' => 'Hi'])->assertForbidden();
        $this->get(route('owner.leads.index'))->assertDontSee('Rahim');
        $this->actingAs($this->customer)->get(route('owner.leads.index'))->assertForbidden();
    }

    public function test_a_new_owner_is_our_lead_until_a_venue_is_published(): void
    {
        $newOwner = app(RegisterUser::class)->handle(UserRole::Owner, ['name' => 'Karim Mia', 'email' => 'k@e.test', 'password' => 'password', 'phone' => '01712345678'], 'Karim Events');
        app(RegisterUser::class)->handle(UserRole::Customer, ['name' => 'C', 'email' => 'c@e.test', 'password' => 'password']);
        $prospect = Prospect::sole();

        $moderator = $this->moderator();
        $this->actingAs($moderator)->get(route('admin.dashboard'))->assertSee('1 new lead');
        $this->get(route('admin.leads.index'))->assertOk()->assertSee('Karim Events')->assertSee('01712345678');
        $this->get(route('admin.leads.show', $prospect))->assertOk()->assertSee('No venue added yet');
        $this->put(route('admin.leads.update', $prospect), ['status' => 'contacted', 'assigned_to' => $this->customer->id])->assertSessionHasErrors('assigned_to');
        $this->put(route('admin.leads.update', $prospect), ['status' => 'contacted', 'assigned_to' => $moderator->id, 'follow_up_on' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('admin.leads.note', $prospect), ['note' => 'Will send photos'])->assertSessionHas('status');
        $this->get(route('admin.leads.index', ['tab' => 'mine']))->assertSee('Karim Events');
        $this->get(route('admin.leads.show', $prospect))->assertSee('Will send photos');

        $this->venue($newOwner, 'Karim Hall', VenueStatus::Pending)->approve(User::factory()->superAdmin()->create());
        $this->assertSame(LeadStatus::Converted, $prospect->fresh()->status);
    }

    public function test_admins_add_businesses_and_see_the_owners_leads_without_the_chat(): void
    {
        $this->ask('Secret question');
        Lead::sole()->notes()->create(['user_id' => $this->owner->id, 'body' => 'Call on Sunday']);
        $this->actingAs($moderator = $this->moderator())->get(route('admin.leads.create'))->assertOk();
        $this->post(route('admin.leads.store'), ['business_name' => 'Lake View'])->assertSessionHasErrors('phone');
        $this->post(route('admin.leads.store'), ['business_name' => 'Lake View', 'phone' => '029876543'])->assertRedirect(route('admin.leads.show', Prospect::sole()));
        $this->assertSame($moderator->id, Prospect::sole()->assigned_to);
        $this->get(route('admin.leads.show', Prospect::sole()))->assertOk()->assertSee('Lake View');
        $this->get(route('admin.leads.owners'))->assertOk()->assertSee('Rahim Uddin')->assertSee('Call on Sunday')->assertDontSee('Secret question');
        $this->get(route('admin.leads.owners', ['status' => 'lost']))->assertOk()->assertDontSee('Rahim Uddin');

        $this->actingAs(User::factory()->moderator()->create())->get(route('admin.leads.index'))->assertForbidden();
        $this->get(route('admin.leads.owners'))->assertForbidden();
    }

    public function test_the_chat_sends_without_reloading_and_marks_new_messages(): void
    {
        $this->ask('First question');
        $conversation = Conversation::sole();
        $url = route('messages.reply', $conversation);

        $this->actingAs($this->owner)->get(route('messages.index'))->assertSee('border-l-blue-600', false);
        $this->get(route('messages.show', $conversation))->assertSee('New messages')->assertSee('Press Enter to send');
        $this->get(route('messages.show', $conversation))->assertDontSee('New messages'); // seen now

        $this->postJson($url, ['body' => 'Yes, it is free'])->assertCreated()->assertJson(['sent' => true]);
        $this->postJson($url, ['body' => ' '])->assertUnprocessable()->assertJsonPath('message', 'Write a message.');
        $this->assertSame(2, Message::count());
    }

    public function test_too_many_messages_are_slowed_down(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->ask("Message $i")->assertRedirect();
        }
        $this->ask('One too many')->assertTooManyRequests();
    }
}
