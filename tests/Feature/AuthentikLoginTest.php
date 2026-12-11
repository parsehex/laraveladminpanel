<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuthentikLogin;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as OAuthUser;
use Mockery;
use SocialiteProviders\Authentik\Provider;
use Tests\TestCase;

class AuthentikLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        config([
            'services.authentik.base_url' => 'https://auth.example.test',
            'services.authentik.client_id' => 'inventory-client',
            'services.authentik.client_secret' => 'inventory-secret',
            'services.authentik.redirect' => null,
            'services.authentik.logout_url' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function authentikReturns(array $claims): void
    {
        $authentikUser = $this->authentikUser($claims);

        $this->fakeAuthentikDriver(fn ($driver) => $driver->shouldReceive('user')->andReturn($authentikUser));
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function authentikUser(array $claims): OAuthUser
    {
        $claims = [
            'sub' => 'authentik-sub-1',
            'email' => 'jamie@example.com',
            'email_verified' => false,
            'name' => 'Jamie Tech',
            'preferred_username' => 'jamie',
            ...$claims,
        ];

        return (new OAuthUser)->setRaw($claims)->map([
            'id' => $claims['sub'],
            'email' => $claims['email'],
            'name' => $claims['name'],
            'nickname' => $claims['preferred_username'],
        ]);
    }

    private function fakeAuthentikDriver(callable $configure): void
    {
        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('setScopes', 'enablePKCE', 'redirectUrl')->andReturnSelf();
        $configure($driver);

        Socialite::shouldReceive('driver')->with('authentik')->andReturn($driver);
    }

    public function test_login_page_shows_the_authentik_button_only_when_configured(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in with Authentik')
            ->assertSee(route('auth.authentik.redirect'))
            ->assertSee('name="password"', false);

        config(['services.authentik.client_secret' => null]);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Sign in with Authentik');

        $this->get(route('auth.authentik.redirect'))->assertNotFound();
    }

    public function test_redirect_sends_the_browser_to_authentik_with_pkce_and_openid_scopes(): void
    {
        $response = $this->get(route('auth.authentik.redirect'));

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://auth.example.test/application/o/authorize/?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('inventory-client', $query['client_id']);
        $this->assertSame(route('auth.authentik.callback'), $query['redirect_uri']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['state']);
    }

    public function test_a_new_authentik_user_gets_an_account_with_no_access_and_is_signed_in(): void
    {
        $this->authentikReturns([]);

        $response = $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']));

        $user = User::query()->where('authentik_id', 'authentik-sub-1')->sole();
        $response->assertRedirect(route('admin.profile.edit'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Jamie Tech', $user->name);
        $this->assertSame('jamie@example.com', $user->email);
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->isActive());
        $this->assertFalse($user->isStaff());
        $this->assertTrue($user->getAllPermissions()->isEmpty());
        $this->assertTrue(session(AuthentikLogin::SESSION_SIGNED_IN));
        $this->assertDatabaseHas('user_actions', ['user_id' => $user->id, 'action_type' => 'authentik_signup']);

        $this->get(route('admin.profile.edit'))->assertOk();
        $this->get(route('admin.trucks.index'))->assertForbidden();
    }

    public function test_a_connected_user_is_signed_in_with_their_existing_account_and_role(): void
    {
        $technician = User::factory()->active()->create(['role' => 'technician', 'email' => 'old@example.com']);
        $technician->syncRoles(['technician']);
        $technician->forceFill(['authentik_id' => 'authentik-sub-1'])->save();

        $this->authentikReturns(['email' => 'changed-in-authentik@example.com']);

        $response = $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']));

        $this->assertAuthenticatedAs($technician);
        $response->assertRedirect();
        $this->assertNotSame(route('admin.profile.edit'), $response->headers->get('Location'));
        $this->assertSame(1, User::query()->count());
        $this->assertSame('old@example.com', $technician->fresh()->email);
    }

    public function test_an_existing_account_is_linked_by_email_when_authentik_says_it_is_verified(): void
    {
        $admin = User::factory()->admin()->active()->create(['email' => 'Jamie@Example.com']);

        $this->authentikReturns(['email_verified' => true]);

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertSame('authentik-sub-1', $admin->fresh()->authentik_id);
        $this->assertSame(1, User::query()->count());
    }

    public function test_an_existing_account_is_not_taken_over_by_an_unverified_authentik_email(): void
    {
        $admin = User::factory()->admin()->active()->create(['email' => 'jamie@example.com']);

        $this->authentikReturns(['email_verified' => false]);

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['authentik' => 'An account with this email already exists. Sign in with your password, then connect Authentik from your profile.']);

        $this->assertGuest();
        $this->assertNull($admin->fresh()->authentik_id);
        $this->assertSame(1, User::query()->count());
    }

    public function test_an_account_already_connected_to_another_authentik_user_is_not_relinked_by_email(): void
    {
        $admin = User::factory()->admin()->active()->create(['email' => 'jamie@example.com']);
        $admin->forceFill(['authentik_id' => 'someone-else'])->save();

        $this->authentikReturns(['email_verified' => true]);

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('authentik');

        $this->assertGuest();
        $this->assertSame('someone-else', $admin->fresh()->authentik_id);
    }

    public function test_removed_and_inactive_accounts_cannot_sign_in(): void
    {
        $removed = User::factory()->active()->create();
        $removed->forceFill(['authentik_id' => 'authentik-sub-1'])->save();
        $removed->delete();

        $this->authentikReturns([]);

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['authentik' => 'This account has been removed. Please contact an administrator.']);
        $this->assertGuest();
        $this->assertSame(1, User::withTrashed()->count());

        $inactive = User::factory()->create(['status' => 'inactive']);
        $inactive->forceFill(['authentik_id' => 'authentik-sub-2'])->save();

        $this->authentikReturns(['sub' => 'authentik-sub-2']);

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('authentik');
        $this->assertGuest();
    }

    public function test_an_expired_or_cancelled_sign_in_returns_to_the_login_page(): void
    {
        $this->fakeAuthentikDriver(fn ($driver) => $driver->shouldReceive('user')->andThrow(new InvalidStateException));

        $this->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'stale']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['authentik' => 'Your Authentik sign-in expired. Please try again.']);

        $this->get(route('auth.authentik.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['authentik' => 'Authentik sign-in was cancelled.']);

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_signed_in_user_connects_their_authentik_account_from_their_profile(): void
    {
        $technician = User::factory()->active()->create(['role' => 'technician', 'email' => 'tech@example.com']);

        $this->actingAs($technician)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('Connect Authentik');

        $authentikUser = $this->authentikUser(['email' => 'different@example.com', 'email_verified' => false]);
        $this->fakeAuthentikDriver(function ($driver) use ($authentikUser): void {
            $driver->shouldReceive('redirect')->andReturn(redirect('https://auth.example.test/application/o/authorize/'));
            $driver->shouldReceive('user')->andReturn($authentikUser);
        });

        $this->actingAs($technician)->post(route('admin.profile.authentik.connect'))
            ->assertRedirect('https://auth.example.test/application/o/authorize/');

        $this->actingAs($technician)->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('success', 'Your Authentik account is connected.');

        $this->assertSame('authentik-sub-1', $technician->fresh()->authentik_id);
        $this->assertSame(1, User::query()->count());
        $this->assertDatabaseHas('user_actions', ['user_id' => $technician->id, 'action_type' => 'link_authentik']);
    }

    public function test_connecting_refuses_an_authentik_account_that_belongs_to_another_user(): void
    {
        $owner = User::factory()->active()->create();
        $owner->forceFill(['authentik_id' => 'authentik-sub-1'])->save();
        $technician = User::factory()->active()->create(['role' => 'technician']);

        $this->authentikReturns([]);

        $this->actingAs($technician)
            ->withSession([AuthentikLogin::SESSION_CONNECT_USER_ID => $technician->id])
            ->get(route('auth.authentik.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('error', 'That Authentik account is already connected to another user here.');

        $this->assertNull($technician->fresh()->authentik_id);
        $this->assertAuthenticatedAs($technician);
    }

    public function test_the_users_list_marks_who_signs_in_with_authentik(): void
    {
        $admin = User::factory()->admin()->active()->create();
        $linked = User::factory()->active()->create(['name' => 'Linked Person']);
        $linked->forceFill(['authentik_id' => 'authentik-sub-1'])->save();

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeInOrder(['Linked Person', 'Signs in with Authentik']);

        $linked->forceFill(['authentik_id' => null])->save();

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Signs in with Authentik');
    }

    public function test_password_login_can_be_turned_off(): void
    {
        config(['authorization.password_login' => false]);
        $user = User::factory()->admin()->active()->create();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in with Authentik')
            ->assertDontSee('name="password"', false);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertNotFound();

        $this->assertGuest();
    }

    public function test_signing_out_after_an_authentik_sign_in_also_signs_out_of_authentik_when_configured(): void
    {
        config(['services.authentik.logout_url' => 'https://auth.example.test/application/o/inventory/end-session/']);
        $user = User::factory()->admin()->active()->create();

        $this->actingAs($user)
            ->withSession([AuthentikLogin::SESSION_SIGNED_IN => true])
            ->post(route('logout'))
            ->assertRedirect('https://auth.example.test/application/o/inventory/end-session/');
        $this->assertGuest();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect('/login');
    }
}
