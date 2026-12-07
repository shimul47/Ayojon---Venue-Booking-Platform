<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return [
            '_form' => 'register',
            'role' => 'customer',
            'name' => 'Rahim Uddin',
            'phone' => '01712-345678',
            'email' => 'Rahim@Example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
            'terms' => '1',
            ...$overrides,
        ];
    }

    public function test_login_and_signup_are_separate_pages_that_link_to_each_other(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Log in')->assertDontSee('Create an account')
            ->assertSee(route('register'));

        $this->get('/register')->assertOk()
            ->assertSee('Create an account')->assertDontSee('Keep me logged in')
            ->assertSee(route('login'));
    }

    public function test_list_your_venue_preselects_the_owner_role(): void
    {
        $html = $this->get('/register?role=owner')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="owner"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="customer"\s+checked/', $html);
    }

    public function test_logged_in_pages_are_not_cached_by_the_browser(): void
    {
        $owner = User::factory()->owner()->create();

        $response = $this->actingAs($owner)->get('/owner');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertSee('data-auth', false);

        // After logout the same URL sends the visitor to the login page.
        $this->post('/logout');
        $this->get('/owner')->assertRedirect(route('login'));
    }

    public function test_guest_pages_can_still_be_cached(): void
    {
        $response = $this->get('/');
        $this->assertStringNotContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_customer_can_register_without_verification_email_by_default(): void
    {
        Notification::fake();

        $this->post('/register', $this->registration())->assertRedirect(route('home'));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertSame('01712345678', $user->phone);
        $this->assertNull($user->ownerProfile);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);
        Notification::assertNothingSent();
    }

    public function test_verification_email_is_sent_when_switched_on(): void
    {
        config(['auth.verify_email' => true]);
        Notification::fake();

        $this->post('/register', $this->registration(['role' => 'owner', 'business_name' => 'Karim Halls Ltd.']));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get('/owner')->assertRedirect(route('verification.notice'));
    }

    public function test_owner_registration_creates_owner_profile(): void
    {
        $this->post('/register', $this->registration(['role' => 'owner', 'business_name' => 'Karim Halls Ltd.']))
            ->assertRedirect(route('owner.dashboard'));

        $user = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertSame(UserRole::Owner, $user->role);
        $this->assertSame('Karim Halls Ltd.', $user->ownerProfile->business_name);
    }

    public function test_owner_needs_a_business_name_and_valid_phone(): void
    {
        $this->post('/register', $this->registration(['role' => 'owner', 'phone' => '12345']))
            ->assertSessionHasErrors(['business_name', 'phone']);

        $this->assertGuest();
    }

    public function test_cannot_register_as_admin(): void
    {
        $this->post('/register', $this->registration(['role' => 'super_admin']))->assertSessionHasErrors('role');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_redirects_each_role_to_its_home(): void
    {
        $cases = [
            [User::factory()->create(), route('home')],
            [User::factory()->owner()->create(), route('owner.dashboard')],
            [User::factory()->moderator()->create(), route('admin.dashboard')],
            [User::factory()->superAdmin()->create(), route('admin.dashboard')],
        ];

        foreach ($cases as [$user, $expected]) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($expected);
            $this->assertNotNull($user->fresh()->last_login_at);
            $this->post('/logout');
        }
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        $user = User::factory()->suspended()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_user_suspended_while_logged_in_is_logged_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->update(['status' => 'suspended']);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_portals_are_protected_by_role(): void
    {
        $customer = User::factory()->create();
        $owner = User::factory()->owner()->create();

        $this->get('/owner')->assertRedirect(route('login'));
        $this->actingAs($customer)->get('/owner')->assertForbidden();
        $this->actingAs($customer)->get('/admin')->assertForbidden();
        $this->actingAs($owner)->get('/admin')->assertForbidden();
        $this->actingAs($owner)->get('/owner')->assertOk();
    }

    public function test_unverified_owner_must_verify_email_first(): void
    {
        $owner = User::factory()->owner()->unverified()->create();

        $this->actingAs($owner)->get('/owner')->assertRedirect(route('verification.notice'));
    }

    public function test_moderator_only_has_granted_permissions(): void
    {
        $this->seed(PermissionSeeder::class);
        $moderator = User::factory()->moderator()->create();
        $moderator->permissions()->attach(Permission::where('key', 'venues.moderate')->value('id'));
        $superAdmin = User::factory()->superAdmin()->create();
        $owner = User::factory()->owner()->create();

        $this->assertTrue(Gate::forUser($moderator)->allows('venues.moderate'));
        $this->assertFalse(Gate::forUser($moderator)->allows('settings.manage'));
        $this->assertTrue(Gate::forUser($superAdmin)->allows('settings.manage'));
        $this->assertFalse(Gate::forUser($owner)->allows('venues.moderate'));

        $this->actingAs($moderator)->get('/admin')->assertOk()
            ->assertSee('Venue approvals')->assertDontSee('Platform rules');
    }

    public function test_password_reset_link_and_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])->assertRedirect(route('login'));

            return true;
        });

        $this->post('/login', ['email' => $user->email, 'password' => 'new-password'])->assertRedirect(route('home'));
    }

    public function test_google_login_creates_verified_customer(): void
    {
        $googleUser = (new GoogleUser)->map([
            'id' => 'google-123', 'name' => 'Nadia R.', 'email' => 'nadia@gmail.com', 'avatar' => 'https://example.com/a.png',
        ]);
        Socialite::shouldReceive('driver->user')->andReturn($googleUser);

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $user = User::where('email', 'nadia@gmail.com')->firstOrFail();
        $this->assertSame('google-123', $user->google_id);
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->password);
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_signup_as_owner_keeps_role_and_business_name(): void
    {
        config(['services.google.client_id' => 'test-id']);
        Socialite::shouldReceive('driver->redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        $this->post('/auth/google/redirect', ['_form' => 'register', 'role' => 'owner', 'business_name' => 'Shapla Banquet', 'terms' => '1'])
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');

        Socialite::shouldReceive('driver->user')->andReturn((new GoogleUser)->map([
            'id' => 'google-456', 'name' => 'Shapla Owner', 'email' => 'shapla@gmail.com', 'avatar' => null,
        ]));

        $this->get('/auth/google/callback')->assertRedirect(route('owner.dashboard'));
        $this->assertSame('Shapla Banquet', User::where('email', 'shapla@gmail.com')->first()->ownerProfile->business_name);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
