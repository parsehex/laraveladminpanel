<?php

namespace App\Http\Resources\V1;

use App\Models\Model as CatalogModel;
use Illuminate\Http\Request;

/**
 * A product model in the catalog (Model # shared by many inventory units).
 *
 * @mixin CatalogModel
 */
class CatalogModelResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'model_number' => $this->model_number,
            'product_name' => $this->product_name,
            'brand' => $this->brand,
            'msrp' => $this->money($this->msrp),
            'variations' => $this->variations ?? [],
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'type' => $this->category->type?->value,
            ]),
            'parts_count' => $this->whenCounted('parts'),
            'parts' => $this->whenLoaded('parts', fn () => $this->parts->map(fn ($part) => [
                'id' => $part->id,
                'part_number' => $part->part_number,
                'product_name' => $part->product_name,
                'variation' => $part->pivot?->variation,
            ])->values()),
            'url' => route('admin.models.show', $this->id),
            'created_at' => $this->timestamp($this->created_at),
            'updated_at' => $this->timestamp($this->updated_at),
        ];
    }
}
