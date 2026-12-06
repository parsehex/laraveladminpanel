<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use Database\Seeders\InventoryStatusSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TruckApplianceImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_user_can_import_appliances_from_csv(): void
    {
        [$user, $truck] = $this->adminAndTruck('Test Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
Unit 2,Dryer,Electric Dryer,Whirlpool,WED4815EW1,Electric Dryer,1,150.00,MX7654321,B-Grade,349.00,Electric,Ready,0.00
CSV;

        $this->importAndConfirm($user, $truck, $csv)
            ->assertRedirect(route('admin.trucks.show', $truck))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('truck_appliances', 2);
        $this->assertDatabaseHas('truck_appliances', [
            'truck_id' => $truck->id,
            'serial_number' => 'CX1234567',
            'status' => 'Testing',
            'msrp' => 399.00,
        ]);
        $this->assertDatabaseHas('truck_appliances', [
            'truck_id' => $truck->id,
            'serial_number' => 'MX7654321',
            'status' => 'Ready',
        ]);
    }

    public function test_upload_redirects_to_review_without_writing_appliances(): void
    {
        [$user, $truck] = $this->adminAndTruck('Preview Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ])->assertRedirect(route('admin.trucks.appliances.import.review', $truck));

        $this->assertDatabaseCount('truck_appliances', 0);

        $this->actingAs($user)
            ->get(route('admin.trucks.appliances.import.review', $truck))
            ->assertOk()
            ->assertSee('Will create')
            ->assertSee('Unit 1')
            ->assertSee('CX1234567')
            ->assertSee('Confirm import');
    }

    public function test_review_asks_for_a_type_on_each_new_category(): void
    {
        [$user, $truck] = $this->adminAndTruck('Category Type Truck');

        Category::query()->create([
            'name' => 'Washer',
            'status' => 1,
            'type' => ItemType::Appliance,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
Unit 2,Sofa,Sectional,Ashley,A123,Sectional Sofa,1,200.00,SF100,A-Grade,499.00,Electric,Ready,0.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ]);

        $this->actingAs($user)
            ->get(route('admin.trucks.appliances.import.review', $truck))
            ->assertOk()
            ->assertSee('Choose a type for each new category.')
            ->assertSee('aria-label="Type for Sofa"', false)
            ->assertSee('Furniture')
            ->assertDontSee('aria-label="Type for Washer"', false);
    }

    public function test_confirm_creates_new_categories_with_the_chosen_type(): void
    {
        [$user, $truck] = $this->adminAndTruck('Typed Categories Truck');

        Category::query()->create([
            'name' => 'Washer',
            'status' => 1,
            'type' => ItemType::Appliance,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
Unit 2,Sofa,Sectional,Ashley,A123,Sectional Sofa,1,200.00,SF100,A-Grade,499.00,Electric,Ready,0.00
Unit 3,Dryer,Electric Dryer,Whirlpool,WED4815EW1,Electric Dryer,1,150.00,MX7654321,B-Grade,349.00,Electric,Ready,0.00
Unit 4,Chair,Dining,IKEA,C100,Dining Chair,1,40.00,CH100,A-Grade,99.00,Electric,Ready,0.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ]);

        $this->actingAs($user)
            ->post(route('admin.trucks.appliances.import.confirm', $truck), [
                'new_categories' => [
                    ['name' => 'Sofa', 'type' => ItemType::Furniture->value],
                    ['name' => 'Dryer', 'type' => ItemType::Appliance->value],
                    ['name' => 'Washer', 'type' => ItemType::Furniture->value],
                ],
            ])
            ->assertRedirect(route('admin.trucks.show', $truck));

        $this->assertDatabaseHas('categories', [
            'name' => 'Sofa',
            'type' => ItemType::Furniture->value,
        ]);
        $this->assertDatabaseHas('categories', [
            'name' => 'Dryer',
            'type' => ItemType::Appliance->value,
        ]);
        $this->assertDatabaseHas('categories', [
            'name' => 'Washer',
            'type' => ItemType::Appliance->value,
        ]);
        $this->assertDatabaseHas('categories', [
            'name' => 'Chair',
            'type' => ItemType::Appliance->value,
        ]);
    }

    public function test_confirm_rejects_an_invalid_category_type(): void
    {
        [$user, $truck] = $this->adminAndTruck('Invalid Type Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Sofa,Sectional,Ashley,A123,Sectional Sofa,1,200.00,SF100,A-Grade,499.00,Electric,Ready,0.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ]);

        $this->actingAs($user)
            ->from(route('admin.trucks.appliances.import.review', $truck))
            ->post(route('admin.trucks.appliances.import.confirm', $truck), [
                'new_categories' => [
                    ['name' => 'Sofa', 'type' => 'vehicle'],
                ],
            ])
            ->assertRedirect(route('admin.trucks.appliances.import.review', $truck))
            ->assertSessionHasErrors([
                'new_categories.0.type' => 'Choose Appliance or Furniture for each new category.',
            ]);

        $this->assertDatabaseMissing('categories', ['name' => 'Sofa']);
        $this->assertDatabaseCount('truck_appliances', 0);
    }

    public function test_review_shows_updates_and_errors(): void
    {
        [$user, $truck] = $this->adminAndTruck('Diff Truck');

        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'unit_label' => 'Unit 1',
            'serial_number' => 'CX1234567',
            'msrp' => 100,
            'price' => 10,
            'quantity' => 1,
            'status' => 'Triage',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
Unit 2,Dryer,Electric Dryer,Whirlpool,WED4815EW1,Electric Dryer,1,150.00,MX7654321,Bad-Grade,349.00,Electric,Ready,0.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ])->assertRedirect(route('admin.trucks.appliances.import.review', $truck));

        $this->actingAs($user)
            ->get(route('admin.trucks.appliances.import.review', $truck))
            ->assertOk()
            ->assertSee('Will update')
            ->assertSee('Will skip / errors')
            ->assertSee('Status:')
            ->assertSee('Triage')
            ->assertSee('Testing')
            ->assertSee('cursor-not-allowed')
            ->assertDontSee('action="'.route('admin.trucks.appliances.import.confirm', $truck).'"', false);

        $this->assertDatabaseCount('truck_appliances', 1);
        $this->assertDatabaseHas('truck_appliances', [
            'serial_number' => 'CX1234567',
            'status' => 'Triage',
            'msrp' => 100,
        ]);
    }

    public function test_confirm_is_rejected_when_preview_has_errors(): void
    {
        [$user, $truck] = $this->adminAndTruck('Blocked Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,Bad-Grade,399.00,Electric,Testing,15.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ])->assertRedirect(route('admin.trucks.appliances.import.review', $truck));

        $this->actingAs($user)
            ->post(route('admin.trucks.appliances.import.confirm', $truck))
            ->assertRedirect(route('admin.trucks.appliances.import.review', $truck))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('truck_appliances', 0);
    }

    public function test_cancel_discards_staged_import_without_writing(): void
    {
        Storage::fake('local');
        [$user, $truck] = $this->adminAndTruck('Cancel Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
CSV;

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ])->assertRedirect(route('admin.trucks.appliances.import.review', $truck));

        $staged = session('appliance_csv_import');
        $this->assertIsArray($staged);
        Storage::disk('local')->assertExists($staged['path']);

        $this->actingAs($user)
            ->post(route('admin.trucks.appliances.import.cancel', $truck))
            ->assertRedirect(route('admin.trucks.show', $truck));

        $this->assertNull(session('appliance_csv_import'));
        Storage::disk('local')->assertMissing($staged['path']);
        $this->assertDatabaseCount('truck_appliances', 0);
    }

    public function test_import_updates_existing_appliance_when_serial_number_matches(): void
    {
        [$user, $truck] = $this->adminAndTruck('Update Truck');

        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'serial_number' => 'CX1234567',
            'msrp' => 100,
            'price' => 10,
            'quantity' => 1,
            'status' => 'Triage',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,CX1234567,A-Grade,399.00,Electric,Testing,15.00
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $this->assertDatabaseCount('truck_appliances', 1);
        $this->assertDatabaseHas('truck_appliances', [
            'truck_id' => $truck->id,
            'serial_number' => 'CX1234567',
            'status' => 'Testing',
            'msrp' => 399.00,
        ]);
    }

    public function test_import_ignores_our_cost_and_re_prices_the_truck_with_its_cost_method(): void
    {
        [$user, $truck] = $this->adminAndTruck('Spread Truck');

        $existing = TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'serial_number' => 'KEEP-1',
            'msrp' => 100,
            'price' => 500,
            'quantity' => 1,
            'status' => 'Triage',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,999.00,NEW-1,A-Grade,400.00,Electric,Testing,
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $this->assertSame('100.00', $existing->fresh()->price);
        $this->assertSame('400.00', TruckAppliance::query()->where('serial_number', 'NEW-1')->value('price'));
    }

    public function test_import_can_set_sold_info_on_appliances(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $user = User::factory()->admin()->active()->create(['name' => 'Importer User']);
        $user->syncRoles(['admin']);
        $truck = $this->truckFor($user, 'Sold Truck');

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost,Sold Price,Sold By,Sold Date
Unit 1,Washer,Top Load,Whirlpool,WTW5000DW1,Top Load Washer,1,175.00,SOLD1234,A-Grade,399.00,Electric,Sold,15.00,275.00,Ben Smith,2026-08-15 14:30
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $appliance = TruckAppliance::query()->where('serial_number', 'SOLD1234')->first();

        $this->assertNotNull($appliance);
        $this->assertSame('Sold', $appliance->status);
        $this->assertSame('275.00', $appliance->sold_price);
        $this->assertSame('Ben Smith', $appliance->sold_by);
        $this->assertSame('2026-08-15 14:30', $appliance->sold_at?->format('Y-m-d H:i'));
        $this->assertSame('Sold', $appliance->location);
    }

    public function test_import_keeps_an_unsold_status_when_sold_price_is_zero(): void
    {
        [$user, $truck] = $this->adminAndTruck('Unsold Truck');

        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'unit_label' => 'SD-001-005',
            'serial_number' => '2280761206',
            'msrp' => 799,
            'price' => 228.99,
            'quantity' => 1,
            'status' => 'Scrap',
            'sold_price' => 0,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost,Sold Price,Sold By,Sold Date
SD-001-005,Dishwasher,Tall Tub,Beko,DUT36522X,Tall Tub Dishwasher,1,228.99,2280761206,A-Grade,799.00,N/A,Scrap,0.00,0.00,,
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $this->assertDatabaseCount('truck_appliances', 1);

        $appliance = TruckAppliance::query()->where('unit_label', 'SD-001-005')->first();
        $this->assertNotNull($appliance);
        $this->assertSame('Scrap', $appliance->status);
        $this->assertNull($appliance->sold_price);
        $this->assertNull($appliance->sold_by);
    }

    public function test_import_matches_unit_label_before_a_shared_serial(): void
    {
        [$user, $truck] = $this->adminAndTruck('Shared Serial Truck');

        foreach (['SD-001-058' => 429, 'SD-001-060' => 379] as $label => $msrp) {
            TruckAppliance::query()->create([
                'truck_id' => $truck->id,
                'unit_label' => $label,
                'serial_number' => 'EZ59E1Z',
                'msrp' => $msrp,
                'price' => 100,
                'quantity' => 1,
                'status' => 'Sold',
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        }

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost,Sold Price,Sold By,Sold Date
SD-001-058,Refrigerators,Top Freezer,Vissani,MDTF10WHES4,White Top Freezer,1,122.95,EZ59E1Z,A-Grade,429.00,N/A,Sold,0.00,165.00,Ben,2026-01-02 10:00
SD-001-060,Refrigerators,Top Freezer,Vissani,MDTF10BKES4,Black Top Freezer,1,108.62,EZ59E1Z,A-Grade,379.00,N/A,Sold,0.00,200.00,Ben,2026-01-03 10:00
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $this->assertDatabaseCount('truck_appliances', 2);
        $this->assertSame('429.00', TruckAppliance::query()->where('unit_label', 'SD-001-058')->value('msrp'));
        $this->assertSame('379.00', TruckAppliance::query()->where('unit_label', 'SD-001-060')->value('msrp'));
    }

    public function test_import_keeps_the_stored_serial_when_the_csv_value_is_damaged(): void
    {
        [$user, $truck] = $this->adminAndTruck('Serial Truck');

        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'unit_label' => 'SD-001-008',
            'serial_number' => '7620409580228002630101',
            'msrp' => 799,
            'price' => 200,
            'quantity' => 1,
            'status' => 'Sold',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'unit_label' => 'SD-001-065',
            'serial_number' => '0420174',
            'msrp' => 379,
            'price' => 100,
            'quantity' => 1,
            'status' => 'Sold',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        TruckAppliance::query()->create([
            'truck_id' => $truck->id,
            'unit_label' => 'SD-001-001',
            'serial_number' => '4C52410393  ',
            'msrp' => 1249,
            'price' => 300,
            'quantity' => 1,
            'status' => 'Sold',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $csv = <<<'CSV'
Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost
SD-001-008,Dishwasher,Tall Tub,Beko,DDT38532XIH,Tall Tub Dishwasher,1,228.99,762E21,A-Grade,799.00,N/A,Sold,0.00
SD-001-065,Refrigerators,Top Freezer,Vissani,MDTF10BKES4,Top Freezer,1,108.62,420174,A-Grade,379.00,N/A,Sold,0.00
SD-001-001,Washers,Front Load,Electrolux,ELFW7637AW2,Front Load Washer,1,357.97,4C52410393,A-Grade,1249.00,N/A,Sold,0.00
CSV;

        $this->importAndConfirm($user, $truck, $csv)->assertRedirect();

        $this->assertDatabaseCount('truck_appliances', 3);
        $this->assertSame('7620409580228002630101', TruckAppliance::query()->where('unit_label', 'SD-001-008')->value('serial_number'));
        $this->assertSame('0420174', TruckAppliance::query()->where('unit_label', 'SD-001-065')->value('serial_number'));
        $this->assertSame('4C52410393', TruckAppliance::query()->where('unit_label', 'SD-001-001')->value('serial_number'));
    }

    public function test_user_without_permission_cannot_import_appliances(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->active()->create(['role' => 'user']);
        $user->syncRoles(['user']);

        $truck = Truck::query()->create([
            'name' => 'Locked Truck',
            'units_on_truck' => 1,
            'cost_of_truck' => 500,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $file = UploadedFile::fake()->createWithContent('appliances.csv', "Unit Label,Category,Sub Category,Brand,Model #,Product Name,Quantity,Our Cost,Serial #,Receiving Condition,MSRP,Fuel Type,Status,Total Parts Cost\n");

        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => $file,
        ])->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Truck}
     */
    private function adminAndTruck(string $name): array
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(InventoryStatusSeeder::class);

        $user = User::factory()->admin()->active()->create();
        $user->syncRoles(['admin']);

        return [$user, $this->truckFor($user, $name)];
    }

    private function importAndConfirm(User $user, Truck $truck, string $csv): TestResponse
    {
        $this->actingAs($user)->post(route('admin.trucks.appliances.import', $truck), [
            'csv_file' => UploadedFile::fake()->createWithContent('appliances.csv', $csv),
        ])->assertRedirect(route('admin.trucks.appliances.import.review', $truck));

        $this->actingAs($user)
            ->get(route('admin.trucks.appliances.import.review', $truck))
            ->assertOk();

        return $this->actingAs($user)->post(route('admin.trucks.appliances.import.confirm', $truck));
    }

    private function truckFor(User $user, string $name): Truck
    {
        return Truck::query()->create([
            'name' => $name,
            'units_on_truck' => 1,
            'cost_of_truck' => 500,
            'shipping_cost' => 0,
            'arrival_date' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }
}
