<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\FurnitureQuickActionRequest;
use App\Http\Resources\V1\ItemResource;
use App\Models\Model as CatalogModel;
use App\Support\FurnitureModelGroups;
use App\Support\FurnitureQuickActions;
use Illuminate\Http\JsonResponse;

class FurnitureActionController extends ApiController
{
    /**
     * A count-based quick action on one furniture model's units, the same as the model's page in the admin.
     */
    public function __invoke(FurnitureQuickActionRequest $request, CatalogModel $model, FurnitureQuickActions $actions): JsonResponse
    {
        abort_unless(
            FurnitureModelGroups::liveUnits()->where('truck_appliances.model_id', $model->id)->exists(),
            404,
            __('No furniture units use this model.'),
        );

        $result = $actions->perform(
            $model,
            $request->quickAction(),
            (int) $request->validated('count'),
            $request->checkedUnitIds(),
            $request->boolean('override'),
            $request->safe()->only(['status', 'sold_price', 'location', 'notes', 'truck_id']),
            $request->user(),
        );

        $units = $result['units']->load(['truck:id,name', 'category:id,name,type', 'model:id,model_number', 'furnitureDetails'])
            ->loadSum('parts as parts_sum_cost', 'cost');

        return response()->json([
            'action' => $request->quickAction()->value,
            'count' => $units->count(),
            'overridden_unit_ids' => $result['overridden_ids'],
            'data' => ItemResource::collection($units),
        ]);
    }
}
