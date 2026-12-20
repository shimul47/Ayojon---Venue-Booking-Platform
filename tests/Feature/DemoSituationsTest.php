<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\RefundStatus;
use App\Enums\VenueStatus;
use App\Models\Booking;
use App\Models\Commission;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\Refund;
use App\Models\Review;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\CitySeeder;
use Database\Seeders\DemoSituationsSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\VenueLookupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** The ready-made situations for trying the site by hand (DemoSituationsSeeder). */
class DemoSituationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.stripe.secret' => 'sk_test_x']);
        Http::preventStrayRequests();
        Http::fake([
            'api.stripe.com/v1/payment_intents' => fn () => Http::response(['id' => 'pi_'.Str::random(10)]),
            'api.stripe.com/v1/refunds' => fn ($request) => str_starts_with($request['payment_intent'], 'pi_demo_unknown')
                ? Http::response(['error' => ['message' => 'No such payment_intent']], 404)
                : Http::response(['id' => 're_'.Str::random(10), 'status' => 'succeeded']),
        ]);
    }

    public function test_every_situation_is_there_and_it_can_run_twice(): void
    {
        $this->seed(DemoSituationsSeeder::class);
        $first = Booking::count();

        foreach (BookingStatus::cases() as $status) {
            $this->assertTrue(Booking::where('status', $status)->exists(), $status->value);
        }
        $rahim = User::firstWhere('email', 'rahim@ayojon.test');
        $offers = $rahim->bookings()->where('status', 'confirmed')->get()->map(fn (Booking $b) => (int) $b->refundOffer()['percent'])->sort()->values();
        $this->assertSame([0, 50, 100], $offers->all());
        $this->assertTrue(Refund::where('status', RefundStatus::Succeeded)->exists());
        $this->assertSame(3, Payment::where('needs_attention', true)->count()); // failed refund, paid too late, to accept
        $this->assertSame(1, Review::reported()->count());
        $this->assertSame(2, $rahim->bookings()->where('status', 'completed')->doesntHave('review')->count());
        $this->assertSame(1, Commission::overdue()->count());
        $this->assertTrue(Venue::firstWhere('slug', 'grand-celebration-hall')->isPubliclyVisible());
        $this->assertFalse(Venue::firstWhere('slug', 'tea-valley-resort')->isPubliclyVisible());
        $this->assertTrue(Venue::where('status', VenueStatus::Pending)->exists());

        $this->seed(DemoSituationsSeeder::class);
        $this->assertSame(2 * $first, Booking::count());
    }

    public function test_it_leaves_existing_data_alone(): void
    {
        $this->seed(PlatformSettingSeeder::class);
        PlatformSetting::where('key', 'commission_rate')->update(['value' => '8.00']);
        $karim = User::factory()->owner()->create(['email' => 'karim@ayojon.test', 'password' => 'my-own-password']);
        $this->seed([CitySeeder::class, VenueLookupSeeder::class]);
        $mine = new Venue(['name' => 'My own hall', 'category_id' => 1, 'city_id' => 1, 'address' => 'Road 1']);
        $mine->forceFill(['owner_id' => $karim->id, 'status' => VenueStatus::Approved])->save();
        $mine->spaces()->create(['name' => 'Hall', 'capacity_min' => 1, 'capacity_max' => 500, 'booking_mode' => 'full_day', 'base_price' => 1000, 'down_payment_type' => 'percent', 'down_payment_value' => 20]);

        $this->seed(DemoSituationsSeeder::class);

        $this->assertSame('8.00', PlatformSetting::firstWhere('key', 'commission_rate')->value);
        $this->assertTrue(Hash::check('my-own-password', $karim->fresh()->password));
        $this->assertSame(0, $mine->bookings()->count());
    }

    public function test_it_refuses_a_live_stripe_key(): void
    {
        config(['services.stripe.secret' => 'sk_live_x']);
        $this->expectException(RuntimeException::class);
        $this->seed(DemoSituationsSeeder::class);
    }
}
