<?php

namespace Tests\Feature;

use App\Models\Truck;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TruckAddAppliancePanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_appliance_form_starts_collapsed_and_restores_its_saved_state_before_paint(): void
    {
        $admin = $this->admin();
        $truck = $this->createTruck($admin);

        $response = $this->actingAs($admin)->get(route('admin.trucks.show', $truck));

        $response->assertSee('Add New Appliance to Truck');
        $response->assertSee('html:not(.truck-add-appliance-open) #add-appliance-form', false);
        $response->assertSee("if (false || localStorage.getItem('truckAddApplianceOpen') === '1')", false);
        $response->assertSee('<form id="add-appliance-form"', false);
    }

    public function test_add_appliance_form_opens_after_a_rejected_submit(): void
    {
        $admin = $this->admin();
        $truck = $this->createTruck($admin);

        $response = $this->actingAs($admin)
            ->from(route('admin.trucks.show', $truck))
            ->followingRedirects()
            ->post(route('admin.trucks.appliances.store', $truck), [
                '_form' => 'create-appliance',
                'truck_id' => $truck->id,
            ]);

        $response->assertSee('The category field is required.');
        $response->assertSee("if (true || localStorage.getItem('truckAddApplianceOpen') === '1')", false);
    }

    private function admin(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->admin()->active()->create();
        $user->syncRoles(['admin']);

        return $user;
    }

    private function createTruck(User $user): Truck
    {
        return Truck::query()->create([
            'name' => 'Panel Truck',
            'units_on_truck' => 0,
            'cost_of_truck' => 0,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }
}
