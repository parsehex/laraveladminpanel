<?php

namespace App\Http\Resources\V1;

use App\Models\Category;
use Illuminate\Http\Request;

/**
 * @mixin Category
 */
class CategoryResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type?->value,
            'description' => $this->description,
            'active' => (int) $this->status === 1,
            'subcategories' => $this->whenLoaded('subcategories', fn () => $this->subcategories->map(fn ($subcategory) => [
                'id' => $subcategory->id,
                'name' => $subcategory->name,
                'active' => (int) $subcategory->status === 1,
            ])->values()),
        ];
    }
}
