<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\InventoryStatusHistory;
use App\Models\Model as CatalogModel;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use App\Models\UserAction;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiItemChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Truck $truck;

    private Category $ranges;

    private Category $chairs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $this->user = User::factory()->active()->create(['role' => 'admin']);
        $this->user->syncRoles(['admin']);

        $this->truck = Truck::query()->create([
            'name' => 'PCMH-002',
            'cost_of_truck' => 1000,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->ranges = Category::query()->create(['name' => 'Ranges', 'type' => ItemType::Appliance, 'status' => 1]);
        $this->chairs = Category::query()->create(['name' => 'Chairs', 'type' => ItemType::Furniture, 'status' => 1]);
    }

    private function withWriteToken(string $name = 'Claude laptop'): static
    {
        return $this->withToken($this->user->createToken($name, ['read', 'write'])->plainTextToken);
    }

    private function item(array $attributes = []): TruckAppliance
    {
        return TruckAppliance::query()->create([
            'truck_id' => $this->truck->id,
            'quantity' => 1,
            'created_by' => $this->user->id,
            'updated_by' => $this->user->id,
            ...$attributes,
        ]);
    }

    public function test_a_look_up_only_token_cannot_make_changes(): void
    {
        $item = $this->item(['status' => 'Testing']);
        $readOnly = $this->user->createToken('Read only', ['read'])->plainTextToken;

        $this->withToken($readOnly)
            ->patchJson(route('api.v1.items.status.update', $item), ['status' => 'Ready'])
            ->assertForbidden()
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'Allow changes'));

        $this->assertSame('Testing', $item->fresh()->status);
    }

    public function test_status_changes_are_recorded_as_made_via_the_api(): void
    {
        $item = $this->item(['status' => 'Testing']);

        $response = $this->withWriteToken('Claude laptop')
            ->patchJson(route('api.v1.items.status.update', $item), [
                'status' => 'Show Room',
                'notes' => 'Moved to the floor',
            ]);

        $response->assertOk();
        $response->assertJsonPath('data.status', 'Show Room');
        $response->assertJsonPath('data.location', 'Showroom');
        $response->assertJsonPath('data.status_history.0.via', 'api');
        $response->assertJsonPath('data.status_history.0.api_token_name', 'Claude laptop');

        $history = InventoryStatusHistory::query()->where('truck_appliance_id', $item->id)->sole();
        $this->assertSame('api', $history->source);
        $this->assertSame('Claude laptop', $history->api_token_name);
        $this->assertSame($this->user->id, $history->user_id);

        $action = UserAction::query()->where('action_type', 'showroom_sent')->sole();
        $this->assertTrue($action->viaApi());
        $this->assertSame('Claude laptop', $action->api_token_name);
    }

    public function test_changes_in_the_admin_site_are_not_marked_as_api(): void
    {
        $item = $this->item(['status' => 'Testing']);

        $this->actingAs($this->user)
            ->patch(route('admin.inventory.status.update', $item), ['status' => 'Ready'])
            ->assertRedirect();

        $history = InventoryStatusHistory::query()->where('truck_appliance_id', $item->id)->sole();
        $this->assertNull($history->source);
        $this->assertFalse(UserAction::query()->where('action_type', 'ready_unit')->sole()->viaApi());
    }

    public function test_the_status_endpoint_sends_sales_to_the_sell_endpoint(): void
    {
        $item = $this->item(['status' => 'Ready']);

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.status.update', $item), ['status' => 'Sold'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', fn (string $message) => str_contains($message, '/sell'));

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.status.update', $item), ['status' => 'Bogus'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_location_changes_are_logged_and_can_be_cleared(): void
    {
        $item = $this->item(['location' => 'Bay 1']);

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.location.update', $item), ['location' => ' Bay 4 '])
            ->assertOk()
            ->assertJsonPath('data.location', 'Bay 4');

        $action = UserAction::query()->where('action_type', 'update_location')->sole();
        $this->assertSame(['from' => 'Bay 1', 'to' => 'Bay 4'], $action->extra);
        $this->assertTrue($action->viaApi());

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.location.update', $item), ['location' => null])
            ->assertOk()
            ->assertJsonPath('data.location', null);

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.location.update', $item), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');
    }

    public function test_items_can_be_added_to_a_truck_with_a_starting_status(): void
    {
        $this->item(['unit_label' => 'PCMH-002-007', 'msrp' => 500]);

        $response = $this->withWriteToken()
            ->postJson(route('api.v1.items.store', $this->truck), [
                'category' => 'Ranges',
                'brand' => 'Amana',
                'model_number' => 'acr4303mfw8',
                'serial_number' => 'rd1348763',
                'msrp' => 500,
                'product_name' => 'Amana 30 in. electric range',
                'receiving_condition' => 'B-Grade',
                'fuel_type' => 'Electric',
                'status' => 'Testing',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('data.unit_label', 'PCMH-002-008');
        $response->assertJsonPath('data.model.model_number', 'ACR4303MFW8');
        $response->assertJsonPath('data.serial_number', 'RD1348763');
        $response->assertJsonPath('data.status', 'Testing');
        $response->assertJsonPath('data.our_cost', 500);
        $response->assertJsonPath('data.status_history.0.via', 'api');

        $this->assertSame('500.00', $this->truck->appliances()->where('unit_label', 'PCMH-002-007')->value('price'), 'Truck cost is re-spread across items.');
        $this->assertTrue(CatalogModel::query()->where('model_number', 'ACR4303MFW8')->exists());
        $this->assertTrue(UserAction::query()->where('action_type', 'create_appliance')->sole()->viaApi());
        $this->assertTrue(UserAction::query()->where('action_type', 'add_model')->sole()->viaApi());
    }

    public function test_adding_an_item_validates_like_the_admin_form(): void
    {
        $this->withWriteToken()
            ->postJson(route('api.v1.items.store', $this->truck), [
                'category' => 'Ranges',
                'brand' => 'Amana',
                'unit_label' => 'PCMH-002-999',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['receiving_condition', 'model_number', 'serial_number', 'unit_label']);

        $this->assertSame(0, $this->truck->appliances()->count());
    }

    public function test_editing_one_field_keeps_the_rest_and_ignores_existing_gaps(): void
    {
        $model = CatalogModel::query()->create(['model_number' => 'TKUM1025', 'category_id' => $this->chairs->id, 'msrp' => 289.99, 'status' => 1]);
        $chair = $this->item([
            'category_id' => $this->chairs->id,
            'model_id' => $model->id,
            'subcategory' => 'Office Chairs',
            'product_name' => 'Office Chair',
            'msrp' => 289.99,
            'brand' => null,
            'receiving_condition' => null,
            'status' => 'Ready',
            'location' => 'Bay 2',
        ]);

        $response = $this->withWriteToken()
            ->patchJson(route('api.v1.items.update', $chair), ['product_name' => 'Ergonomic Office Chair']);

        $response->assertOk();
        $response->assertJsonPath('data.product_name', 'Ergonomic Office Chair');
        $response->assertJsonPath('data.subcategory', 'Office Chairs');
        $response->assertJsonPath('data.model.id', $model->id);
        $response->assertJsonPath('data.brand', null);
        $response->assertJsonPath('data.receiving_condition', null);
        $response->assertJsonPath('data.status', 'Ready');
        $response->assertJsonPath('data.location', 'Bay 2');

        $this->assertTrue(UserAction::query()->where('action_type', 'update_appliance')->sole()->viaApi());
    }

    public function test_fields_that_are_sent_are_validated_and_misdirected_fields_are_refused(): void
    {
        $range = $this->item([
            'category_id' => $this->ranges->id,
            'model_id' => CatalogModel::query()->create(['model_number' => 'ACR1', 'status' => 1])->id,
            'serial_number' => 'SER1',
            'brand' => 'Amana',
            'receiving_condition' => 'A-Grade',
        ]);

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.update', $range), [
                'receiving_condition' => 'Great',
                'brand' => '',
                'status' => 'Ready',
                'truck_id' => $this->truck->id + 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['receiving_condition', 'brand', 'status', 'truck_id']);

        $this->withWriteToken()
            ->patchJson(route('api.v1.items.update', $range), ['category' => 'Chairs'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.category.0', 'An item cannot move between appliances and furniture.');

        $this->assertSame('Amana', $range->fresh()->brand);
    }

    public function test_furniture_quick_actions_work_by_count(): void
    {
        $model = CatalogModel::query()->create(['model_number' => 'TKUM1025', 'category_id' => $this->chairs->id, 'status' => 1]);
        $older = $this->item(['category_id' => $this->chairs->id, 'model_id' => $model->id, 'status' => 'Testing', 'created_at' => now()->subDays(2)]);
        $newer = $this->item(['category_id' => $this->chairs->id, 'model_id' => $model->id, 'status' => 'Testing']);

        $response = $this->withWriteToken()
            ->postJson(route('api.v1.models.furniture-actions', $model), [
                'action' => 'status',
                'status' => 'Ready',
                'count' => 1,
            ]);

        $response->assertOk();
        $response->assertJsonPath('action', 'status');
        $response->assertJsonPath('count', 1);
        $response->assertJsonPath('data.0.id', $older->id);
        $this->assertSame('Ready', $older->fresh()->status);
        $this->assertSame('Testing', $newer->fresh()->status);
        $this->assertTrue(UserAction::query()->where('action_type', 'furniture_quick_action')->sole()->viaApi());

        $this->withWriteToken()
            ->postJson(route('api.v1.models.furniture-actions', $model), ['action' => 'sell', 'count' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sold_price');
    }

    public function test_the_admin_shows_which_changes_came_through_the_api(): void
    {
        UserAction::log('add_truck', null, null, $this->user);

        $item = $this->item(['status' => 'Testing']);
        $this->withWriteToken('Claude laptop')
            ->patchJson(route('api.v1.items.status.update', $item), ['status' => 'Ready'])
            ->assertOk();

        $this->actingAs($this->user)->get(route('admin.inventory.show', $item))
            ->assertOk()
            ->assertSee('via API')
            ->assertSee('Made through the API with the token “Claude laptop”', false);

        $this->actingAs($this->user)->get(route('admin.user-actions.index', ['source' => 'api']))
            ->assertOk()
            ->assertSee('ready_unit')
            ->assertDontSee('add_truck');

        $this->actingAs($this->user)->get(route('admin.user-actions.index', ['source' => 'admin']))
            ->assertOk()
            ->assertSee('add_truck')
            ->assertDontSee('ready_unit');
    }
}
