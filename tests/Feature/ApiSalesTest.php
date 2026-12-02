<?php

namespace Tests\Feature;

use App\Models\CustomSale;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiSalesTest extends TestCase
{
    use RefreshDatabase;

    private Truck $truck;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $user = User::factory()->admin()->active()->create();
        $user->syncRoles(['admin']);
        Sanctum::actingAs($user, ['read']);

        $this->truck = Truck::query()->create([
            'name' => 'Alpha',
            'arrival_date' => '2026-10-01',
            'status' => 'active',
        ]);
    }

    private function soldItem(float $price, float $soldPrice, ?string $soldAt, ?string $updatedAt = null): TruckAppliance
    {
        $item = TruckAppliance::query()->create([
            'truck_id' => $this->truck->id,
            'quantity' => 1,
            'status' => 'Sold',
            'price' => $price,
            'sold_price' => $soldPrice,
            'sold_by' => 'Lauren',
            'sold_at' => $soldAt,
        ]);

        if ($updatedAt !== null) {
            TruckAppliance::query()->whereKey($item->id)->update(['updated_at' => $updatedAt]);
        }

        return $item;
    }

    public function test_sales_summary_covers_every_sale_in_the_range_not_just_the_page(): void
    {
        $this->soldItem(100, 300, '2026-11-03 10:00:00');
        $this->soldItem(50, 120, '2026-11-20 15:00:00');
        $legacy = $this->soldItem(10, 40, null, '2026-11-25 09:00:00');
        $this->soldItem(999, 999, '2026-10-31 23:00:00');
        TruckAppliance::query()->create(['truck_id' => $this->truck->id, 'status' => 'Ready', 'price' => 5, 'quantity' => 1]);

        $response = $this->getJson(route('api.v1.sales.index', [
            'sold_from' => '2026-11-01',
            'sold_to' => '2026-11-30',
            'per_page' => 1,
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $legacy->id);
        $response->assertJsonPath('meta.total', 3);
        $response->assertJsonPath('summary', [
            'sold_count' => 3,
            'sold_total' => 460,
            'cost_total' => 160,
            'profit' => 300,
        ]);
    }

    public function test_custom_sales_have_their_own_summary_and_date_filter(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00');
        CustomSale::query()->create(['model_number' => 'HD1409', 'serial_number' => 'S1', 'sold_price' => 200, 'estimated_price' => 80, 'sold_by' => 'Lauren']);
        Carbon::setTestNow('2026-09-10 12:00:00');
        CustomSale::query()->create(['model_number' => 'OLD', 'serial_number' => 'S2', 'sold_price' => 50, 'estimated_price' => 10, 'sold_by' => 'Lauren']);
        Carbon::setTestNow();

        $this->getJson(route('api.v1.custom-sales.index', ['sold_from' => '2026-11-01', 'sold_to' => '2026-11-30']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.model_number', 'HD1409')
            ->assertJsonPath('data.0.profit', 120)
            ->assertJsonPath('summary', [
                'sold_count' => 1,
                'sold_total' => 200,
                'cost_total' => 80,
                'profit' => 120,
            ]);
    }
}
