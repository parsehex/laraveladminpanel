<?php

namespace App\Support;

use App\Models\CustomSale;
use App\Models\InventoryStatus;
use App\Models\TruckAppliance;
use App\Models\User;
use App\Models\UserAction;
use Illuminate\Support\Facades\DB;

/**
 * Selling items, shared by Sales Tracking, the item page and the API.
 */
class ItemSales
{
    /**
     * Mark an unsold item sold by the user right now. Logged as `mark_sold`, which the dashboard counts as a sale.
     */
    public function markSold(TruckAppliance $item, float|string $soldPrice, User $user, string $notes): void
    {
        DB::transaction(function () use ($item, $soldPrice, $user, $notes) {
            $item->update([
                'status' => 'Sold',
                'location' => null,
                'sold_price' => $soldPrice,
                'sold_by' => $user->name,
                'sold_at' => now(),
                'updated_by' => $user->id,
            ]);

            $item->statusHistories()->create([
                'status' => 'Sold',
                'notes' => $notes,
                'parts_ordered' => false,
                'user_id' => $user->id,
            ]);
        });

        UserAction::log('mark_sold', $item->id, [
            'price' => $soldPrice,
        ], $user);
    }

    /**
     * Correct the price, seller or date on an item that's already sold.
     *
     * @param  array{sold_price: float|string, sold_by: string, sold_at?: ?string}  $details
     */
    public function updateSoldDetails(TruckAppliance $item, array $details, User $user): void
    {
        $update = [
            'status' => 'Sold',
            'sold_price' => $details['sold_price'],
            'sold_by' => $details['sold_by'],
            'updated_by' => $user->id,
        ];

        if (! empty($details['sold_at'])) {
            $update['sold_at'] = $details['sold_at'];
        }

        if (blank($item->location)) {
            $update['location'] = InventoryStatus::autoLocationFor('Sold');
        }

        $item->update($update);

        UserAction::log('update_sold_price', $item->id, [
            'new_price' => $details['sold_price'],
            'new_sold_by' => $details['sold_by'],
            'new_sold_at' => $details['sold_at'] ?? null,
        ], $user);
    }

    /**
     * Record a sale of something that was never in inventory.
     *
     * @param  array{model_number: string, serial_number: string, sold_price: float|string, estimated_price: float|string}  $sale
     */
    public function recordCustomSale(array $sale, User $user): CustomSale
    {
        return CustomSale::create([
            'model_number' => strtoupper(preg_replace('/[^A-Z0-9-]/', '', $sale['model_number']) ?? ''),
            'serial_number' => strtoupper(preg_replace('/[^A-Z0-9-]/', '', $sale['serial_number']) ?? ''),
            'sold_price' => $sale['sold_price'],
            'estimated_price' => $sale['estimated_price'],
            'sold_by' => $user->name,
            'created_by' => $user->id,
        ]);
    }
}
