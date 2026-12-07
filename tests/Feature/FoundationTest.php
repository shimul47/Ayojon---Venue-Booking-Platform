<?php

namespace Tests\Feature;

use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\PlatformSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_for_guests(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Find a venue for your event')
            ->assertSee('Log in');
    }

    public function test_home_page_shows_avatar_for_logged_in_user(): void
    {
        $user = User::factory()->create(['name' => 'Rahim']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Rahim')
            ->assertDontSee('Sign up');
    }

    public function test_settings_are_typed_and_refresh_after_change(): void
    {
        $this->seed(PlatformSettingSeeder::class);

        $this->assertSame(5.0, Settings::commissionRate());
        $this->assertSame(7, Settings::commissionDueDays());
        $this->assertSame([5, 6], Settings::weekendDays());

        PlatformSetting::where('key', 'commission_rate')->first()->update(['value' => '12.5']);

        $this->assertSame(12.5, Settings::commissionRate());
    }

    public function test_taka_formats_amounts(): void
    {
        $this->assertSame('৳25,000', taka(25000));
        $this->assertSame('৳12.50', taka(12.5));
        $this->assertSame('−৳2,000', taka(-2000));
    }
}
