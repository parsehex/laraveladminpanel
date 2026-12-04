<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\UpdateTruckApplianceRequest;
use App\Models\TruckAppliance;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Editing an item's details through the API (PATCH): only the fields sent change.
 *
 * Fields left out keep their current values and are validated like the truck page's edit form, except that
 * gaps already on the item (for example no receiving condition) don't block editing something else.
 */
class UpdateItemRequest extends UpdateTruckApplianceRequest
{
    /**
     * Fields that can be edited here. Any left out of the request keep their current value.
     *
     * @var list<string>
     */
    public const EDITABLE = [
        'category',
        'subcategory',
        'model_number',
        'serial_number',
        'brand',
        'product_name',
        'msrp',
        'receiving_condition',
        'fuel_type',
        'original_order_number',
        'return_reason',
        'return_problems',
    ];

    /**
     * Fields the client sent (as opposed to ones filled in from the item).
     *
     * @var list<string>
     */
    private array $sentFields = [];

    private mixed $requestedTruckId = null;

    protected function appliance(): ?TruckAppliance
    {
        $item = $this->route('item');

        return $item instanceof TruckAppliance ? $item : null;
    }

    protected function prepareForValidation(): void
    {
        $item = $this->appliance();

        if ($item === null) {
            return;
        }

        $this->sentFields = array_values(array_filter(self::EDITABLE, fn (string $field) => $this->exists($field)));
        $this->requestedTruckId = $this->input('truck_id');

        $item->loadMissing(['category', 'model']);

        $current = [
            'category' => $item->category?->name,
            'item_type' => $item->itemType()->value,
            'subcategory' => $item->subcategory,
            'model_number' => $item->model?->model_number,
            'serial_number' => $item->serial_number,
            'brand' => $item->brand,
            'product_name' => $item->product_name,
            'msrp' => $item->msrp,
            'receiving_condition' => $item->receiving_condition,
            'fuel_type' => $item->fuel_type,
            'original_order_number' => $item->original_order_number,
            'return_reason' => $item->return_reason,
            'return_problems' => $item->return_problems,
        ];

        $this->merge([
            ...array_filter($current, fn (string $field) => ! $this->exists($field), ARRAY_FILTER_USE_KEY),
            'truck_id' => $item->truck_id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $item = $this->appliance();

        foreach (['brand', 'receiving_condition', 'model_number', 'serial_number'] as $field) {
            $currentValue = $field === 'model_number' ? $item?->model?->model_number : $item?->getAttribute($field);

            if (! in_array($field, $this->sentFields, true) && blank($currentValue)) {
                $rules[$field] = $field === 'receiving_condition'
                    ? ['nullable', Rule::in(TruckAppliance::RECEIVING_CONDITIONS)]
                    : ['nullable', 'string', 'max:255'];
            }
        }

        return [
            ...$rules,
            'status' => ['prohibited'],
            'location' => ['prohibited'],
            'sold_price' => ['prohibited'],
            'sold_by' => ['prohibited'],
            'sold_at' => ['prohibited'],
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
            'status.prohibited' => __('Change status with PATCH /items/{id}/status.'),
            'location.prohibited' => __('Change location with PATCH /items/{id}/location.'),
            'sold_price.prohibited' => __('Change sale details with PATCH /items/{id}/sale.'),
            'sold_by.prohibited' => __('Change sale details with PATCH /items/{id}/sale.'),
            'sold_at.prohibited' => __('Change sale details with PATCH /items/{id}/sale.'),
            'unit_label.prohibited' => __('Unit labels can’t be changed through the API.'),
            'price.prohibited' => __('Our cost is calculated from the truck’s cost and each item’s MSRP; it can’t be set directly.'),
            'quantity.prohibited' => __('Each item is one unit.'),
        ];
    }

    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                $item = $this->appliance();

                if ($this->requestedTruckId !== null && (int) $this->requestedTruckId !== $item?->truck_id) {
                    $validator->errors()->add('truck_id', __('Moving items between trucks isn’t supported through the API yet. Use the item page in the admin.'));
                }
            },
        ];
    }
}
