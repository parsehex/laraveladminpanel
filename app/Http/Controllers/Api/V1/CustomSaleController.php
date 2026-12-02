<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\CustomSaleResource;
use App\Models\CustomSale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomSaleController extends ApiController
{
    /**
     * Sales of items that were never in inventory, newest first, with totals for everything matching the filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'sold_from' => ['nullable', 'date'],
            'sold_to' => ['nullable', 'date'],
            ...$this->listRules(['sold_at', 'sold_price', 'id']),
        ]);

        $query = CustomSale::query();

        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(function (Builder $query) use ($search) {
                $query->whereLike('model_number', '%'.$search.'%')
                    ->orWhereLike('serial_number', '%'.$search.'%');
            });
        }

        if ($request->filled('sold_from')) {
            $query->where('created_at', '>=', $request->date('sold_from')->startOfDay());
        }

        if ($request->filled('sold_to')) {
            $query->where('created_at', '<=', $request->date('sold_to')->endOfDay());
        }

        $summary = (clone $query)
            ->toBase()
            ->selectRaw('COUNT(*) as sold_count')
            ->selectRaw('COALESCE(SUM(sold_price), 0) as sold_total')
            ->selectRaw('COALESCE(SUM(estimated_price), 0) as cost_total')
            ->first();

        $this->applySort($query, $request, [
            'sold_at' => 'custom_sales.created_at',
            'sold_price' => 'custom_sales.sold_price',
            'id' => 'custom_sales.id',
        ], 'sold_at');

        $soldTotal = round((float) $summary->sold_total, 2);
        $costTotal = round((float) $summary->cost_total, 2);

        return CustomSaleResource::collection($query->paginate($this->perPage($request))->withQueryString())
            ->additional([
                'summary' => [
                    'sold_count' => (int) $summary->sold_count,
                    'sold_total' => $soldTotal,
                    'cost_total' => $costTotal,
                    'profit' => round($soldTotal - $costTotal, 2),
                ],
            ]);
    }
}
