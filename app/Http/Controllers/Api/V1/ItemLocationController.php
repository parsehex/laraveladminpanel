<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\ItemResource;
use App\Models\TruckAppliance;
use Illuminate\Http\Request;

class ItemLocationController extends ApiController
{
    /**
     * Set an item's floor location (free text; send null to clear it).
     */
    public function __invoke(Request $request, TruckAppliance $item): ItemResource
    {
        $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:255'],
        ]);

        $location = $request->string('location')->trim()->toString();

        $item->applyLocation($location !== '' ? $location : null, $request->user());

        return ItemResource::detailed($item);
    }
}
