<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemType;
use App\Http\Requests\Api\V1\StoreItemRequest;
use App\Http\Requests\Api\V1\UpdateItemRequest;
use App\Http\Resources\V1\ItemResource;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Support\ApplianceStatusFilter;
use App\Support\TruckItems;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ItemController extends ApiController
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE = [
        'id' => 'truck_appliances.id',
        'created_at' => 'truck_appliances.created_at',
        'updated_at' => 'truck_appliances.updated_at',
        'unit_label' => 'truck_appliances.unit_label',
        'status' => 'truck_appliances.status',
        'sold_at' => 'truck_appliances.sold_at',
        'our_cost' => 'truck_appliances.price',
        'msrp' => 'truck_appliances.msrp',
    ];

    /**
     * Search inventory items (appliances and furniture) on live trucks.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            ...$this->listFilterRules('status'),
            'type' => ['nullable', Rule::enum(ItemType::class)],
            'truck_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'model_id' => ['nullable', 'integer'],
            'model_number' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'unit_label' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'subcategory' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
            ...$this->listRules(array_keys(self::SORTABLE)),
        ]);

        $query = TruckAppliance::query()
            ->onLiveTruck()
            ->with(['truck:id,name', 'category:id,name,type', 'model:id,model_number', 'furnitureDetails'])
            ->withSum('parts as parts_sum_cost', 'cost');

        $this->applyFilters($query, $request);
        $this->applySort($query, $request, self::SORTABLE, 'id');

        return ItemResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * One item with its parts, status history, and furniture assembly details.
     */
    public function show(TruckAppliance $item): ItemResource
    {
        return ItemResource::detailed($item);
    }

    /**
     * Add an item to a truck, matching or creating its model the same way the truck page does.
     */
    public function store(StoreItemRequest $request, Truck $truck, TruckItems $items): JsonResponse
    {
        $item = DB::transaction(function () use ($request, $truck, $items) {
            $item = $items->create($truck, $request->validated(), $request->user());

            if ($request->filled('status')) {
                $item->applyStatus($request->validated('status'), $request->user());
            }

            return $item;
        });

        return ItemResource::detailed($item)->response()->setStatusCode(201);
    }

    /**
     * Edit an item's details. Only the fields sent change.
     */
    public function update(UpdateItemRequest $request, TruckAppliance $item, TruckItems $items): ItemResource
    {
        $items->update($item, $request->validated(), $request->user());

        return ItemResource::detailed($item);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();

            $query->where(function (Builder $query) use ($search) {
                $query->whereLike('truck_appliances.serial_number', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.unit_label', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.product_name', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.brand', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.location', '%'.$search.'%')
                    ->orWhereHas('model', fn (Builder $modelQuery) => $modelQuery->whereLike('model_number', '%'.$search.'%'));

                if (ctype_digit($search)) {
                    $query->orWhere('truck_appliances.id', (int) $search);
                }
            });
        }

        ApplianceStatusFilter::apply($query, $this->listInput($request, 'status'));

        if ($request->filled('type')) {
            $query->ofType($request->enum('type', ItemType::class));
        }

        foreach (['truck_id', 'category_id', 'model_id'] as $column) {
            if ($request->filled($column)) {
                $query->where('truck_appliances.'.$column, $request->integer($column));
            }
        }

        if ($request->filled('model_number')) {
            $modelNumber = $request->string('model_number')->trim()->toString();
            $query->whereHas('model', fn (Builder $modelQuery) => $modelQuery->whereLike('model_number', $modelNumber));
        }

        foreach (['serial_number', 'unit_label'] as $column) {
            if ($request->filled($column)) {
                $query->whereLike('truck_appliances.'.$column, $request->string($column)->trim()->toString());
            }
        }

        foreach (['brand', 'subcategory', 'location'] as $column) {
            if ($request->filled($column)) {
                $query->whereLike('truck_appliances.'.$column, '%'.$request->string($column)->trim().'%');
            }
        }

        if ($request->filled('created_from')) {
            $query->where('truck_appliances.created_at', '>=', $request->date('created_from')->startOfDay());
        }

        if ($request->filled('created_to')) {
            $query->where('truck_appliances.created_at', '<=', $request->date('created_to')->endOfDay());
        }
    }
}
