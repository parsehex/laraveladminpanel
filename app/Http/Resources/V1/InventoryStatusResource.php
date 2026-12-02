<?php

namespace App\Http\Resources\V1;

use App\Models\InventoryStatus;
use Illuminate\Http\Request;

/**
 * @mixin InventoryStatus
 */
class InventoryStatusResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
            'auto_location' => $this->auto_location,
            'is_system' => $this->is_system,
            'archived' => $this->archived_at !== null,
            'sort_order' => $this->sort_order,
            'item_count' => (int) ($this->resource->getAttribute('item_count') ?? 0),
        ];
    }
}
