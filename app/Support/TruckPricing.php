<?php

namespace App\Support;

use App\Enums\TruckCostMethod;
use App\Models\Truck;

/**
 * Sets Our Cost (truck_appliances.price) on every item on a truck from the truck's Cost Method.
 *
 * Call it after anything that changes what the result depends on: items added to, removed from or
 * moved off/onto the truck, an item's MSRP, the truck's Cost of Truck, or its Cost Method.
 */
class TruckPricing
{
    public static function recalculate(Truck $truck): void
    {
        $items = $truck->appliances()->get(['id', 'msrp']);

        if ($truck->cost_method === TruckCostMethod::FixedPercent) {
            $rate = (float) $truck->cost_percent / 100;

            foreach ($items as $item) {
                $item->update(['price' => $rate * (float) $item->msrp]);
            }

            return;
        }

        $totalMsrp = (float) $items->sum('msrp');

        if ($totalMsrp > 0) {
            $percentage = (float) $truck->cost_of_truck / $totalMsrp;

            foreach ($items as $item) {
                $item->update(['price' => $percentage * (float) $item->msrp]);
            }

            return;
        }

        $count = $items->count();
        if ($count > 0) {
            $price = (float) $truck->cost_of_truck / $count;
            foreach ($items as $item) {
                $item->update(['price' => $price]);
            }
        }
    }

    /**
     * The percentage of MSRP that Our Cost works out to on this truck, or null when spreading
     * over items that have no MSRP.
     */
    public static function percentOfMsrp(Truck $truck, float $totalMsrp): ?float
    {
        if ($truck->cost_method === TruckCostMethod::FixedPercent) {
            return (float) $truck->cost_percent;
        }

        if ($totalMsrp <= 0) {
            return null;
        }

        return (float) $truck->cost_of_truck / $totalMsrp * 100;
    }
}
