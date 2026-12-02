<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\InventoryLocations;
use Illuminate\Http\JsonResponse;

class InventoryLocationController extends ApiController
{
    /**
     * Catalog locations plus free-text labels currently used on items, with item counts.
     */
    public function index(InventoryLocations $locations): JsonResponse
    {
        $catalog = collect($locations->catalogWithCounts())
            ->map(fn (array $row) => [...$row, 'in_catalog' => true]);

        $uncatalogued = collect($locations->uncataloguedInUse())
            ->map(fn (array $row) => [...$row, 'in_catalog' => false]);

        return response()->json([
            'data' => $catalog->concat($uncatalogued)
                ->sortBy(fn (array $row) => strtolower($row['name']), SORT_NATURAL)
                ->values(),
        ]);
    }
}
