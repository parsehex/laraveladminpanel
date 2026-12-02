<?php

namespace App\Http\Resources\V1;

use App\Models\Part;
use Illuminate\Http\Request;

/**
 * A part in the parts catalog.
 *
 * @mixin Part
 */
class PartResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'part_number' => $this->part_number,
            'product_name' => $this->product_name,
            'make' => $this->make,
            'item' => $this->item,
            'total_stock' => $this->total_stock,
            'retail_price' => $this->money($this->retail_price),
            'your_price' => $this->money($this->your_price),
            'cross_reference' => $this->cross_reference,
            'diagram_name' => $this->diagram_name,
            'image_url' => $this->image_url,
            'compatible_models' => $this->whenLoaded('models', fn () => $this->models->map(fn ($model) => [
                'id' => $model->id,
                'model_number' => $model->model_number,
            ])->unique('id')->values()),
            'created_at' => $this->timestamp($this->created_at),
            'updated_at' => $this->timestamp($this->updated_at),
        ];
    }
}
