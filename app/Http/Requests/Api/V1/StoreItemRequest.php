<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreTruckApplianceRequest;
use App\Models\Truck;
use Illuminate\Validation\Rule;

/**
 * Adding an item to a truck through the API: the truck page's validation, with the truck taken from the URL,
 * an optional starting status, and the fields the API sets itself refused instead of silently ignored.
 */
class StoreItemRequest extends StoreTruckApplianceRequest
{
    protected function prepareForValidation(): void
    {
        $truck = $this->route('truck');

        $this->merge(['truck_id' => $truck instanceof Truck ? $truck->id : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', 'string', Rule::in(UpdateItemStatusRequest::settableStatuses())],
            'unit_label' => ['prohibited'],
            'price' => ['prohibited'],
            'quantity' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => __('Unknown starting status. Use a name from GET /statuses (not Sold).'),
            'unit_label.prohibited' => __('Unit labels are assigned automatically.'),
            'price.prohibited' => __('Our cost is calculated from the truck’s cost and each item’s MSRP; it can’t be set directly.'),
            'quantity.prohibited' => __('Each item is one unit; add more items instead.'),
        ];
    }
}
