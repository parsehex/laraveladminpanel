<?php

namespace App\Support;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\Model as CatalogModel;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\User;
use App\Models\UserAction;

/**
 * Adding and editing items on a truck, shared by the truck page form and the API.
 *
 * Both take the item form's validated fields: category (name), item_type, subcategory, model_number,
 * serial_number, brand, product_name, msrp, receiving_condition, fuel_type, original_order_number,
 * return_reason and return_problems. The model is matched (or created) from model number + MSRP, the
 * category is created when missing, and the truck's per-unit cost is recalculated afterwards.
 */
class TruckItems
{
    public function __construct(private CatalogModels $catalogModels) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(Truck $truck, array $input, User $user): TruckAppliance
    {
        $data = $this->attributes($truck, $input, $user);

        $this->catalogModels->syncBrand($data['brand'] ?? null, $user);

        $item = $truck->appliances()->create([
            ...$data,
            'unit_label' => TruckUnitLabels::nextLabels($truck, 1)[0],
            'quantity' => 1,
            'price' => 0,
            'photos' => [],
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $item->syncFurnitureDetails();
        TruckPricing::recalculate($truck);

        UserAction::log('create_appliance', $item->id, $data, $user);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(TruckAppliance $item, array $input, User $user): TruckAppliance
    {
        $truck = $item->truck;

        $data = $this->attributes($truck, $input, $user, $item);
        $data['price'] = 0;
        $data['updated_by'] = $user->id;

        $this->catalogModels->syncBrand($data['brand'] ?? null, $user);

        $item->update($data);
        $item->syncFurnitureDetails();
        TruckPricing::recalculate($truck);

        UserAction::log('update_appliance', $item->id, $data, $user);

        return $item;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function attributes(Truck $truck, array $input, User $user, ?TruckAppliance $existing = null): array
    {
        $categoryName = trim((string) ($input['category'] ?? ''));
        $modelNumber = $this->normalizeIdentifier((string) ($input['model_number'] ?? ''));
        $brand = trim((string) ($input['brand'] ?? ''));
        $productName = trim((string) ($input['product_name'] ?? ''));
        $msrp = (float) ($input['msrp'] ?? 0);

        $category = Category::query()->where('name', $categoryName)->first();

        if (! $category) {
            abort_unless($user->can('category.create'), 403, __('The category “:category” doesn’t exist, and you don’t have permission to create categories.', [
                'category' => $categoryName,
            ]));

            $category = Category::create([
                'name' => $categoryName,
                'type' => ItemType::tryFrom((string) ($input['item_type'] ?? '')) ?? ItemType::Appliance,
                'status' => 1,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        }

        $isFurniture = $category->isFurniture();
        $model = match (true) {
            $modelNumber === '' => null,
            ! $isFurniture => $this->resolveModel($modelNumber, $msrp, $productName, $brand, $category->id, $user),
            default => $this->resolveFurnitureModel($modelNumber, $msrp, $productName, $brand, $category->id, $user, $existing),
        };

        $fuelType = ! $isFurniture && in_array($categoryName, ['Ranges', 'Dryers'], true)
            ? trim((string) ($input['fuel_type'] ?? 'N/A'))
            : 'N/A';

        $serialNumber = trim((string) ($input['serial_number'] ?? ''));

        return [
            'truck_id' => $truck->id,
            'category_id' => $category->id,
            'subcategory' => trim((string) ($input['subcategory'] ?? '')) ?: null,
            'model_id' => $model?->id,
            'serial_number' => $serialNumber === '' ? null : $this->normalizeIdentifier($serialNumber),
            'brand' => $brand !== '' ? $brand : null,
            'product_name' => $productName ?: null,
            'msrp' => $msrp,
            'receiving_condition' => $input['receiving_condition'] ?? null,
            'fuel_type' => $fuelType ?: 'N/A',
            'original_order_number' => trim((string) ($input['original_order_number'] ?? '')) ?: null,
            'return_reason' => trim((string) ($input['return_reason'] ?? '')) ?: null,
            'return_problems' => trim((string) ($input['return_problems'] ?? '')) ?: null,
        ];
    }

    /**
     * Furniture keeps its current model when the number is unchanged, so editing the MSRP doesn't split it
     * from its group. Otherwise it reuses a furniture model with that number (same MSRP first), or creates one.
     */
    private function resolveFurnitureModel(string $modelNumber, float $msrp, ?string $productName, ?string $brand, int $categoryId, User $user, ?TruckAppliance $existing): CatalogModel
    {
        if ($existing?->model?->model_number === $modelNumber) {
            return $existing->model;
        }

        $furnitureModels = CatalogModel::query()
            ->where('model_number', $modelNumber)
            ->whereHas('category', fn ($category) => $category->where('type', ItemType::Furniture))
            ->orderBy('id')
            ->get();

        $match = $furnitureModels->first(fn (CatalogModel $model) => abs((float) $model->msrp - $msrp) < 0.005)
            ?? $furnitureModels->first();

        return $match ?? $this->resolveModel($modelNumber, $msrp, $productName, $brand, $categoryId, $user);
    }

    private function resolveModel(string $modelNumber, float $msrp, ?string $productName, ?string $brand, ?int $categoryId, User $user): CatalogModel
    {
        $model = CatalogModel::query()
            ->where('model_number', $modelNumber)
            ->get()
            ->first(fn (CatalogModel $model) => abs((float) $model->msrp - $msrp) < 0.005);

        if ($model) {
            $updates = ['updated_by' => $user->id];

            if (! $model->product_name && $productName) {
                $updates['product_name'] = $productName;
            }

            if (! $model->brand && $brand) {
                $updates['brand'] = $brand;
            }

            if (! $model->category_id && $categoryId) {
                $updates['category_id'] = $categoryId;
            }

            if (count($updates) > 1) {
                $model->update($updates);
            }

            return $model;
        }

        $model = CatalogModel::query()->create([
            'model_number' => $modelNumber,
            'product_name' => $productName ?: null,
            'brand' => $brand ?: null,
            'category_id' => $categoryId,
            'msrp' => number_format($msrp, 2, '.', ''),
            'status' => 1,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        UserAction::log('add_model', null, [
            'model_id' => $model->id,
            'model_number' => $modelNumber,
            'category_id' => $categoryId,
            'from_truck' => true,
        ], $user);

        return $model;
    }

    public function normalizeIdentifier(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9-]/', '', strtoupper(trim($value))) ?? '');
    }
}
