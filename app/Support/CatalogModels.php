<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Model as CatalogModel;
use App\Models\User;
use App\Models\UserAction;

/**
 * Creating catalog models and keeping the brand list in step, shared by the admin pages and the API.
 */
class CatalogModels
{
    /**
     * Create a model from validated StoreModelRequest fields (model_number, product_name, brand, category_id, msrp).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $user): CatalogModel
    {
        $attributes['msrp'] = number_format((float) ($attributes['msrp'] ?? 0), 2, '.', '');
        $attributes['status'] = 1;
        $attributes['created_by'] = $user->id;
        $attributes['updated_by'] = $user->id;

        $this->syncBrand($attributes['brand'] ?? null, $user);

        $model = CatalogModel::create($attributes);

        UserAction::log('add_model', null, [
            'model_id' => $model->id,
            'model_number' => $model->model_number,
            'category' => $model->category_id,
        ], $user);

        return $model;
    }

    /**
     * Add a brand to the brand list the first time it's used.
     */
    public function syncBrand(?string $brand, User $user): void
    {
        $brand = trim((string) $brand);

        if ($brand === '') {
            return;
        }

        Brand::firstOrCreate(
            ['name' => $brand],
            [
                'status' => 1,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]
        );
    }
}
