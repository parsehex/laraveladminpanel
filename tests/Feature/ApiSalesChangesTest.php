<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\CustomSale;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use App\Models\UserAction;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiSalesChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Truck $truck;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $this->user = User::factory()->active()->create(['role' => 'admin', 'name' => 'Lauren']);
        $this->user->syncRoles(['admin']);

        $this->withToken($this->user->createToken('Claude laptop', ['read', 'write'])->plainTextToken);

        $this->truck = Truck::query()->create([
            'name' => 'Alpha',
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    private function item(array $attributes = []): TruckAppliance
    {
        return TruckAppliance::query()->create([
            'truck_id' => $this->truck->id,
            'quantity' => 1,
            'price' => 100,
            ...$attributes,
        ]);
    }

    public function test_selling_an_item_matches_sales_tracking_and_counts_as_a_sale(): void
    {
        $item = $this->item(['status' => 'Show Room', 'location' => 'Showroom']);

        $response = $this->postJson(route('api.v1.items.sell', $item), ['sold_price' => 350]);

        $response->assertOk();
        $response->assertJsonPath('data.status', 'Sold');
        $response->assertJsonPath('data.sold_price', 350);
        $response->assertJsonPath('data.sold_by', 'Lauren');
        $response->assertJsonPath('data.location', 'Sold');
        $response->assertJsonPath('data.status_history.0.via', 'api');

        $action = UserAction::query()->where('action_type', 'mark_sold')->sole();
        $this->assertTrue($action->viaApi());
        $this->assertSame(['price' => 350], $action->extra);

        $this->postJson(route('api.v1.items.sell', $item), ['sold_price' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('item');
    }

    public function test_sale_details_can_be_corrected_only_on_sold_items(): void
    {
        $unsold = $this->item(['status' => 'Ready']);
        $sold = $this->item(['status' => 'Sold', 'sold_price' => 300, 'sold_by' => 'Ben', 'sold_at' => '2026-11-20 10:00:00']);

        $this->patchJson(route('api.v1.items.sale.update', $unsold), ['sold_price' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('item');

        $this->patchJson(route('api.v1.items.sale.update', $sold), ['sold_price' => 275, 'sold_at' => '2026-11-21'])
            ->assertOk()
            ->assertJsonPath('data.sold_price', 275)
            ->assertJsonPath('data.sold_by', 'Ben');

        $this->assertSame('2026-11-21', $sold->fresh()->sold_at->toDateString());
        $this->assertTrue(UserAction::query()->where('action_type', 'update_sold_price')->sole()->viaApi());
    }

    public function test_custom_sales_can_be_recorded(): void
    {
        $this->postJson(route('api.v1.custom-sales.store'), [
            'model_number' => 'HD1409',
            'serial_number' => 'SN-55',
            'sold_price' => 200,
            'estimated_cost' => 80,
        ])
            ->assertCreated()
            ->assertJsonPath('data.model_number', 'HD1409')
            ->assertJsonPath('data.sold_by', 'Lauren')
            ->assertJsonPath('data.profit', 120);

        $this->assertSame(1, CustomSale::query()->count());

        $this->postJson(route('api.v1.custom-sales.store'), ['model_number' => 'X'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_number', 'sold_price', 'estimated_cost']);
    }

    public function test_models_can_be_added_once_per_number_and_msrp(): void
    {
        $ranges = Category::query()->create(['name' => 'Ranges', 'type' => ItemType::Appliance, 'status' => 1]);
        $payload = [
            'model_number' => 'WFC315S0JW0',
            'item_type' => 'appliance',
            'category_id' => $ranges->id,
            'brand' => 'Whirlpool',
            'msrp' => 699,
        ];

        $this->postJson(route('api.v1.models.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.model_number', 'WFC315S0JW0')
            ->assertJsonPath('data.category.name', 'Ranges');

        $this->assertTrue(UserAction::query()->where('action_type', 'add_model')->sole()->viaApi());

        $this->postJson(route('api.v1.models.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('model_number');
    }

    public function test_writes_need_the_matching_admin_permission(): void
    {
        $technician = User::factory()->active()->create(['role' => 'technician']);
        $technician->syncRoles(['technician']);
        $item = $this->item(['status' => 'Ready']);

        $this->withToken($technician->createToken('Claude', ['read', 'write'])->plainTextToken);
        $this->app['auth']->forgetGuards();

        $this->postJson(route('api.v1.items.sell', $item), ['sold_price' => 10])->assertForbidden();
        $this->postJson(route('api.v1.models.store'), [])->assertForbidden();
        $this->assertSame('Ready', $item->fresh()->status);
    }
}
