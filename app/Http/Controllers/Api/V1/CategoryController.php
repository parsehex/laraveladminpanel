<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemType;
use App\Http\Resources\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CategoryController extends ApiController
{
    /**
     * Every category with its subcategories (small list, not paginated).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'type' => ['nullable', Rule::enum(ItemType::class)],
            'include_inactive' => ['nullable', 'boolean'],
        ]);

        $includeInactive = $request->boolean('include_inactive');

        $categories = Category::query()
            ->when(! $includeInactive, fn ($query) => $query->where('status', 1))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->enum('type', ItemType::class)))
            ->with(['subcategories' => fn ($query) => $query
                ->when(! $includeInactive, fn ($query) => $query->where('status', 1))
                ->orderBy('name')])
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }
}
