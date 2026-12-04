<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use App\Models\Category;
use App\Models\InventoryStatus;
use App\Models\TruckAppliance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTruckApplianceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('appliance.edit') ?? false;
    }

    public function rules(): array
    {
        return [
            'truck_id' => ['required', 'exists:trucks,id'],
            'unit_label' => ['nullable', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'item_type' => ['nullable', Rule::enum(ItemType::class)],
            'subcategory' => ['nullable', 'string', 'max:255'],
            'model_number' => [Rule::requiredIf(fn (): bool => ! $this->selectedCategoryIsFurniture()), 'nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'model_id' => ['nullable', 'exists:models,id'],
            'serial_number' => [Rule::requiredIf(fn (): bool => ! $this->selectedCategoryIsFurniture()), 'nullable', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:255'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'integer', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'msrp' => ['nullable', 'numeric', 'min:0'],
            'fuel_type' => ['nullable', 'string', 'max:255'],
            'receiving_condition' => ['required', Rule::in(TruckAppliance::RECEIVING_CONDITIONS)],
            'status' => ['nullable', Rule::in(InventoryStatus::assignableNames($this->appliance()?->status))],
            'original_order_number' => ['nullable', 'string', 'max:255'],
            'return_reason' => ['nullable', 'string', 'max:255'],
            'return_problems' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $appliance = $this->appliance();

                if (! $appliance instanceof TruckAppliance || $validator->errors()->has('category')) {
                    return;
                }

                $incoming = Category::query()->where('name', trim((string) $this->input('category')))->first();
                $incomingType = $incoming?->type ?? ItemType::Appliance;

                if ($incomingType !== $appliance->itemType()) {
                    $validator->errors()->add('category', __('An item cannot move between appliances and furniture.'));
                }
            },
        ];
    }

    /**
     * The item being edited.
     */
    protected function appliance(): ?TruckAppliance
    {
        $appliance = $this->route('appliance');

        return $appliance instanceof TruckAppliance ? $appliance : null;
    }

    /**
     * The chosen category's type, or the form's item type toggle when the category doesn't exist yet.
     */
    protected function selectedCategoryIsFurniture(): bool
    {
        $name = trim((string) $this->input('category'));
        $category = $name === '' ? null : Category::query()->where('name', $name)->first();

        if ($category !== null) {
            return $category->isFurniture();
        }

        return $this->input('item_type') === ItemType::Furniture->value;
    }
}
