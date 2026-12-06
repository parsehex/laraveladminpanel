<?php

namespace App\Http\Resources\V1;

use App\Models\Truck;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\MissingValue;

/**
 * A truckload of inventory.
 *
 * Aggregates (item_count, status_counts, totals) are included when the controller selected them.
 *
 * @mixin Truck
 */
class TruckResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'arrival_date' => $this->arrival_date?->toDateString(),
            'units_on_truck' => $this->units_on_truck,
            'cost_of_truck' => $this->money($this->cost_of_truck),
            'shipping_cost' => $this->money($this->shipping_cost),
            'cost_method' => $this->cost_method->value,
            'cost_percent' => $this->cost_percent !== null ? $this->money($this->cost_percent) : null,
            'notes' => $this->notes,
            'item_count' => $this->loaded('item_count', fn ($value) => (int) $value),
            'status_counts' => $this->loaded('status_counts', fn ($value) => (object) ($value ?? [])),
            'total_msrp' => $this->loaded('total_msrp', fn ($value) => $this->money($value ?? 0)),
            'total_our_cost' => $this->loaded('total_our_cost', fn ($value) => $this->money($value ?? 0)),
            'revenue_to_date' => $this->loaded('revenue_to_date', fn ($value) => $this->money($value ?? 0)),
            'url' => route('admin.trucks.show', $this->id),
            'created_at' => $this->timestamp($this->created_at),
            'updated_at' => $this->timestamp($this->updated_at),
        ];
    }

    /**
     * Format an aggregate the query selected, or omit the key when it wasn't selected.
     */
    private function loaded(string $attribute, callable $format): mixed
    {
        if (! array_key_exists($attribute, $this->resource->getAttributes())) {
            return new MissingValue;
        }

        return $format($this->resource->getAttribute($attribute));
    }
}
