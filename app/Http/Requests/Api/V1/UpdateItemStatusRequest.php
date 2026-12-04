<?php

namespace App\Http\Requests\Api\V1;

use App\Models\InventoryStatus;
use App\Models\TruckAppliance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('appliance.edit') ?? false;
    }

    /**
     * Statuses an item can be moved to through the API. Selling has its own endpoint so a price is always captured
     * and the sale counts on the dashboard.
     *
     * @return list<string>
     */
    public static function settableStatuses(?string $current = null): array
    {
        return array_values(array_filter(
            InventoryStatus::assignableNames($current),
            fn (string $status) => $status !== 'Sold',
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $item = $this->route('item');

        return [
            'status' => ['required', 'string', Rule::in(self::settableStatuses($item instanceof TruckAppliance ? $item->status : null))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'parts_ordered' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => $this->input('status') === 'Sold'
                ? __('To mark an item sold, use POST /items/{id}/sell so the sale price is recorded.')
                : __('Unknown status. Use a name from GET /statuses.'),
        ];
    }
}
