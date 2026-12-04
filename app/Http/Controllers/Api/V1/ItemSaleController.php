<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\ItemResource;
use App\Models\TruckAppliance;
use App\Support\ItemSales;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ItemSaleController extends ApiController
{
    /**
     * Mark an item sold by the token's owner, now. Same as Sales Tracking, so it counts on the dashboard.
     */
    public function store(Request $request, TruckAppliance $item, ItemSales $sales): ItemResource
    {
        $data = $request->validate([
            'sold_price' => ['required', 'numeric', 'min:0'],
        ]);

        if ($item->status === 'Sold') {
            throw ValidationException::withMessages([
                'item' => __('This item is already sold. Use PATCH /items/{id}/sale to correct the sale details.'),
            ]);
        }

        $sales->markSold($item, $data['sold_price'], $request->user(), 'Marked sold.');

        return ItemResource::detailed($item);
    }

    /**
     * Correct the price, seller or date of a sale.
     */
    public function update(Request $request, TruckAppliance $item, ItemSales $sales): ItemResource
    {
        if ($item->status !== 'Sold') {
            throw ValidationException::withMessages([
                'item' => __('This item isn’t sold. Use POST /items/{id}/sell to mark it sold.'),
            ]);
        }

        $data = $request->validate([
            'sold_price' => ['required', 'numeric', 'min:0'],
            'sold_by' => ['nullable', 'string', 'max:255'],
            'sold_at' => ['nullable', 'date'],
        ]);

        $sales->updateSoldDetails($item, [
            'sold_price' => $data['sold_price'],
            'sold_by' => filled($data['sold_by'] ?? null) ? $data['sold_by'] : ($item->sold_by ?? $request->user()->name),
            'sold_at' => $data['sold_at'] ?? null,
        ], $request->user());

        return ItemResource::detailed($item);
    }
}
