<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function adminUser(): User
    {
        return User::factory()->admin()->active()->create();
    }

    public function test_admin_creates_an_invite_link_that_is_shown_once_and_stored_hashed(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->post(route('admin.users.invitations.store'), [
            'role' => 'technician',
            'name' => 'Jamie Tech',
            'email' => '',
            'platform' => '',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $invitationUrl = session('invitation_url');
        $this->assertNotEmpty($invitationUrl);

        $plainToken = basename(parse_url($invitationUrl, PHP_URL_PATH));
        $invitation = UserInvitation::query()->sole();
        $this->assertSame(UserInvitation::hashToken($plainToken), $invitation->token_hash);
        $this->assertNotSame($plainToken, $invitation->token_hash);
        $this->assertSame('technician', $invitation->role);
        $this->assertSame('Jamie Tech', $invitation->name);
        $this->assertNull($invitation->email);
        $this->assertSame($admin->id, $invitation->created_by);
        $this->assertTrue($invitation->expires_at->between(now()->addDays(6), now()->addDays(8)));

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Invite link ready')
            ->assertSee($invitationUrl)
            ->assertSee('Jamie Tech');

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee($invitationUrl)
            ->assertSee('1 pending');
    }

    public function test_staff_without_users_create_cannot_create_or_see_invites(): void
    {
        $technician = User::factory()->active()->create(['role' => 'technician']);

        $this->actingAs($technician)
            ->post(route('admin.users.invitations.store'), ['role' => 'admin'])
            ->assertForbidden();

        $this->assertDatabaseCount('user_invitations', 0);

        $this->actingAs($technician)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Create invite link');
    }

    public function test_invited_person_creates_their_account_with_the_chosen_role_and_is_signed_in(): void
    {
        $invitation = UserInvitation::factory()->forToken('valid-token')->create([
            'role' => 'kit_maker',
            'name' => 'Pat Seller',
            'platform' => 'shopify',
        ]);

        $this->get(route('invitation.show', 'valid-token'))
            ->assertOk()
            ->assertSee('Create Your Account')
            ->assertSee('Pat Seller');

        $response = $this->post(route('invitation.accept', 'valid-token'), [
            'name' => 'Pat Seller',
            'email' => 'pat@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
            'role' => 'admin',
        ]);

        $user = User::query()->where('email', 'pat@example.com')->sole();
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect();
        $this->assertSame(['kit_maker'], $user->getRoleNames()->all());
        $this->assertSame('kit_maker', $user->role);
        $this->assertSame('shopify', $user->platform);
        $this->assertSame('active', $user->status);
        $this->assertTrue(password_verify('secret-pass-1', $user->password));

        $invitation->refresh();
        $this->assertNotNull($invitation->accepted_at);
        $this->assertSame($user->id, $invitation->accepted_user_id);
        $this->assertDatabaseHas('user_actions', ['user_id' => $user->id, 'action_type' => 'accept_invitation']);
    }

    public function test_an_invite_link_only_works_once(): void
    {
        UserInvitation::factory()->forToken('once-token')->create();

        $this->post(route('invitation.accept', 'once-token'), [
            'name' => 'First Person',
            'email' => 'first@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect();

        auth()->logout();

        $this->get(route('invitation.show', 'once-token'))->assertNotFound();
        $this->post(route('invitation.accept', 'once-token'), [
            'name' => 'Second Person',
            'email' => 'second@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_expired_unknown_and_revoked_links_are_not_found(): void
    {
        UserInvitation::factory()->forToken('expired-token')->expired()->create();
        $revocable = UserInvitation::factory()->forToken('revoked-token')->create();

        $this->get(route('invitation.show', 'expired-token'))->assertNotFound();
        $this->get(route('invitation.show', 'no-such-token'))->assertNotFound();

        $admin = $this->adminUser();
        $this->actingAs($admin)
            ->delete(route('admin.users.invitations.destroy', $revocable))
            ->assertRedirect(route('admin.users.index'));
        $this->assertModelMissing($revocable);

        auth()->logout();
        $this->get(route('invitation.show', 'revoked-token'))->assertNotFound();
    }

    public function test_an_email_set_by_the_admin_cannot_be_changed_by_the_invited_person(): void
    {
        UserInvitation::factory()->forToken('locked-token')->create(['email' => 'chosen@example.com']);

        $this->post(route('invitation.accept', 'locked-token'), [
            'name' => 'Someone',
            'email' => 'other@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'chosen@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);
    }

    public function test_accepting_with_an_existing_email_fails_and_leaves_the_invite_usable(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $invitation = UserInvitation::factory()->forToken('dupe-token')->create();

        $this->from(route('invitation.show', 'dupe-token'))
            ->post(route('invitation.accept', 'dupe-token'), [
                'name' => 'Someone',
                'email' => 'taken@example.com',
                'password' => 'secret-pass-1',
                'password_confirmation' => 'secret-pass-1',
            ])
            ->assertRedirect(route('invitation.show', 'dupe-token'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull($invitation->refresh()->accepted_at);
    }

    public function test_admin_can_create_a_user_directly_without_a_registration_code(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Direct User',
            'email' => 'direct@example.com',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
            'role' => 'technician',
            'status' => 'active',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', ['email' => 'direct@example.com', 'role' => 'technician']);
    }
}
