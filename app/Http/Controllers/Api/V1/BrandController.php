<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\BrandResource;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BrandController extends ApiController
{
    /**
     * Every brand in the catalog (small list, not paginated).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'include_inactive' => ['nullable', 'boolean'],
        ]);

        $brands = Brand::query()
            ->when(! $request->boolean('include_inactive'), fn ($query) => $query->where('status', 1))
            ->when($request->filled('search'), fn ($query) => $query->whereLike('name', '%'.$request->string('search')->trim().'%'))
            ->orderBy('name')
            ->get();

        return BrandResource::collection($brands);
    }
}
