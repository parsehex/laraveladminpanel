<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Models\CustomSale;
use App\Models\TruckAppliance;
use App\Support\DataTable;
use App\Support\ItemSales;
use App\Support\PageSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesController extends Controller
{
    public const TRACKING_STATUSES = [
        'Ready',
        'Show Room',
        'Sold',
    ];

    public function __construct()
    {
        $this->middleware('permission:sales.view')->only('index');
        $this->middleware('permission:sales.create')->only('markSold');
        $this->middleware('permission:sales.edit')->only('updateSoldPrice');
    }

    public function index(Request $request)
    {
        $view = $request->get('view', 'normal') === 'custom' ? 'custom' : 'normal';
        $search = $request->string('search')->trim();
        $selectedStatuses = $this->selectedTrackingStatuses($request);
        $itemType = $this->selectedItemType($request);
        $normalDataTable = $this->normalSalesDataTable($itemType === null);

        $resolved = $normalDataTable->resolveSortRequest($request, $request->user());
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }
        $request = $resolved;

        $normalQuery = TruckAppliance::query()
            ->onLiveTruck()
            ->with(['model', 'category'])
            ->whereIn('truck_appliances.status', self::TRACKING_STATUSES)
            ->when($itemType, fn (Builder $query) => $query->ofType($itemType));

        if ($search->isNotEmpty()) {
            $normalQuery->where(function (Builder $query) use ($search) {
                $query->whereLike('truck_appliances.serial_number', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.location', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.brand', '%'.$search.'%')
                    ->orWhereLike('truck_appliances.product_name', '%'.$search.'%')
                    ->orWhereHas('model', fn (Builder $modelQuery) => $modelQuery->whereLike('model_number', '%'.$search.'%'));
            });
        }

        $statusCounts = (clone $normalQuery)
            ->reorder()
            ->select('truck_appliances.status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('truck_appliances.status')
            ->pluck('aggregate', 'status');

        $soldTotalsQuery = (clone $normalQuery)->where('truck_appliances.status', 'Sold');
        $normalQuery->whereIn('truck_appliances.status', $selectedStatuses);

        $customQuery = CustomSale::query();

        if ($search->isNotEmpty()) {
            $customQuery->where(function (Builder $query) use ($search) {
                $query->whereLike('model_number', '%'.$search.'%')
                    ->orWhereLike('serial_number', '%'.$search.'%');
            });
        }

        $normalDataTable->applySorting($normalQuery, $request);

        $customSort = in_array($request->get('sort'), ['sold_price', 'sold_date'], true)
            ? $request->get('sort')
            : 'sold_date';
        $customDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';
        $customSortColumn = $customSort === 'sold_price' ? 'sold_price' : 'created_at';
        $customQuery->orderBy($customSortColumn, $customDirection)->orderByDesc('id');

        $normalSales = (float) (clone $soldTotalsQuery)->sum('sold_price');
        $normalCost = (float) (clone $soldTotalsQuery)->sum('price');
        $customRows = (clone $customQuery)->get();
        $customSalesTotal = (float) $customRows->sum('sold_price');
        $customCost = (float) $customRows->sum('estimated_price');

        $units = PageSize::paginate($normalQuery, $request);
        $customSales = PageSize::paginate($customQuery, $request);

        return view('admin.sales.index', [
            'view' => $view,
            'units' => $units,
            'customSales' => $customSales,
            'dataTable' => $normalDataTable,
            'trackingStatuses' => self::TRACKING_STATUSES,
            'selectedStatuses' => $selectedStatuses,
            'itemTypes' => ItemType::cases(),
            'selectedItemType' => $itemType?->value,
            'showTypeColumn' => $itemType === null,
            'statusCounts' => $statusCounts,
            ...$normalDataTable->sortState($request),
            'totalSales' => $view === 'normal' ? $normalSales : $customSalesTotal,
            'totalCost' => $view === 'normal' ? $normalCost : $customCost,
            'totalProfit' => $view === 'normal' ? $normalSales - $normalCost : $customSalesTotal - $customCost,
        ]);
    }

    /**
     * @return list<string>
     */
    private function selectedTrackingStatuses(Request $request): array
    {
        $statuses = collect($request->input('status', []))
            ->map(fn ($status) => trim((string) $status))
            ->filter(fn ($status) => in_array($status, self::TRACKING_STATUSES, true))
            ->unique()
            ->values()
            ->all();

        return $statuses ?: self::TRACKING_STATUSES;
    }

    private function selectedItemType(Request $request): ?ItemType
    {
        if (! $request->has('item_type')) {
            return ItemType::Appliance;
        }

        $value = (string) $request->input('item_type');

        if ($value === '' || $value === 'all') {
            return null;
        }

        return ItemType::tryFrom($value) ?? ItemType::Appliance;
    }

    private function trackingStatusOrderSql(): string
    {
        return "CASE COALESCE(truck_appliances.status, '') WHEN 'Show Room' THEN 0 WHEN 'Ready' THEN 1 WHEN 'Sold' THEN 2 ELSE 3 END";
    }

    private function normalSalesDataTable(bool $includeType): DataTable
    {
        $columns = [
            [
                'key' => 'id',
                'label' => 'ID',
                'sort' => 'truck_appliances.id',
            ],
            [
                'key' => 'status',
                'label' => 'Status',
                'sort' => fn (Builder $query, string $direction) => $query
                    ->orderByRaw($this->trackingStatusOrderSql().' '.$direction),
            ],
        ];

        if ($includeType) {
            $columns[] = [
                'key' => 'type',
                'label' => 'Type',
                'sort' => fn (Builder $query, string $direction) => $query
                    ->leftJoin('categories as sale_item_categories', 'sale_item_categories.id', '=', 'truck_appliances.category_id')
                    ->orderBy('sale_item_categories.type', $direction)
                    ->select('truck_appliances.*'),
            ];
        }

        return new DataTable(
            storageKey: 'normalSalesTableColumns',
            defaultSort: [
                [DB::raw('COALESCE(truck_appliances.sold_at, truck_appliances.updated_at)'), 'desc'],
                ['truck_appliances.id', 'desc'],
            ],
            columns: [
                ...$columns,
                [
                    'key' => 'location',
                    'label' => 'Location',
                    'truncate' => true,
                    'sort' => 'truck_appliances.location',
                ],
                [
                    'key' => 'model',
                    'label' => 'Model',
                    'sort' => fn (Builder $query, string $direction) => $query
                        ->leftJoin('models', 'models.id', '=', 'truck_appliances.model_id')
                        ->orderBy('models.model_number', $direction)
                        ->select('truck_appliances.*'),
                ],
                [
                    'key' => 'serial_number',
                    'label' => 'Serial',
                    'sort' => 'truck_appliances.serial_number',
                ],
                [
                    'key' => 'sold_price',
                    'label' => 'Sold Price',
                    'align' => 'right',
                    'sort' => 'truck_appliances.sold_price',
                ],
                [
                    'key' => 'cost',
                    'label' => 'Cost',
                    'align' => 'right',
                    'sortable' => false,
                ],
                [
                    'key' => 'profit',
                    'label' => 'Profit',
                    'align' => 'right',
                    'sortable' => false,
                ],
                [
                    'key' => 'sold_by',
                    'label' => 'Sold By',
                    'truncate' => true,
                    'sort' => 'truck_appliances.sold_by',
                ],
                [
                    'key' => 'sold_date',
                    'label' => 'Sold Date',
                    'sort' => 'truck_appliances.sold_at',
                ],
            ],
        );
    }

    public function markSold(Request $request, ItemSales $sales)
    {
        abort_unless($request->user()?->can('sales.create'), 403);

        $data = $request->validate([
            'sale_type' => ['required', Rule::in(['normal', 'custom'])],
            'serial_number' => ['required', 'string', 'max:255'],
            'sold_price' => ['required', 'numeric', 'min:0'],
            'appliance_id' => ['nullable', 'integer', 'exists:truck_appliances,id'],
            'model_number' => ['required_if:sale_type,custom', 'nullable', 'string', 'max:255'],
            'estimated_price' => ['required_if:sale_type,custom', 'nullable', 'numeric', 'min:0'],
        ]);

        if ($data['sale_type'] === 'custom') {
            $sales->recordCustomSale([
                'model_number' => $data['model_number'] ?? '',
                'serial_number' => $data['serial_number'],
                'sold_price' => $data['sold_price'],
                'estimated_price' => $data['estimated_price'],
            ], $request->user());

            return back()->with('success', __('Custom sale saved successfully.'));
        }

        $resolved = TruckAppliance::resolveForSale($data['serial_number']);
        $appliance = null;

        if ($resolved['status'] === 'conflict') {
            $chosenId = isset($data['appliance_id']) ? (int) $data['appliance_id'] : null;
            $candidates = [
                $resolved['by_id']->id => $resolved['by_id'],
                $resolved['by_serial']->id => $resolved['by_serial'],
            ];

            if ($chosenId === null || ! isset($candidates[$chosenId])) {
                return back()
                    ->withInput()
                    ->with('sale_lookup_conflict', [
                        'query' => $data['serial_number'],
                        'sold_price' => $data['sold_price'],
                        'matches' => [
                            $this->saleConflictPayload($resolved['by_id'], 'Item ID'),
                            $this->saleConflictPayload($resolved['by_serial'], 'Serial number'),
                        ],
                    ])
                    ->with('warning', __('That number matches both an item ID and a different serial. Choose which unit to mark sold.'));
            }

            $appliance = $candidates[$chosenId];
        } elseif ($resolved['status'] === 'match') {
            $appliance = $resolved['appliance'];
        }

        if (! $appliance) {
            return back()->with('error', __('Item not found.'));
        }

        if ($appliance->status === 'Sold') {
            return back()->with('warning', __('Item already sold.'));
        }

        $sales->markSold($appliance, $data['sold_price'], $request->user(), 'Marked sold from Sales Tracking.');

        $cost = $appliance->salesCost();

        return back()->with('success', __('Item marked as sold. Profit: $:profit', [
            'profit' => number_format((float) $data['sold_price'] - $cost, 2),
        ]));
    }

    /**
     * @return array{id: int, matched_as: string, serial_number: ?string, model_number: ?string, product_name: ?string, status: ?string}
     */
    private function saleConflictPayload(TruckAppliance $appliance, string $matchedAs): array
    {
        $appliance->loadMissing('model');

        return [
            'id' => $appliance->id,
            'matched_as' => $matchedAs,
            'serial_number' => $appliance->serial_number,
            'model_number' => $appliance->model?->model_number,
            'product_name' => $appliance->product_name,
            'status' => $appliance->status,
        ];
    }

    public function updateSoldPrice(Request $request, TruckAppliance $appliance, ItemSales $sales)
    {
        abort_unless($request->user()?->can('sales.edit'), 403);
        abort_unless($appliance->status === 'Sold', 404);

        $data = $request->validate([
            'sold_price' => ['required', 'numeric', 'min:0'],
            'sold_by' => ['required', 'string', 'max:255'],
            'sold_at' => ['nullable', 'date'],
        ]);

        $sales->updateSoldDetails($appliance, $data, $request->user());

        return back()->with('success', __('Sold details updated successfully.'));
    }
}
