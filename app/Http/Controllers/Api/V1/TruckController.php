<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\TruckResource;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Support\ApplianceStatusFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TruckController extends ApiController
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE = [
        'id' => 'trucks.id',
        'name' => 'trucks.name',
        'arrival_date' => 'trucks.arrival_date',
        'created_at' => 'trucks.created_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:50'],
            ...$this->listFilterRules('item_status'),
            ...$this->listRules(array_keys(self::SORTABLE)),
        ]);

        $query = $this->withAggregates(Truck::query());

        if ($request->filled('search')) {
            $query->whereLike('trucks.name', '%'.$request->string('search')->trim().'%');
        }

        if ($request->filled('status')) {
            $query->where('trucks.status', $request->string('status')->trim()->toString());
        }

        $itemStatuses = $this->listInput($request, 'item_status');
        if ($itemStatuses !== []) {
            $query->whereHas('appliances', fn (Builder $items) => ApplianceStatusFilter::apply($items, $itemStatuses));
        }

        $this->applySort($query, $request, self::SORTABLE, 'id');

        $trucks = $query->paginate($this->perPage($request))->withQueryString();
        $this->attachStatusCounts($trucks->getCollection());

        return TruckResource::collection($trucks);
    }

    public function show(Truck $truck): TruckResource
    {
        $truck = $this->withAggregates(Truck::query())->findOrFail($truck->id);
        $this->attachStatusCounts(collect([$truck]));

        return new TruckResource($truck);
    }

    /**
     * @param  Builder<Truck>  $query
     * @return Builder<Truck>
     */
    private function withAggregates(Builder $query): Builder
    {
        return $query
            ->withCount('appliances as item_count')
            ->withSum('appliances as total_msrp', 'msrp')
            ->withSum('appliances as total_our_cost', 'price')
            ->withSum(['appliances as revenue_to_date' => fn (Builder $items) => $items->where('status', 'Sold')], 'sold_price');
    }

    /**
     * Set `status_counts` ({status: count}, empty status counted as Triage) on each truck with one grouped query.
     *
     * @param  Collection<int, Truck>  $trucks
     */
    private function attachStatusCounts(Collection $trucks): void
    {
        if ($trucks->isEmpty()) {
            return;
        }

        $statusSql = "COALESCE(NULLIF(status, ''), 'Triage')";

        $counts = TruckAppliance::query()
            ->whereIn('truck_id', $trucks->pluck('id'))
            ->select('truck_id')
            ->selectRaw($statusSql.' as item_status')
            ->selectRaw('COUNT(*) as item_count')
            ->groupBy('truck_id', DB::raw($statusSql))
            ->orderBy(DB::raw($statusSql))
            ->get()
            ->groupBy('truck_id');

        foreach ($trucks as $truck) {
            $truck->setAttribute('status_counts', ($counts->get($truck->id) ?? collect())
                ->mapWithKeys(fn ($row) => [$row->item_status => (int) $row->item_count])
                ->all());
        }
    }
}
