<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\Model as CatalogModel;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiInventoryTest extends TestCase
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

    private function truck(string $name, array $attributes = []): Truck
    {
        return Truck::query()->create([
            'name' => $name,
            'units_on_truck' => 10,
            'cost_of_truck' => 1000,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
            ...$attributes,
        ]);
    }

    private function item(Truck $truck, array $attributes = []): TruckAppliance
    {
        return TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'quantity' => 1,
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
            ...$attributes,
        ]);
    }

    public function test_items_can_be_searched_by_unit_label_and_report_costs(): void
    {
        $truck = $this->truck('WF-003');
        $match = $this->item($truck, ['unit_label' => 'WF-003-116', 'price' => 28.14, 'msrp' => 289.99, 'status' => 'Show Room']);
        $match->parts()->create(['part_number' => 'P-1', 'description' => 'Caster', 'cost' => 5.5, 'user_id' => $this->user->id]);
        $this->item($truck, ['unit_label' => 'WF-003-117']);

        $response = $this->getJson(route('api.v1.items.index', ['search' => 'wf-003-116']));

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $match->id);
        $response->assertJsonPath('data.0.truck', ['id' => $truck->id, 'name' => 'WF-003']);
        $response->assertJsonPath('data.0.our_cost', 28.14);
        $response->assertJsonPath('data.0.parts_cost', 5.5);
        $response->assertJsonPath('data.0.total_cost', 33.64);
        $response->assertJsonPath('data.0.url', route('admin.inventory.show', $match->id));
        $response->assertJsonPath('meta.total', 1);
    }

    public function test_status_filter_accepts_a_comma_list_and_treats_blank_status_as_triage(): void
    {
        $truck = $this->truck('Alpha');
        $ready = $this->item($truck, ['status' => 'Ready']);
        $showroom = $this->item($truck, ['status' => 'Show Room']);
        $blank = $this->item($truck, ['status' => null]);
        $this->item($truck, ['status' => 'Sold']);

        $this->getJson(route('api.v1.items.index', ['status' => 'Ready,Show Room']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $ready->id])
            ->assertJsonFragment(['id' => $showroom->id]);

        $this->getJson(route('api.v1.items.index', ['status' => 'Triage']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $blank->id)
            ->assertJsonPath('data.0.status', 'Triage');
    }

    public function test_items_can_be_filtered_by_type_truck_and_exact_identifiers(): void
    {
        $furnitureCategory = Category::query()->create(['name' => 'Chairs', 'type' => ItemType::Furniture, 'status' => 1]);
        $model = CatalogModel::query()->create(['model_number' => 'TKUM1025', 'status' => 1]);
        $alpha = $this->truck('Alpha');
        $beta = $this->truck('Beta');

        $chair = $this->item($alpha, ['category_id' => $furnitureCategory->id, 'model_id' => $model->id, 'serial_number' => 'SER-100']);
        $appliance = $this->item($alpha, ['serial_number' => 'SER-1000']);
        $onBeta = $this->item($beta, ['serial_number' => 'SER-200']);

        $this->getJson(route('api.v1.items.index', ['type' => 'furniture']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $chair->id)
            ->assertJsonPath('data.0.type', 'furniture');

        $this->getJson(route('api.v1.items.index', ['truck_id' => $beta->id]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $onBeta->id);

        $this->getJson(route('api.v1.items.index', ['serial_number' => 'ser-100']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $chair->id);

        $this->getJson(route('api.v1.items.index', ['model_number' => 'tkum1025']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.model.model_number', 'TKUM1025');

        $this->getJson(route('api.v1.items.index', ['search' => (string) $appliance->id]))
            ->assertJsonFragment(['id' => $appliance->id]);
    }

    public function test_items_on_deleted_trucks_are_excluded(): void
    {
        $live = $this->item($this->truck('Live'));
        $deletedTruck = $this->truck('Gone');
        $this->item($deletedTruck);
        $deletedTruck->delete();

        $this->getJson(route('api.v1.items.index'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $live->id);
    }

    public function test_item_detail_includes_parts_and_newest_first_status_history(): void
    {
        $item = $this->item($this->truck('Alpha'), ['status' => 'Testing']);
        $item->parts()->create(['part_number' => 'WP3149400', 'description' => 'Switch', 'cost' => 25.06, 'user_id' => $this->user->id]);
        $item->statusHistories()->create(['status' => 'Testing', 'notes' => 'Arrived', 'user_id' => $this->user->id, 'created_at' => now()->subHour()]);
        $item->statusHistories()->create(['status' => 'Repair', 'notes' => 'Bad switch [repair-result:abc]', 'user_id' => $this->user->id, 'created_at' => now()]);

        $response = $this->getJson(route('api.v1.items.show', $item));

        $response->assertOk();
        $response->assertJsonPath('data.parts.0.part_number', 'WP3149400');
        $response->assertJsonPath('data.parts.0.added_by', $this->user->name);
        $response->assertJsonPath('data.status_history.0.status', 'Repair');
        $response->assertJsonPath('data.status_history.0.notes', 'Bad switch');
        $response->assertJsonPath('data.status_history.1.status', 'Testing');
    }

    public function test_list_parameters_are_validated(): void
    {
        $this->getJson(route('api.v1.items.index', ['per_page' => 500]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->getJson(route('api.v1.items.index', ['sort' => 'password']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sort');

        $this->getJson(route('api.v1.items.index', ['type' => 'car']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_trucks_report_their_cost_method(): void
    {
        $spread = $this->truck('Spread');
        $fixed = $this->truck('Fixed', ['cost_method' => 'fixed_percent', 'cost_percent' => 12.5]);

        $this->getJson(route('api.v1.trucks.show', $spread))
            ->assertJsonPath('data.cost_method', 'spread')
            ->assertJsonPath('data.cost_percent', null);

        $this->getJson(route('api.v1.trucks.show', $fixed))
            ->assertJsonPath('data.cost_method', 'fixed_percent')
            ->assertJsonPath('data.cost_percent', 12.5);
    }

    public function test_trucks_include_item_counts_status_counts_and_totals(): void
    {
        $truck = $this->truck('PCMH-002');
        $this->item($truck, ['status' => 'Sold', 'price' => 100, 'msrp' => 500, 'sold_price' => 300]);
        $this->item($truck, ['status' => 'Testing', 'price' => 50, 'msrp' => 250]);
        $this->item($truck, ['status' => '', 'price' => 25, 'msrp' => 100]);
        $this->truck('Empty');

        $response = $this->getJson(route('api.v1.trucks.index', ['search' => 'pcmh']));

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.item_count', 3);
        $response->assertJsonPath('data.0.status_counts', ['Sold' => 1, 'Testing' => 1, 'Triage' => 1]);
        $response->assertJsonPath('data.0.total_msrp', 850);
        $response->assertJsonPath('data.0.total_our_cost', 175);
        $response->assertJsonPath('data.0.revenue_to_date', 300);

        $this->getJson(route('api.v1.trucks.show', $truck))
            ->assertOk()
            ->assertJsonPath('data.name', 'PCMH-002')
            ->assertJsonPath('data.status_counts.Testing', 1);
    }

    public function test_trucks_can_be_filtered_by_item_status(): void
    {
        $withReady = $this->truck('Has Ready');
        $this->item($withReady, ['status' => 'Ready']);
        $this->item($this->truck('Only Sold'), ['status' => 'Sold']);

        $this->getJson(route('api.v1.trucks.index', ['item_status' => 'Ready']))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $withReady->id);
    }
}
