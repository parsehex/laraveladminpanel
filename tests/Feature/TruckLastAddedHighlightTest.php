<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TruckLastAddedHighlightTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Truck $truck;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->admin()->active()->create();
        $this->user->syncRoles(['admin']);

        $this->truck = Truck::query()->create([
            'name' => 'Highlight Truck',
            'units_on_truck' => 0,
            'cost_of_truck' => 0,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
        ]);

        $this->category = Category::query()->create([
            'name' => 'Washers',
            'type' => ItemType::Appliance,
            'status' => 1,
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
        ]);
    }

    private function item(string $unitLabel, Carbon $createdAt): TruckAppliance
    {
        $item = TruckAppliance::query()->create([
            'truck_id' => $this->truck->id,
            'category_id' => $this->category->id,
            'unit_label' => $unitLabel,
            'product_name' => 'Washer '.$unitLabel,
            'status' => 'Testing',
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
        ]);

        $item->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $item;
    }

    public function test_the_most_recently_created_item_is_highlighted(): void
    {
        $this->item('HT-001', now()->subDay());
        $this->item('HT-002', now());
        $this->item('HT-003', now()->subDays(2));

        $response = $this->actingAs($this->user)->get(route('admin.trucks.show', $this->truck));

        $response->assertOk();
        $this->assertMatchesRegularExpression('/HT-002\s*<span[^>]*data-last-added-badge/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'data-last-added-badge'));
        $this->assertSame(1, substr_count($response->getContent(), 'appliance-status-row appliance-last-added'));
    }

    public function test_items_added_at_the_same_time_highlight_the_newest_id(): void
    {
        $addedAt = now();
        $this->item('HT-001', $addedAt);
        $this->item('HT-002', $addedAt);

        $response = $this->actingAs($this->user)->get(route('admin.trucks.show', $this->truck));

        $response->assertOk();
        $this->assertMatchesRegularExpression('/HT-002\s*<span[^>]*data-last-added-badge/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'data-last-added-badge'));
    }

    public function test_a_truck_without_items_highlights_nothing(): void
    {
        $response = $this->actingAs($this->user)->get(route('admin.trucks.show', $this->truck));

        $response->assertOk();
        $response->assertDontSee('data-last-added-badge', false);
    }
}
