<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenControllerTest extends TestCase
{
    use RefreshDatabase;

    private function staffUser(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->admin()->active()->create();
        $user->syncRoles(['technician']);

        return $user;
    }

    public function test_creating_a_token_shows_it_once_with_a_claude_settings_snippet(): void
    {
        $user = $this->staffUser();

        $response = $this->actingAs($user)
            ->post(route('admin.profile.api-tokens.store'), ['token_name' => 'Claude Code laptop']);

        $response->assertRedirect(route('admin.profile.edit'));
        $plainTextToken = session('api_token');
        $this->assertNotEmpty($plainTextToken);

        $token = $user->tokens()->sole();
        $this->assertSame('Claude Code laptop', $token->name);
        $this->assertSame(['read'], $token->abilities);

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee($plainTextToken)
            ->assertSee('ADMIN_API_TOKEN')
            ->assertSee('Claude Code laptop');

        $this->withToken($plainTextToken)->getJson(route('api.v1.me'))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_the_token_is_not_shown_again_on_later_visits(): void
    {
        $user = $this->staffUser();
        $user->createToken('Existing', ['read']);

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('Existing')
            ->assertDontSee('ADMIN_API_TOKEN');
    }

    public function test_a_token_name_is_required(): void
    {
        $user = $this->staffUser();

        $this->actingAs($user)
            ->post(route('admin.profile.api-tokens.store'), ['token_name' => ''])
            ->assertSessionHasErrors('token_name');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_users_can_revoke_their_own_tokens_but_not_someone_elses(): void
    {
        $user = $this->staffUser();
        $other = User::factory()->active()->create();
        $mine = $user->createToken('Mine', ['read'])->accessToken;
        $theirs = $other->createToken('Theirs', ['read'])->accessToken;

        $this->actingAs($user)
            ->delete(route('admin.profile.api-tokens.destroy', $theirs->id))
            ->assertNotFound();
        $this->assertModelExists($theirs);

        $this->actingAs($user)
            ->delete(route('admin.profile.api-tokens.destroy', $mine->id))
            ->assertRedirect(route('admin.profile.edit'));
        $this->assertModelMissing($mine);
    }

    public function test_the_claude_skill_downloads_with_this_sites_api_url(): void
    {
        $user = $this->staffUser();

        $response = $this->actingAs($user)->get(route('admin.profile.claude-skill'));

        $response->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename="SKILL.md"');
        $this->assertStringStartsWith("---\nname: admin-api\n", $response->getContent());
        $this->assertStringContainsString(url('/api/v1'), $response->getContent());
        $this->assertStringContainsString('$ADMIN_API_TOKEN', $response->getContent());
    }
}
