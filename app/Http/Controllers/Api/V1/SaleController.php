<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemType;
use App\Http\Resources\V1\ItemResource;
use App\Models\TruckAppliance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SaleController extends ApiController
{
    /**
     * Matches the dashboard: a sale's date is sold_at, or updated_at for legacy rows without one.
     */
    private const SOLD_DATE_SQL = 'COALESCE(truck_appliances.sold_at, truck_appliances.updated_at)';

    /**
     * Sold inventory items, newest first, with totals for everything matching the filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', Rule::enum(ItemType::class)],
            'truck_id' => ['nullable', 'integer'],
            'sold_by' => ['nullable', 'string', 'max:255'],
            'sold_from' => ['nullable', 'date'],
            'sold_to' => ['nullable', 'date'],
            ...$this->listRules(['sold_at', 'sold_price', 'id']),
        ]);

        $query = TruckAppliance::query()
            ->onLiveTruck()
            ->where('truck_appliances.status', 'Sold');

        $this->applyFilters($query, $request);

        $summary = (clone $query)
            ->toBase()
            ->selectRaw('COUNT(*) as sold_count')
            ->selectRaw('COALESCE(SUM(truck_appliances.sold_price), 0) as sold_total')
            ->selectRaw('COALESCE(SUM(truck_appliances.price), 0) as cost_total')
            ->first();

        $sort = $request->input('sort', 'sold_at');
        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';
        $query->orderBy(match ($sort) {
            'sold_price' => 'truck_appliances.sold_price',
            'id' => 'truck_appliances.id',
            default => DB::raw(self::SOLD_DATE_SQL),
        }, $direction)->orderByDesc('truck_appliances.id');

        $sales = $query
            ->with(['truck:id,name', 'category:id,name,type', 'model:id,model_number'])
            ->withSum('parts as parts_sum_cost', 'cost')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $soldTotal = round((float) $summary->sold_total, 2);
        $costTotal = round((float) $summary->cost_total, 2);

        return ItemResource::collection($sales)->additional([
            'summary' => [
                'sold_count' => (int) $summary->sold_count,
                'sold_total' => $soldTotal,
                'cost_total' => $costTotal,
                'profit' => round($soldTotal - $costTotal, 2),
            ],
        ]);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(function (Builder $query) use ($search) {
                $query->whereLike('truck_appliances.serial_number', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.unit_label', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.brand', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.product_name', '%'.$search.'%')
                    ->orWhereHas('model', fn (Builder $modelQuery) => $modelQuery->whereLike('model_number', '%'.$search.'%'));
            });
        }

        if ($request->filled('type')) {
            $query->ofType($request->enum('type', ItemType::class));
        }

        if ($request->filled('truck_id')) {
            $query->where('truck_appliances.truck_id', $request->integer('truck_id'));
        }

        if ($request->filled('sold_by')) {
            $query->whereLike('truck_appliances.sold_by', '%'.$request->string('sold_by')->trim().'%');
        }

        if ($request->filled('sold_from')) {
            $query->whereRaw(self::SOLD_DATE_SQL.' >= ?', [$request->date('sold_from')->startOfDay()]);
        }

        if ($request->filled('sold_to')) {
            $query->whereRaw(self::SOLD_DATE_SQL.' <= ?', [$request->date('sold_to')->endOfDay()]);
        }
    }
}
