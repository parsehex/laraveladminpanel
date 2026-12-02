<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\ClaudeController;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiClaudeSkillTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsStaff(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->active()->create(['role' => 'kit_maker']);
        $user->syncRoles(['kit_maker']);

        Sanctum::actingAs($user, ['read']);
    }

    public function test_the_skill_and_guide_require_a_token(): void
    {
        $this->get(route('api.v1.claude.skill'))->assertUnauthorized();
        $this->get(route('api.v1.claude.guide'))->assertUnauthorized();
    }

    public function test_the_installed_skill_is_a_generic_stub_that_fetches_the_live_guide(): void
    {
        $this->actingAsStaff();

        $response = $this->get(route('api.v1.claude.skill'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

        $skill = $response->getContent();
        $this->assertStringStartsWith("---\nname: admin-api\ndescription: ", $skill);
        $this->assertStringContainsString('<!-- skill-version: '.ClaudeController::SKILL_VERSION.' -->', $skill);
        $this->assertStringContainsString('"$ADMIN_API_URL/claude/guide"', $skill);
        $this->assertStringNotContainsString(url('/'), $skill, 'The stub must not bake in a URL; it reads $ADMIN_API_URL.');
    }

    public function test_the_guide_documents_the_api_for_this_site_and_the_current_skill_version(): void
    {
        $this->actingAsStaff();

        $response = $this->get(route('api.v1.claude.guide'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

        $guide = $response->getContent();
        $this->assertStringContainsString(url('/api/v1'), $guide);
        $this->assertStringContainsString('installed `admin-api` skill file is **'.ClaudeController::SKILL_VERSION.'**', $guide);
        $this->assertStringContainsString('$ADMIN_API_URL/claude/skill', $guide);
        $this->assertStringNotContainsString('&amp;', $guide);
    }

    public function test_the_guide_documents_every_api_endpoint(): void
    {
        $this->actingAsStaff();

        $guide = $this->get(route('api.v1.claude.guide'))->getContent();

        $documentedPaths = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.v1.'))
            ->reject(fn ($route) => str_starts_with((string) $route->getName(), 'api.v1.claude.'))
            ->map(fn ($route) => '/'.preg_replace('/\{[^}]+\}/', '{id}', str($route->uri())->after('api/v1/')->toString()));

        foreach ($documentedPaths as $path) {
            $this->assertStringContainsString('`'.$path.'`', $guide, "The Claude guide does not document {$path}.");
        }
    }
}
