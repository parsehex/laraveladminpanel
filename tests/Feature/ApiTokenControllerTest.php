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

    public function test_creating_a_token_shows_a_claude_code_setup_prompt_once(): void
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

        $profile = $this->actingAs($user)->get(route('admin.profile.edit'));

        $profile->assertOk();
        $profile->assertSee('Paste this into Claude Code');
        $profile->assertSee('Claude Code laptop');
        $profile->assertViewHas('claudeSetupPrompt', function (string $prompt) use ($plainTextToken, $user) {
            return str_contains($prompt, '"ADMIN_API_URL": "'.url('/api/v1').'"')
                && str_contains($prompt, '"ADMIN_API_TOKEN": "'.$plainTextToken.'"')
                && str_contains($prompt, url('/api/v1').'/claude/skill" -o ~/.claude/skills/admin-api/SKILL.md')
                && str_contains($prompt, '('.$user->name.')');
        });

        $this->withToken($plainTextToken)->getJson(route('api.v1.me'))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_the_token_and_setup_prompt_are_not_shown_again_on_later_visits(): void
    {
        $user = $this->staffUser();
        $user->createToken('Existing', ['read']);

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('Existing')
            ->assertViewHas('claudeSetupPrompt', null)
            ->assertDontSee('Paste this into Claude Code')
            ->assertDontSee('ADMIN_API_TOKEN');
    }

    public function test_allow_changes_decides_whether_a_token_can_write(): void
    {
        $user = $this->staffUser();

        $this->actingAs($user)->post(route('admin.profile.api-tokens.store'), ['token_name' => 'Look up', 'allow_changes' => '0']);
        $this->actingAs($user)->post(route('admin.profile.api-tokens.store'), ['token_name' => 'Changes', 'allow_changes' => '1']);

        $this->assertSame(['read'], $user->tokens()->where('name', 'Look up')->sole()->abilities);
        $this->assertSame(['read', 'write'], $user->tokens()->where('name', 'Changes')->sole()->abilities);

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('Look up only')
            ->assertSee('Look up &amp; change', false);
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
}
