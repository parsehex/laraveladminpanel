<?php

namespace App\Enums;

/**
 * How a truck's items get their Our Cost (truck_appliances.price).
 */
enum TruckCostMethod: string
{
    /** Cost of Truck split across the items by MSRP share (evenly when no item has an MSRP). */
    case Spread = 'spread';

    /** Every item costs the truck's cost_percent of its own MSRP. */
    case FixedPercent = 'fixed_percent';

    public function label(): string
    {
        return match ($this) {
            self::Spread => 'Spread truck cost',
            self::FixedPercent => 'Fixed % of MSRP',
        };
    }
}
