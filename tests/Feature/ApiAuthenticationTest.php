<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role, string $status = 'active'): User
    {
        $user = User::factory()->create(['status' => $status, 'role' => $role]);
        $user->syncRoles([$role]);

        return $user;
    }

    public function test_requests_without_a_token_get_a_json_401_even_without_an_accept_header(): void
    {
        $response = $this->get('/api/v1/me');

        $response->assertUnauthorized();
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_a_real_bearer_token_authenticates_and_me_reports_permissions(): void
    {
        $user = $this->userWithRole('technician');
        $plainTextToken = $user->createToken('Claude', ['read'])->plainTextToken;

        $response = $this->withToken($plainTextToken)->getJson(route('api.v1.me'));

        $response->assertOk();
        $response->assertJsonPath('data.id', $user->id);
        $response->assertJsonPath('data.roles', ['technician']);
        $response->assertJsonPath('data.token.name', 'Claude');
        $response->assertJsonPath('data.token.abilities', ['read']);
        $this->assertContains('inventory.view', $response->json('data.permissions'));
        $this->assertNotContains('sales.create', $response->json('data.permissions'));
    }

    public function test_a_revoked_token_is_rejected(): void
    {
        $user = $this->userWithRole('technician');
        $newToken = $user->createToken('Claude', ['read']);
        $newToken->accessToken->delete();

        $this->withToken($newToken->plainTextToken)->getJson(route('api.v1.me'))->assertUnauthorized();
    }

    public function test_a_token_without_the_read_ability_is_rejected(): void
    {
        Sanctum::actingAs($this->userWithRole('technician'), ['something-else']);

        $this->getJson(route('api.v1.items.index'))->assertForbidden();
    }

    public function test_an_inactive_account_cannot_use_its_tokens(): void
    {
        Sanctum::actingAs($this->userWithRole('technician', 'inactive'), ['read']);

        $this->getJson(route('api.v1.me'))
            ->assertForbidden()
            ->assertJsonPath('message', 'This account is inactive.');
    }

    public function test_an_account_without_admin_access_cannot_use_the_api(): void
    {
        Sanctum::actingAs($this->userWithRole('user'), ['read']);

        $this->getJson(route('api.v1.me'))
            ->assertForbidden()
            ->assertJsonPath('message', 'This account does not have admin access.');
    }

    public function test_endpoints_require_the_same_permission_as_the_admin_page(): void
    {
        Sanctum::actingAs($this->userWithRole('kit_maker'), ['read']);

        $this->getJson(route('api.v1.me'))->assertOk();

        foreach (['items.index', 'trucks.index', 'models.index', 'parts.index', 'sales.index', 'custom-sales.index', 'categories.index', 'statuses.index'] as $routeName) {
            $this->getJson(route('api.v1.'.$routeName))->assertForbidden();
        }
    }

    public function test_missing_records_get_a_plain_404_message(): void
    {
        Sanctum::actingAs($this->userWithRole('technician'), ['read']);

        $this->getJson(route('api.v1.items.show', 999999))
            ->assertNotFound()
            ->assertExactJson(['message' => 'No item found with ID 999999.']);
    }
}
