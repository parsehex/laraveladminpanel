<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\InventoryStatusResource;
use App\Models\InventoryStatus;
use App\Models\TruckAppliance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class InventoryStatusController extends ApiController
{
    /**
     * The status catalog in display order, with how many live items currently have each status.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'include_archived' => ['nullable', 'boolean'],
        ]);

        $statusSql = "COALESCE(NULLIF(status, ''), 'Triage')";
        $itemCounts = TruckAppliance::query()
            ->onLiveTruck()
            ->selectRaw($statusSql.' as item_status, COUNT(*) as item_count')
            ->groupBy(DB::raw($statusSql))
            ->pluck('item_count', 'item_status');

        $statuses = InventoryStatus::query()
            ->when(! $request->boolean('include_archived'), fn ($query) => $query->active())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->each(fn (InventoryStatus $status) => $status->setAttribute('item_count', (int) ($itemCounts[$status->name] ?? 0)));

        return InventoryStatusResource::collection($statuses);
    }
}
