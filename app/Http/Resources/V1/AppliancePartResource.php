<?php

namespace App\Http\Resources\V1;

use App\Models\AppliancePart;
use Illuminate\Http\Request;

/**
 * A part installed on (or ordered for) a specific inventory item.
 *
 * @mixin AppliancePart
 */
class AppliancePartResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'part_id' => $this->part_id,
            'part_number' => $this->part_number,
            'description' => $this->description,
            'cost' => $this->money($this->cost),
            'source' => $this->source,
            'added_by' => $this->whenLoaded('user', fn () => $this->user?->name),
            'created_at' => $this->timestamp($this->created_at),
        ];
    }
}
