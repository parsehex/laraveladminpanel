<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryLocation;
use App\Models\InventoryStatus;
use App\Models\Model as CatalogModel;
use App\Models\Part;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $this->user = User::factory()->admin()->active()->create();
        $this->user->syncRoles(['admin']);

        Sanctum::actingAs($this->user, ['read']);
    }

    private function itemOnTruck(array $attributes): TruckAppliance
    {
        $truck = Truck::query()->firstOrCreate(['name' => 'Alpha'], [
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        return TruckAppliance::query()->create(['truck_id' => $truck->id, 'quantity' => 1, ...$attributes]);
    }

    public function test_models_can_be_looked_up_by_exact_model_number_or_search(): void
    {
        $ranges = Category::query()->create(['name' => 'Ranges', 'type' => ItemType::Appliance, 'status' => 1]);
        $amana = CatalogModel::query()->create(['model_number' => 'ACR4303MFW7', 'brand' => 'Amana', 'category_id' => $ranges->id, 'msrp' => 666, 'status' => 1]);
        CatalogModel::query()->create(['model_number' => 'ACR4303MFW8', 'brand' => 'Amana', 'status' => 1]);

        $this->getJson(route('api.v1.models.index', ['model_number' => 'acr4303mfw7']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $amana->id)
            ->assertJsonPath('data.0.msrp', 666)
            ->assertJsonPath('data.0.category.name', 'Ranges');

        $this->getJson(route('api.v1.models.index', ['search' => 'ACR4303']))
            ->assertJsonCount(2, 'data');
    }

    public function test_model_detail_lists_linked_parts(): void
    {
        $model = CatalogModel::query()->create(['model_number' => 'WFC315S0JW0', 'status' => 1]);
        $part = Part::query()->create(['part_number' => 'WP3149400', 'product_name' => 'Infinite switch']);
        $model->parts()->attach($part->id);

        $this->getJson(route('api.v1.models.show', $model))
            ->assertOk()
            ->assertJsonPath('data.parts_count', 1)
            ->assertJsonPath('data.parts.0.part_number', 'WP3149400');
    }

    public function test_categories_include_active_subcategories_and_filter_by_type(): void
    {
        $chairs = Category::query()->create(['name' => 'Chairs', 'type' => ItemType::Furniture, 'status' => 1]);
        $chairs->subcategories()->create(['name' => 'Office Chairs', 'status' => 1]);
        $chairs->subcategories()->create(['name' => 'Retired', 'status' => 0]);
        Category::query()->create(['name' => 'Ranges', 'type' => ItemType::Appliance, 'status' => 1]);
        Category::query()->create(['name' => 'Old', 'type' => ItemType::Furniture, 'status' => 0]);

        $this->getJson(route('api.v1.categories.index', ['type' => 'furniture']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Chairs')
            ->assertJsonPath('data.0.subcategories', [['id' => $chairs->subcategories()->where('name', 'Office Chairs')->value('id'), 'name' => 'Office Chairs', 'active' => true]]);

        $this->getJson(route('api.v1.categories.index', ['type' => 'furniture', 'include_inactive' => 1]))
            ->assertJsonCount(2, 'data');
    }

    public function test_brands_can_be_searched(): void
    {
        Brand::query()->create(['name' => 'Whirlpool', 'status' => 1]);
        Brand::query()->create(['name' => 'Amana', 'status' => 1]);

        $this->getJson(route('api.v1.brands.index', ['search' => 'whirl']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Whirlpool');
    }

    public function test_statuses_report_live_item_counts_and_hide_archived_by_default(): void
    {
        $this->itemOnTruck(['status' => 'Ready']);
        $this->itemOnTruck(['status' => 'Ready']);
        $this->itemOnTruck(['status' => null]);
        InventoryStatus::query()->create(['name' => 'Retired Status', 'sort_order' => 99, 'archived_at' => now()]);

        $statuses = collect($this->getJson(route('api.v1.statuses.index'))->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(2, $statuses['Ready']['item_count']);
        $this->assertSame(1, $statuses['Triage']['item_count']);
        $this->assertArrayNotHasKey('Retired Status', $statuses);

        $withArchived = collect($this->getJson(route('api.v1.statuses.index', ['include_archived' => 1]))->json('data'))->keyBy('name');
        $this->assertTrue($withArchived['Retired Status']['archived']);
    }

    public function test_locations_merge_the_catalog_with_free_text_labels(): void
    {
        InventoryLocation::query()->create(['name' => 'Back Dock']);
        $this->itemOnTruck(['location' => 'Bay 3']);

        $this->getJson(route('api.v1.locations.index'))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Back Dock', 'item_count' => 0, 'in_catalog' => true])
            ->assertJsonFragment(['name' => 'Bay 3', 'item_count' => 1, 'in_catalog' => false]);
    }

    public function test_parts_can_be_filtered_by_compatible_model_and_stock(): void
    {
        $model = CatalogModel::query()->create(['model_number' => 'WFC315S0JW0', 'status' => 1]);
        $compatible = Part::query()->create(['part_number' => 'WP3149400', 'total_stock' => 2]);
        $compatible->models()->attach($model->id);
        Part::query()->create(['part_number' => 'OTHER-1', 'total_stock' => 0]);

        $this->getJson(route('api.v1.parts.index', ['model_number' => 'wfc315s0jw0']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.part_number', 'WP3149400')
            ->assertJsonPath('data.0.compatible_models.0.model_number', 'WFC315S0JW0');

        $this->getJson(route('api.v1.parts.index', ['in_stock' => 0]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.part_number', 'OTHER-1');
    }
}
