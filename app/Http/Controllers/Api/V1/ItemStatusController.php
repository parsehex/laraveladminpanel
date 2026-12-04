<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\UpdateItemStatusRequest;
use App\Http\Resources\V1\ItemResource;
use App\Models\TruckAppliance;

class ItemStatusController extends ApiController
{
    /**
     * Move an item to another status, recording status history and activity like the item page does.
     */
    public function __invoke(UpdateItemStatusRequest $request, TruckAppliance $item): ItemResource
    {
        $item->applyStatus(
            $request->validated('status'),
            $request->user(),
            $request->validated('notes'),
            null,
            $request->boolean('parts_ordered'),
        );

        return ItemResource::detailed($item);
    }
}
