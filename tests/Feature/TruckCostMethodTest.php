<?php

namespace Tests\Feature;

use App\Enums\TruckCostMethod;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use App\Models\UserAction;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TruckCostMethodTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_percent_prices_each_item_at_that_share_of_its_own_msrp(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $small = $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 250]);
        $large = $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->post(route('admin.trucks.cost-method', $truck), [
            'cost_method' => 'fixed_percent',
            'cost_percent' => '12.5',
        ]);

        $response->assertRedirect(route('admin.trucks.show', $truck));
        $response->assertSessionHas('success', 'Cost method saved and applied to this truck’s items.');

        $truck->refresh();
        $this->assertSame(TruckCostMethod::FixedPercent, $truck->cost_method);
        $this->assertSame('12.50', $truck->cost_percent);

        $this->assertSame('125.00', $small->fresh()->price);
        $this->assertSame('375.00', $large->fresh()->price);

        $action = UserAction::query()->where('action_type', 'set_cost_method')->sole();
        $this->assertSame($admin->id, $action->user_id);
        $this->assertSame(['truck_id' => $truck->id, 'cost_method' => 'fixed_percent', 'cost_percent' => '12.5'], $action->extra);
    }

    public function test_spread_splits_the_cost_of_truck_by_msrp_share_and_clears_the_percentage(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000, 'cost_method' => 'fixed_percent', 'cost_percent' => 10]);
        $small = $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 100]);
        $large = $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 300]);

        $response = $this->actingAs($admin)->post(route('admin.trucks.cost-method', $truck), [
            'cost_method' => 'spread',
            'cost_percent' => '10',
        ]);

        $response->assertRedirect(route('admin.trucks.show', $truck));

        $truck->refresh();
        $this->assertSame(TruckCostMethod::Spread, $truck->cost_method);
        $this->assertNull($truck->cost_percent);

        $this->assertSame('250.00', $small->fresh()->price);
        $this->assertSame('750.00', $large->fresh()->price);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
     */
    public static function invalidCostMethods(): array
    {
        return [
            'fixed percent without a percentage' => [['cost_method' => 'fixed_percent'], 'cost_percent', 'Enter the percentage of MSRP each item cost.'],
            'percentage over 100' => [['cost_method' => 'fixed_percent', 'cost_percent' => '100.01'], 'cost_percent', 'The cost percent field must not be greater than 100.'],
            'negative percentage' => [['cost_method' => 'fixed_percent', 'cost_percent' => '-1'], 'cost_percent', 'The cost percent field must be at least 0.'],
            'unknown method' => [['cost_method' => 'average'], 'cost_method', 'The selected cost method is invalid.'],
        ];
    }

    /**
     * @param  array<string, string>  $payload
     */
    #[DataProvider('invalidCostMethods')]
    public function test_rejects_an_invalid_cost_method_without_repricing(array $payload, string $field, string $message): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $item = $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 1000]);

        $response = $this->actingAs($admin)
            ->from(route('admin.trucks.show', $truck))
            ->post(route('admin.trucks.cost-method', $truck), $payload);

        $response->assertRedirect(route('admin.trucks.show', $truck));
        $response->assertSessionHasErrors([$field => $message]);

        $this->assertSame(TruckCostMethod::Spread, $truck->fresh()->cost_method);
        $this->assertSame('1000.00', $item->fresh()->price);
        $this->assertSame(0, UserAction::query()->where('action_type', 'set_cost_method')->count());
    }

    public function test_user_without_appliance_edit_cannot_change_the_cost_method(): void
    {
        $kitMaker = $this->userWithRole('kit_maker');
        $truck = $this->createTruck($kitMaker, ['cost_of_truck' => 1000]);
        $item = $this->createItem($truck, $kitMaker, ['msrp' => 1000, 'price' => 1000]);

        $response = $this->actingAs($kitMaker)->post(route('admin.trucks.cost-method', $truck), [
            'cost_method' => 'fixed_percent',
            'cost_percent' => '10',
        ]);

        $response->assertForbidden();
        $this->assertSame(TruckCostMethod::Spread, $truck->fresh()->cost_method);
        $this->assertSame('1000.00', $item->fresh()->price);
    }

    public function test_truck_page_shows_what_the_spread_works_out_to(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 250]);
        $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('Spread truck cost by MSRP (25.00% of MSRP)');
        $response->assertSee('$1,000.00 cost of truck ÷ $4,000.00 total MSRP (2 items)');
        $response->assertSee('<strong>25.00% of MSRP</strong>', false);
        $response->assertSee('Our Cost currently totals $1,000.00.');
        $response->assertDontSee('out of date');
        $response->assertSee('action="'.route('admin.trucks.cost-method', $truck).'"', false);
        $response->assertDontSee('Apply to ALL Trucks');
    }

    public function test_cost_method_panel_starts_collapsed_with_the_method_in_its_header(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 250]);
        $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('<span class="text-sm font-medium text-yellow-50">Spread truck cost · 25.00% of MSRP</span>', false);
        $response->assertSee('open: false', false);
        $response->assertSee('x-show="open" style="display: none;"', false);
        $response->assertDontSee('>Out of date</span>', false);
    }

    public function test_cost_method_panel_opens_after_a_rejected_apply(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);

        $response = $this->actingAs($admin)
            ->from(route('admin.trucks.show', $truck))
            ->followingRedirects()
            ->post(route('admin.trucks.cost-method', $truck), ['cost_method' => 'fixed_percent']);

        $response->assertSee('open: true', false);
        $response->assertSee('Enter the percentage of MSRP each item cost.');
    }

    public function test_truck_page_shows_an_even_split_when_no_item_has_an_msrp(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $this->createItem($truck, $admin, ['msrp' => 0, 'price' => 500]);
        $this->createItem($truck, $admin, ['msrp' => 0, 'price' => 500]);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('No item has an MSRP, so the $1,000.00 cost of truck is split evenly:');
        $response->assertSee('<strong>$500.00 per item</strong>', false);
        $response->assertDontSee('out of date');
    }

    public function test_truck_page_shows_a_fixed_percentage_next_to_the_spread_for_comparison(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000, 'cost_method' => 'fixed_percent', 'cost_percent' => 12.5]);
        $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 125]);
        $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 375]);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('<span class="text-sm font-medium text-yellow-50">Fixed 12.50% of MSRP</span>', false);
        $response->assertSee('For comparison, spreading the cost of truck works out to 25.00% of MSRP.');
        $response->assertSee('Our Cost currently totals $500.00.');
        $response->assertDontSee('out of date');
    }

    public function test_truck_page_warns_when_items_are_not_priced_by_the_saved_method(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 0]);
        $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 0]);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('>Out of date</span>', false);
        $response->assertSee('Our Cost currently totals $0.00.');
        $response->assertSee('out of date: the saved method (Spread truck cost) gives $1,000.00. Press Apply to re-price.');
    }

    public function test_adding_an_item_to_a_fixed_percent_truck_prices_it_at_that_percentage(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000, 'cost_method' => 'fixed_percent', 'cost_percent' => 20]);
        $existing = $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 200]);

        $response = $this->actingAs($admin)->post(route('admin.trucks.appliances.store', $truck), [
            'truck_id' => $truck->id,
            'category' => 'Washers',
            'model_number' => 'WTW5000DW1',
            'serial_number' => 'NEW-1',
            'brand' => 'Whirlpool',
            'msrp' => 500,
            'receiving_condition' => 'A-Grade',
        ]);

        $response->assertRedirect(route('admin.trucks.show', $truck));
        $this->assertSame('100.00', TruckAppliance::query()->where('serial_number', 'NEW-1')->value('price'));
        $this->assertSame('200.00', $existing->fresh()->price);
    }

    public function test_changing_the_cost_of_truck_re_spreads_it_across_the_items(): void
    {
        $admin = $this->userWithRole('admin');
        $truck = $this->createTruck($admin, ['cost_of_truck' => 1000]);
        $small = $this->createItem($truck, $admin, ['msrp' => 1000, 'price' => 250]);
        $large = $this->createItem($truck, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->put(route('admin.trucks.update', $truck), [
            'name' => 'Cost Truck',
            'units_on_truck' => 2,
            'cost_of_truck' => 2000,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $response->assertRedirect(route('admin.trucks.index'));
        $this->assertSame('500.00', $small->fresh()->price);
        $this->assertSame('1500.00', $large->fresh()->price);
    }

    public function test_moving_an_item_from_its_page_re_prices_both_trucks(): void
    {
        $admin = $this->userWithRole('admin');
        $source = $this->createTruck($admin, ['name' => 'Source', 'cost_of_truck' => 1000]);
        $destination = $this->createTruck($admin, ['name' => 'Destination', 'cost_method' => 'fixed_percent', 'cost_percent' => 10]);
        $staying = $this->createItem($source, $admin, ['msrp' => 1000, 'price' => 250]);
        $moving = $this->createItem($source, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->patch(route('admin.inventory.move-truck.update', $moving), [
            'truck_id' => $destination->id,
        ]);

        $response->assertRedirect(route('admin.inventory.show', $moving));
        $this->assertSame('1000.00', $staying->fresh()->price);
        $this->assertSame('300.00', $moving->fresh()->price);
    }

    public function test_moving_selected_items_re_prices_both_trucks(): void
    {
        $admin = $this->userWithRole('admin');
        $source = $this->createTruck($admin, ['name' => 'Source', 'cost_of_truck' => 1000]);
        $destination = $this->createTruck($admin, ['name' => 'Destination', 'cost_method' => 'fixed_percent', 'cost_percent' => 10]);
        $staying = $this->createItem($source, $admin, ['msrp' => 1000, 'price' => 250]);
        $moving = $this->createItem($source, $admin, ['msrp' => 3000, 'price' => 750]);

        $response = $this->actingAs($admin)->post(route('admin.trucks.appliances.move', $source), [
            'truck_id' => $destination->id,
            'appliance_ids' => [$moving->id],
        ]);

        $response->assertRedirect(route('admin.trucks.show', $source));
        $this->assertSame('1000.00', $staying->fresh()->price);
        $this->assertSame('300.00', $moving->fresh()->price);
    }

    private function userWithRole(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->state(['role' => $role])->active()->create();
        $user->syncRoles([$role]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createTruck(User $user, array $overrides = []): Truck
    {
        return Truck::query()->create([
            'name' => 'Cost Truck',
            'units_on_truck' => 2,
            'cost_of_truck' => 0,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createItem(Truck $truck, User $user, array $overrides = []): TruckAppliance
    {
        return TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'product_name' => 'Washer',
            'status' => 'Ready',
            'quantity' => 1,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            ...$overrides,
        ]);
    }
}
