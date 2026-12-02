<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\PartResource;
use App\Models\Part;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PartController extends ApiController
{
    /**
     * @var array<string, string>
     */
    private const SORTABLE = [
        'id' => 'parts.id',
        'part_number' => 'parts.part_number',
        'total_stock' => 'parts.total_stock',
        'updated_at' => 'parts.updated_at',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:255'],
            'model_id' => ['nullable', 'integer'],
            'model_number' => ['nullable', 'string', 'max:255'],
            'in_stock' => ['nullable', 'boolean'],
            ...$this->listRules(array_keys(self::SORTABLE)),
        ]);

        $query = Part::query()->with(['models' => fn ($models) => $models->orderBy('model_number')]);

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(function (Builder $query) use ($search) {
                $query->whereLike('parts.part_number', '%'.$search.'%')
                    ->orWhereLike('parts.product_name', '%'.$search.'%')
                    ->orWhereLike('parts.cross_reference', '%'.$search.'%')
                    ->orWhereHas('models', fn (Builder $models) => $models->whereLike('model_number', '%'.$search.'%'));
            });
        }

        if ($request->filled('part_number')) {
            $query->whereLike('parts.part_number', $request->string('part_number')->trim()->toString());
        }

        if ($request->filled('model_id')) {
            $query->whereHas('models', fn (Builder $models) => $models->whereKey($request->integer('model_id')));
        }

        if ($request->filled('model_number')) {
            $modelNumber = $request->string('model_number')->trim()->toString();
            $query->whereHas('models', fn (Builder $models) => $models->whereLike('model_number', $modelNumber));
        }

        if ($request->has('in_stock')) {
            $request->boolean('in_stock')
                ? $query->where('parts.total_stock', '>', 0)
                : $query->where(fn (Builder $query) => $query->whereNull('parts.total_stock')->orWhere('parts.total_stock', '<=', 0));
        }

        $this->applySort($query, $request, self::SORTABLE, 'id');

        return PartResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }
}
