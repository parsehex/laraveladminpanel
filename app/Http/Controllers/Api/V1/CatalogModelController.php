<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemType;
use App\Http\Requests\StoreModelRequest;
use App\Http\Resources\V1\CatalogModelResource;
use App\Models\Model as CatalogModel;
use App\Support\CatalogModels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CatalogModelController extends ApiController
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE = [
        'id' => 'models.id',
        'model_number' => 'models.model_number',
        'brand' => 'models.brand',
        'created_at' => 'models.created_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(ItemType::class)],
            ...$this->listRules(array_keys(self::SORTABLE)),
        ]);

        $query = CatalogModel::query()
            ->with('category:id,name,type')
            ->withCount('parts');

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(function (Builder $query) use ($search) {
                $query->whereLike('models.model_number', '%'.$search.'%')
                    ->orWhereLike('models.product_name', '%'.$search.'%')
                    ->orWhereLike('models.brand', '%'.$search.'%');
            });
        }

        if ($request->filled('model_number')) {
            $query->whereLike('models.model_number', $request->string('model_number')->trim()->toString());
        }

        if ($request->filled('brand')) {
            $query->whereLike('models.brand', '%'.$request->string('brand')->trim().'%');
        }

        if ($request->filled('category_id')) {
            $query->where('models.category_id', $request->integer('category_id'));
        }

        if ($request->filled('type')) {
            $type = $request->enum('type', ItemType::class);
            $query->whereHas('category', fn (Builder $category) => $category->where('type', $type));
        }

        $this->applySort($query, $request, self::SORTABLE, 'id');

        return CatalogModelResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }

    public function show(CatalogModel $model): CatalogModelResource
    {
        $model->load([
            'category:id,name,type',
            'parts' => fn ($query) => $query->orderBy('part_number'),
        ])->loadCount('parts');

        return new CatalogModelResource($model);
    }

    /**
     * Add a model to the catalog. A model number can exist more than once only with different MSRPs.
     */
    public function store(StoreModelRequest $request, CatalogModels $catalogModels): JsonResponse
    {
        $model = $catalogModels->create($request->safe()->except(['item_type']), $request->user());

        return (new CatalogModelResource($model->load('category:id,name,type')->loadCount('parts')))
            ->response()
            ->setStatusCode(201);
    }
}
