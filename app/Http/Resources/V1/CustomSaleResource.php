<?php

namespace App\Http\Resources\V1;

use App\Models\CustomSale;
use Illuminate\Http\Request;

/**
 * A sale of something that was never in inventory (entered by model/serial only).
 *
 * @mixin CustomSale
 */
class CustomSaleResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $soldPrice = $this->money($this->sold_price);
        $estimatedCost = $this->money($this->estimated_price);

        return [
            'id' => $this->id,
            'model_number' => $this->model_number,
            'serial_number' => $this->serial_number,
            'sold_price' => $soldPrice,
            'estimated_cost' => $estimatedCost,
            'profit' => $soldPrice !== null ? $this->money($soldPrice - ($estimatedCost ?? 0)) : null,
            'sold_by' => $this->sold_by,
            'sold_at' => $this->timestamp($this->created_at),
        ];
    }
}
