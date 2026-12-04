<?php

namespace App\Http\Resources\V1;

use App\Models\TruckAppliance;
use Illuminate\Http\Request;

/**
 * An inventory item (appliance or furniture unit) on a truck.
 *
 * @mixin TruckAppliance
 */
class ItemResource extends ApiResource
{
    /**
     * An item with everything the detail endpoint shows: parts, status history and furniture details.
     */
    public static function detailed(TruckAppliance $item): self
    {
        $item->refresh()->load([
            'truck:id,name',
            'category:id,name,type',
            'model:id,model_number',
            'furnitureDetails',
            'parts' => fn ($query) => $query->with('user:id,name')->orderBy('id'),
            'statusHistories' => fn ($query) => $query->with('user:id,name')->latest('created_at')->latest('id'),
        ]);

        return new self($item);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_label' => $this->unit_label,
            'type' => $this->itemType()->value,
            'status' => filled($this->status) ? $this->status : 'Triage',
            'location' => $this->location,
            'truck' => $this->whenLoaded('truck', fn () => $this->truck === null ? null : [
                'id' => $this->truck->id,
                'name' => $this->truck->name,
            ]),
            'category' => $this->whenLoaded('category', fn () => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'type' => $this->category->type?->value,
            ]),
            'subcategory' => $this->subcategory,
            'model' => $this->whenLoaded('model', fn () => $this->model === null ? null : [
                'id' => $this->model->id,
                'model_number' => $this->model->model_number,
            ]),
            'brand' => $this->brand,
            'product_name' => $this->product_name,
            'serial_number' => $this->serial_number,
            'quantity' => $this->quantity,
            'receiving_condition' => $this->receiving_condition,
            'fuel_type' => $this->fuel_type,
            'msrp' => $this->money($this->msrp),
            'our_cost' => $this->money($this->price),
            'parts_cost' => $this->money($this->partsCost()),
            'total_cost' => $this->money($this->totalCost()),
            'sold_price' => $this->money($this->sold_price),
            'sold_by' => $this->sold_by,
            'sold_at' => $this->timestamp($this->sold_at),
            'original_order_number' => $this->original_order_number,
            'return_reason' => $this->return_reason,
            'return_problems' => $this->return_problems,
            'photo_count' => count($this->photos ?? []),
            'assembled_at' => $this->whenLoaded('furnitureDetails', fn () => $this->timestamp($this->furnitureDetails?->assembled_at)),
            'assembled_by' => $this->whenLoaded('furnitureDetails', fn () => $this->furnitureDetails?->assembled_by_name),
            'parts' => AppliancePartResource::collection($this->whenLoaded('parts')),
            'status_history' => StatusHistoryResource::collection($this->whenLoaded('statusHistories')),
            'url' => route('admin.inventory.show', $this->id),
            'created_at' => $this->timestamp($this->created_at),
            'updated_at' => $this->timestamp($this->updated_at),
        ];
    }
}
