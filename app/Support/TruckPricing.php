<?php

namespace App\Support;

use App\Enums\TruckCostMethod;
use App\Models\Truck;
use App\Models\TruckAppliance;
use Illuminate\Support\Collection;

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
        $prices = self::prices($truck, $items);

        foreach ($items as $item) {
            $item->update(['price' => $prices[$item->id]]);
        }
    }

    /**
     * What the truck's Cost Method works out to, for the truck page.
     *
     * `is_current` is false when any item's stored Our Cost differs from what recalculate() would set.
     *
     * @param  Collection<int, TruckAppliance>  $items  every item on the truck, with msrp and price
     * @return array{item_count: int, total_msrp: float, total_our_cost: float, spread_percent: ?float, expected_total: float, is_current: bool}
     */
    public static function summary(Truck $truck, Collection $items): array
    {
        $totalMsrp = (float) $items->sum('msrp');
        $expected = array_map(fn (float $price): float => round($price, 2), self::prices($truck, $items));

        return [
            'item_count' => $items->count(),
            'total_msrp' => $totalMsrp,
            'total_our_cost' => (float) $items->sum('price'),
            'spread_percent' => $totalMsrp > 0 ? (float) $truck->cost_of_truck / $totalMsrp * 100 : null,
            'expected_total' => array_sum($expected),
            'is_current' => $items->every(fn (TruckAppliance $item): bool => abs($expected[$item->id] - (float) $item->price) <= 0.01),
        ];
    }

    /**
     * Our Cost for each item under the truck's Cost Method: a fixed percentage of MSRP, or the
     * Cost of Truck split by MSRP share (evenly when no item has an MSRP).
     *
     * @param  Collection<int, TruckAppliance>  $items
     * @return array<int, float> item id => Our Cost
     */
    private static function prices(Truck $truck, Collection $items): array
    {
        $totalMsrp = (float) $items->sum('msrp');

        $priceFor = match (true) {
            $truck->cost_method === TruckCostMethod::FixedPercent => fn (TruckAppliance $item): float => (float) $truck->cost_percent / 100 * (float) $item->msrp,
            $totalMsrp > 0 => fn (TruckAppliance $item): float => (float) $truck->cost_of_truck / $totalMsrp * (float) $item->msrp,
            default => fn (): float => (float) $truck->cost_of_truck / $items->count(),
        };

        return $items->mapWithKeys(fn (TruckAppliance $item): array => [$item->id => $priceFor($item)])->all();
    }
}
