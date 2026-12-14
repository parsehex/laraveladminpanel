<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SiteMoveBannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_signed_in_users_see_a_link_to_the_same_page_at_the_new_address(): void
    {
        config(['app.moved_to_url' => 'https://inventory.example.test/']);
        $user = User::factory()->admin()->active()->create();

        $this->actingAs($user)->get('/admin/profile?tab=api')
            ->assertOk()
            ->assertSee('This site is moving to inventory.example.test.')
            ->assertSee('https://inventory.example.test/admin/profile?tab=api');
    }

    public function test_no_banner_without_a_new_address_or_for_guests(): void
    {
        $user = User::factory()->admin()->active()->create();

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertDontSee('This site is moving');

        Auth::logout();
        config(['app.moved_to_url' => 'https://inventory.example.test']);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('This site is moving');
    }

    public function test_no_banner_when_the_new_address_is_this_site(): void
    {
        $currentHost = parse_url(route('admin.profile.edit'), PHP_URL_HOST);
        config(['app.moved_to_url' => 'https://'.strtoupper($currentHost)]);
        $user = User::factory()->admin()->active()->create();

        $this->actingAs($user)->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertDontSee('This site is moving');
    }
}
