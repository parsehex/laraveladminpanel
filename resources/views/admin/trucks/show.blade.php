@extends('layouts.admin')

@section('title', $truck->name)
@section('page-title', 'Truck')
@section('page-subtitle', $truck->name)

@section('page-actions')
    @role('developer')
    <button type="button" class="inline-flex items-center justify-center rounded-md bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700" data-open-unit-labels>
        <i class="fas fa-tags mr-1"></i>Fix unit labels
    </button>
    @endrole
    @canAccess('trucks.edit')
    <a href="{{ route('admin.trucks.edit', $truck) }}" class="inline-flex items-center justify-center rounded-md bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">
        <i class="fas fa-edit mr-1"></i>Edit
    </a>
    @endcanAccess
    <a href="{{ route('admin.trucks.index') }}" class="inline-flex items-center justify-center rounded-md bg-gray-500 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-600">
        Back to list
    </a>
@endsection

@section('content')
<div class="flex flex-col gap-6">
    <div id="truck-details" class="order-3 bg-white rounded-lg shadow overflow-hidden">
        <dl class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div>
                <dt class="text-sm font-medium text-gray-500">Units on truck</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->units_on_truck }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Cost of truck</dt>
                <dd class="mt-1 text-sm text-gray-900">${{ number_format($truck->cost_of_truck, 2) }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Shipping cost</dt>
                <dd class="mt-1 text-sm text-gray-900">${{ number_format((float) $truck->shipping_cost, 2) }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Cost method</dt>
                <dd class="mt-1 text-sm text-gray-900">
                    @if($truck->cost_method === \App\Enums\TruckCostMethod::FixedPercent)
                        Fixed {{ number_format((float) $truck->cost_percent, 2) }}% of MSRP
                    @elseif($costSummary['spread_percent'] !== null)
                        Spread truck cost by MSRP ({{ number_format($costSummary['spread_percent'], 2) }}% of MSRP)
                    @else
                        Spread truck cost by MSRP
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Arrival date</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->arrival_date ? $truck->arrival_date->format('Y-m-d') : '-' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Status</dt>
                <dd class="mt-1">
                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $truck->status === 'active' ? 'bg-green-100 text-green-800' : ($truck->status === 'breakdown' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">
                        {{ ucfirst($truck->status) }}
                    </span>
                </dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-sm font-medium text-gray-500">Notes</dt>
                <dd class="mt-1 text-sm text-gray-900 whitespace-pre-wrap">{{ $truck->notes ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Created by</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->creator?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Last updated by</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->updater?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Created at</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->created_at->format('M j, Y g:i A') }}</dd>
            </div>
            <div>
                <dt class="text-sm font-medium text-gray-500">Updated at</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ $truck->updated_at->format('M j, Y g:i A') }}</dd>
            </div>
        </dl>

        @canAccess('trucks.delete')
        <div class="px-6 py-4 border-t border-gray-200 bg-gray-50">
            <form action="{{ route('admin.trucks.destroy', $truck) }}" method="POST" onsubmit="return confirm('Delete this truck?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-red-600 hover:text-red-800 text-sm font-medium">
                    <i class="fas fa-trash mr-1"></i>Delete truck
                </button>
            </form>
        </div>
        @endcanAccess
    </div>

    @canAccess('appliance.edit')
    @php
        $selectedCostMethod = old('cost_method', $truck->cost_method->value);
        $costOfTruck = '$'.number_format((float) $truck->cost_of_truck, 2);
        $itemCountLabel = $costSummary['item_count'].' '.($costSummary['item_count'] === 1 ? 'item' : 'items');
        $costMethodHasErrors = $errors->hasAny(['cost_method', 'cost_percent']);
        $costMethodHeader = match (true) {
            $truck->cost_method === \App\Enums\TruckCostMethod::FixedPercent => 'Fixed '.number_format((float) $truck->cost_percent, 2).'% of MSRP',
            $costSummary['spread_percent'] !== null => 'Spread truck cost · '.number_format($costSummary['spread_percent'], 2).'% of MSRP',
            default => 'Spread truck cost',
        };
    @endphp
    <div class="order-1 bg-white rounded-lg shadow overflow-hidden"
         x-data="{
             open: @js($costMethodHasErrors),
             method: @js($selectedCostMethod),
             percent: @js((string) old('cost_percent', $truck->cost_percent ?? '')),
             totalMsrp: @js($costSummary['total_msrp']),
             money(value) { return value.toLocaleString('en-US', { style: 'currency', currency: 'USD' }); },
         }">
        <button type="button"
                class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 bg-yellow-500 px-6 py-4 text-left hover:bg-yellow-600"
                @click="open = ! open"
                :aria-expanded="open.toString()"
                aria-controls="cost-method-panel">
            <i class="fas fa-chevron-right w-4 text-white transition-transform" :class="open && 'rotate-90'"></i>
            <h2 class="text-xl font-semibold text-white">Cost Method</h2>
            <span class="text-sm font-medium text-yellow-50">{{ $costMethodHeader }}</span>
            @unless($costSummary['is_current'])
                <span class="inline-flex rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-amber-700">Out of date</span>
            @endunless
        </button>
        <form id="cost-method-panel" method="POST" action="{{ route('admin.trucks.cost-method', $truck) }}" class="p-5 flex flex-col gap-3"
              x-show="open" @style(['display: none' => ! $costMethodHasErrors])>
            @csrf
            <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                @foreach(\App\Enums\TruckCostMethod::cases() as $costMethod)
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                        <input type="radio" name="cost_method" value="{{ $costMethod->value }}" x-model="method" @checked($selectedCostMethod === $costMethod->value)>
                        {{ $costMethod->label() }}
                    </label>
                @endforeach
                <input type="number" step="0.01" min="0" max="100" name="cost_percent" placeholder="% of MSRP (e.g. 12)"
                       value="{{ old('cost_percent', $truck->cost_percent) }}" x-model="percent"
                       x-show="method === 'fixed_percent'" x-bind:disabled="method !== 'fixed_percent'" x-bind:required="method === 'fixed_percent'"
                       @style(['display: none' => $selectedCostMethod !== 'fixed_percent'])
                       class="w-full sm:w-56 px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700">Apply</button>
            </div>
            <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700 flex flex-col gap-1">
                <p x-show="method === 'spread'" @style(['display: none' => $selectedCostMethod !== 'spread'])>
                    @if($costSummary['spread_percent'] !== null)
                        {{ $costOfTruck }} cost of truck ÷ ${{ number_format($costSummary['total_msrp'], 2) }} total MSRP ({{ $itemCountLabel }})
                        = <strong>{{ number_format($costSummary['spread_percent'], 2) }}% of MSRP</strong>. Each item's Our Cost is that share of its own MSRP.
                    @elseif($costSummary['item_count'] > 0)
                        No item has an MSRP, so the {{ $costOfTruck }} cost of truck is split evenly:
                        <strong>${{ number_format((float) $truck->cost_of_truck / $costSummary['item_count'], 2) }} per item</strong>.
                    @else
                        No items yet. The {{ $costOfTruck }} cost of truck will be split across them by MSRP share.
                    @endif
                </p>
                <p x-show="method === 'fixed_percent'" @style(['display: none' => $selectedCostMethod !== 'fixed_percent'])>
                    Each item's Our Cost is this percentage of its own MSRP; cost of truck isn't used.
                    <span x-show="percent !== '' && ! isNaN(percent)">
                        At <strong x-text="percent + '%'"></strong>, the {{ $itemCountLabel }} would total
                        <strong x-text="money(totalMsrp * percent / 100)"></strong> against the {{ $costOfTruck }} cost of truck.
                    </span>
                    @if($costSummary['spread_percent'] !== null)
                        For comparison, spreading the cost of truck works out to {{ number_format($costSummary['spread_percent'], 2) }}% of MSRP.
                    @endif
                </p>
                @if($costSummary['item_count'] > 0)
                    <p>
                        Items' Our Cost currently totals ${{ number_format($costSummary['total_our_cost'], 2) }}.
                        @unless($costSummary['is_current'])
                            <span class="font-medium text-amber-700">That's out of date: the saved method ({{ $truck->cost_method->label() }}) gives ${{ number_format($costSummary['expected_total'], 2) }}. Press Apply to re-price.</span>
                        @endunless
                    </p>
                @endif
            </div>
            <p class="text-xs text-gray-500">Apply re-prices every item on this truck, including sold ones. Adding, editing, moving or removing items re-applies it automatically.</p>
            @error('cost_method')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
            @error('cost_percent')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </form>
    </div>
    @endcanAccess

    @canAccess('appliance.create')
    <script>
        {{-- Open the panel before it's drawn so restoring it doesn't push the page down. --}}
        try {
            if (@js($errors->any() && old('_form') === 'create-appliance') || localStorage.getItem('truckAddApplianceOpen') === '1') {
                document.documentElement.classList.add('truck-add-appliance-open');
            }
        } catch (e) {}
    </script>
    <div id="add-appliance" class="order-1 bg-white rounded-lg shadow overflow-hidden"
         x-data="{
             open: document.documentElement.classList.contains('truck-add-appliance-open'),
             toggle() {
                 this.open = ! this.open;
                 document.documentElement.classList.toggle('truck-add-appliance-open', this.open);
                 try { localStorage.setItem('truckAddApplianceOpen', this.open ? '1' : '0'); } catch (e) {}
             },
         }">
        <button type="button"
                class="flex w-full items-center gap-3 bg-blue-600 px-6 py-4 text-left hover:bg-blue-700"
                @click="toggle()"
                :aria-expanded="open.toString()"
                aria-controls="add-appliance-form">
            <i class="add-appliance-chevron fas fa-chevron-right w-4 text-white transition-transform"></i>
            <h2 class="text-xl font-semibold text-white">Add New Appliance to Truck</h2>
        </button>
        <form id="add-appliance-form" method="POST" action="{{ route('admin.trucks.appliances.store', $truck) }}" class="p-6 space-y-6">
            @csrf
            <input type="hidden" name="_form" value="create-appliance">
            @include('admin.trucks.partials.appliance-form', [
                'truck' => $truck,
                'appliance' => null,
                'categories' => $categories,
                'models' => $models,
                'prefix' => 'create-appliance',
            ])

            <div class="flex justify-end gap-2">
                <button type="reset" class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600">Reset</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                    <i class="fas fa-save mr-2"></i>Submit
                </button>
            </div>
        </form>
    </div>
    @endcanAccess

    <x-admin.data-table id="truck-appliances" class="order-2" density="sheet" :title="'Truck Appliances ('.$appliances->total().' total)'" :table="$dataTable">
        <x-slot:header>
                @canAccess('trucks.view')
                <a href="{{ route('admin.trucks.appliances.export', $truck) }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-100">
                    <i class="fas fa-file-export mr-1"></i>Export
                </a>
                @endcanAccess
                @canAccess('appliance.create')
                <form method="POST" action="{{ route('admin.trucks.appliances.import', $truck) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="file" name="csv_file" accept=".csv,text/csv" required class="max-w-52 rounded-md bg-white px-2 py-1 text-sm text-gray-800">
                    <button type="submit" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-100">
                        <i class="fas fa-file-import mr-1"></i>Review import
                    </button>
                    <a href="{{ asset('examples/truck-appliances-import-example.csv') }}" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-100" download>Example CSV</a>
                </form>
                @endcanAccess
        </x-slot:header>

            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50 sticky-table-head">
                    <tr>
                        <th class="truck-check-cell p-0 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            <label class="flex h-full cursor-pointer items-center px-4 py-3">
                                <input type="checkbox" data-truck-select-all>
                            </label>
                        </th>
                        <x-admin.data-table.header-cells :data-table="$dataTable" :sort="$sort" :direction="$direction" />
                        <th class="sticky-action px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($appliances as $appliance)
                    @php
                        $applianceStatus = $appliance->status ?: 'Triage';
                        $rowColors = \App\Support\InventoryStatusAppearance::colors($applianceStatus, muted: true);
                    @endphp
                    <tr @class(['appliance-status-row', 'appliance-last-added' => $appliance->id === $lastAddedApplianceId]) style="--status-bg: {{ $rowColors['background'] }}; --status-fg: {{ $rowColors['text'] }};" @if($appliance->id === $lastAddedApplianceId) title="Last item added to this truck" @endif>
                        <td class="truck-check-cell p-0 whitespace-nowrap text-sm text-gray-700">
                            <label class="flex h-full cursor-pointer items-center px-4 py-3">
                                <input type="checkbox" name="truck_print_ids[]" value="{{ $appliance->id }}" data-truck-appliance-checkbox>
                            </label>
                        </td>
                        <x-admin.data-table.cell column="category" truncate title="{{ $appliance->category?->name ?? '-' }}">{{ $appliance->category?->name ?? '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="status">
                            <x-admin.status-chip :status="$applianceStatus" />
                        </x-admin.data-table.cell>
                        <x-admin.data-table.cell column="subcategory" truncate title="{{ $appliance->subcategory ?: '-' }}">{{ $appliance->subcategory ?: '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="unit_label" :truncate="$appliance->id !== $lastAddedApplianceId" title="{{ $appliance->unit_label ?: '-' }}">
                            {{ $appliance->unit_label ?: '-' }}
                            @if($appliance->id === $lastAddedApplianceId)
                            <span class="ml-1 inline-flex rounded-full bg-amber-500 px-2 py-0.5 text-xs font-bold text-white" data-last-added-badge>Last added</span>
                            @endif
                        </x-admin.data-table.cell>
                        <x-admin.data-table.cell column="model" title="{{ $appliance->model?->model_number ?? '-' }}">{{ $appliance->model?->model_number ?? '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="serial_number" title="{{ $appliance->serial_number ?: '-' }}">{{ $appliance->serial_number ?: '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="brand" truncate title="{{ $appliance->brand ?: '-' }}">{{ $appliance->brand ?: '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="product_name" truncate title="{{ $appliance->product_name ?: '-' }}">{{ $appliance->product_name ?: '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="quantity" align="right">{{ $appliance->quantity ?? 1 }}</x-admin.data-table.cell>
                        @php($partsCost = $appliance->partsCost())
                        <x-admin.data-table.cell column="total_cost" align="right">
                            ${{ number_format($appliance->totalCost(), 2) }}
                            @if($partsCost > 0)
                            <button type="button" class="ml-1 text-blue-600" data-cost-toggle>?</button>
                            <div class="hidden mt-1 border-t border-dashed border-gray-300 pt-1 text-xs text-gray-600" data-cost-details>
                                <strong>Our Cost:</strong> ${{ number_format((float) $appliance->price, 2) }}<br>
                                <strong>Parts:</strong> ${{ number_format($partsCost, 2) }}
                            </div>
                            @endif
                        </x-admin.data-table.cell>
                        <x-admin.data-table.cell column="msrp" align="right">${{ number_format($appliance->msrp, 2) }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="fuel_type" truncate title="{{ $appliance->fuel_type ?: '-' }}">{{ $appliance->fuel_type ?: '-' }}</x-admin.data-table.cell>
                        <x-admin.data-table.cell column="receiving_condition" truncate title="{{ $appliance->receiving_condition ?: '-' }}">{{ $appliance->receiving_condition ?: '-' }}</x-admin.data-table.cell>
                        <td class="sticky-action px-4 py-3 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex items-center justify-end gap-1.5">
                            @canAccess('appliance.edit')
                            <button type="button" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100" title="Edit" data-toggle-row="appliance-edit-{{ $appliance->id }}">
                                <i class="fas fa-edit"></i>
                            </button>
                            @endcanAccess
                            @canAccess('inventory.view')
                            <button type="button" data-photo-modal-url="{{ route('admin.inventory.photos.index', $appliance) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-green-200 bg-green-50 text-green-700 hover:bg-green-100" title="View photos">
                                <i class="fas fa-images"></i>
                            </button>
                            <a href="{{ route('admin.inventory.show', $appliance) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100" title="View details">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="{{ route('admin.inventory.stickers', ['ids' => $appliance->id]) }}" target="_blank" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100" title="Print sticker">
                                <i class="fas fa-qrcode"></i>
                            </a>
                            @endcanAccess
                            @canAccess('appliance.delete')
                            <form action="{{ route('admin.trucks.appliances.destroy', [$truck, $appliance]) }}" method="POST" class="inline" onsubmit="return confirm('Remove this appliance from truck?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-red-200 bg-red-50 text-red-700 hover:bg-red-100" title="Delete"><i class="fas fa-trash"></i></button>
                            </form>
                            @endcanAccess
                            </div>
                        </td>
                    </tr>
                    @canAccess('appliance.edit')
                    <tr id="appliance-edit-{{ $appliance->id }}" class="{{ $errors->any() && old('_form') === 'edit-appliance-'.$appliance->id ? '' : 'hidden' }} bg-gray-50">
                        <td colspan="15" class="p-0 align-top">
                            <div data-table-inline-panel class="bg-gray-50 px-4 py-4">
                                <form method="POST" action="{{ route('admin.trucks.appliances.update', [$truck, $appliance]) }}" class="space-y-6">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_form" value="edit-appliance-{{ $appliance->id }}">
                                    @include('admin.trucks.partials.appliance-form', [
                                        'truck' => $truck,
                                        'appliance' => $appliance,
                                        'categories' => $categories->merge($appliance->category ? collect([$appliance->category]) : collect())->unique('id'),
                                        'models' => $models->merge($appliance->model ? collect([$appliance->model]) : collect())->unique('id'),
                                        'prefix' => 'edit-appliance-'.$appliance->id,
                                    ])

                                    <div class="flex justify-start gap-2">
                                        <button type="button" class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600" data-toggle-row="appliance-edit-{{ $appliance->id }}">Cancel</button>
                                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                            <i class="fas fa-save mr-2"></i>Update
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endcanAccess
                    @empty
                    <tr>
                        <td colspan="15" class="px-6 py-8 text-center text-gray-500">No appliances assigned to this truck.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>

        <x-slot:footer>
        <x-admin.table-pagination :paginator="$appliances">
            @if($appliances->total() > 0)
                @canAccess('appliance.move-units')
                <button type="button" class="hidden rounded-md bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700" data-open-move-units>
                    <i class="fas fa-truck mr-2"></i>Move selected (<span data-move-count>0</span>)
                </button>
                @endcanAccess
                <button type="button" class="rounded-md bg-gray-600 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700" data-truck-select-all-button>Select All</button>
                <button type="button" class="rounded-md bg-gray-500 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-600" data-truck-reset-selection>Reset</button>
                <button type="button" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700" data-truck-print-selected-sheets><i class="fas fa-print mr-2"></i>Print Selected Sheet(s)</button>
                <button type="button" class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700" data-truck-print-selected-stickers><i class="fas fa-qrcode mr-2"></i>Print Selected Sticker(s)</button>
                <button type="button" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800" data-truck-print-all-sheets><i class="fas fa-file-alt mr-2"></i>Print All Sheets</button>
                <button type="button" class="rounded-md bg-green-700 px-4 py-2 text-sm font-semibold text-white hover:bg-green-800" data-truck-print-all-stickers><i class="fas fa-tags mr-2"></i>Print All Stickers</button>
            @endif
        </x-admin.table-pagination>
        </x-slot:footer>
    </x-admin.data-table>
</div>

@include('admin.shared.ajax-dropdowns')

@role('developer')
<div
    id="fix-unit-labels-modal"
    class="hidden fixed inset-0 z-50 bg-black/50 items-center justify-center p-6"
    data-preview-url="{{ route('admin.trucks.unit-labels.preview', $truck) }}"
    aria-hidden="true"
>
    <div class="bg-white rounded-lg shadow max-w-2xl w-full max-h-[85vh] flex flex-col" role="dialog" aria-modal="true" aria-labelledby="fix-unit-labels-title">
        <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4">
            <h3 id="fix-unit-labels-title" class="text-lg font-semibold text-gray-900">Fix unit labels</h3>
            <button type="button" class="text-gray-500 hover:text-gray-700" data-close-unit-labels aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.trucks.unit-labels.fix', $truck) }}" class="flex flex-col min-h-0">
            @csrf
            <div class="space-y-4 px-6 py-5 overflow-y-auto">
                <p class="text-sm text-gray-600">
                    Labels will be rewritten as <span class="font-semibold text-gray-900">{{ $truck->name }}-001</span>, <span class="font-semibold text-gray-900">{{ $truck->name }}-002</span>, and so on.
                </p>

                <div>
                    <label for="unit-label-sort" class="block text-sm font-medium text-gray-700 mb-1">Order items by</label>
                    <select id="unit-label-sort" name="sort" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @foreach(\App\Support\TruckUnitLabels::SORTS as $sortKey => $sortLabel)
                            <option value="{{ $sortKey }}" @selected($sortKey === \App\Support\TruckUnitLabels::SORT_UNIT_LABEL)>{{ $sortLabel }}</option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-sm text-gray-500" data-unit-label-sort-help>
                        Unit Label keeps each item's current number when that number is unique. An item already named in this format wins if two items share a number.
                    </p>
                </div>

                <p class="text-sm text-gray-700" data-unit-label-summary>Loading changes…</p>

                <div class="border border-gray-200 rounded-md overflow-hidden">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-medium text-gray-500">Current</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-500">New</th>
                                <th class="px-3 py-2 text-left font-medium text-gray-500">Serial #</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200" data-unit-label-changes></tbody>
                    </table>
                </div>
            </div>

            <div class="flex justify-end gap-2 border-t border-gray-200 px-6 py-4">
                <button type="button" class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600" data-close-unit-labels>Cancel</button>
                <button type="submit" class="px-4 py-2 bg-amber-600 text-white rounded-md hover:bg-amber-700 disabled:opacity-50" data-unit-label-confirm disabled>
                    Update labels
                </button>
            </div>
        </form>
    </div>
</div>
@endrole

@canAccess('appliance.move-units')
<div
    id="move-units-modal"
    class="hidden fixed inset-0 z-50 bg-black/50 items-center justify-center p-6"
    aria-hidden="true"
>
    <div class="bg-white rounded-lg shadow max-w-lg w-full" role="dialog" aria-modal="true" aria-labelledby="move-units-title">
        <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4">
            <h3 id="move-units-title" class="text-lg font-semibold text-gray-900">Move units</h3>
            <button type="button" class="text-gray-500 hover:text-gray-700" data-close-move-units aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.trucks.appliances.move', $truck) }}" class="space-y-4 px-6 py-5">
            @csrf
            <div data-move-unit-ids></div>
            <p class="text-sm text-gray-700" data-move-summary>Select a truck to confirm the move.</p>

            @if($destinationTrucks->isEmpty())
                <p class="text-sm text-gray-500">There is no other truck to move these units to.</p>
            @else
                <div>
                    <label for="move-units-truck" class="block text-sm font-medium text-gray-700 mb-1">Destination truck</label>
                    <select id="move-units-truck" name="truck_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Choose a truck...</option>
                        @foreach($destinationTrucks as $destinationTruck)
                            <option value="{{ $destinationTruck->id }}">{{ $destinationTruck->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="px-4 py-2 bg-gray-500 text-white rounded-md hover:bg-gray-600" data-close-move-units>Cancel</button>
                <button type="submit" class="px-4 py-2 bg-amber-600 text-white rounded-md hover:bg-amber-700 disabled:opacity-50" data-move-confirm disabled>
                    Move units
                </button>
            </div>
        </form>
    </div>
</div>
@endcanAccess
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/sweetalert2-11.26.25/sweetalert2.min.css') }}">
<style>
    html:not(.truck-add-appliance-open) #add-appliance-form {
        display: none;
    }
    html.truck-add-appliance-open .add-appliance-chevron {
        transform: rotate(90deg);
    }
    .truck-check-cell {
        height: 1px;
        width: 1%;
    }

    .truck-check-cell label {
        height: 100%;
        min-height: 2.75rem;
    }

    .appliance-status-row > td {
        background: var(--status-bg) !important;
        color: var(--status-fg) !important;
        font-weight: 600;
        border-color: rgba(15, 23, 42, 0.12) !important;
    }

    .appliance-status-row:hover > td {
        filter: brightness(0.96);
    }

    .appliance-last-added > td {
        box-shadow: inset 0 3px 0 #f59e0b, inset 0 -3px 0 #f59e0b;
    }

    .appliance-last-added > td:first-child {
        box-shadow: inset 0 3px 0 #f59e0b, inset 0 -3px 0 #f59e0b, inset 3px 0 0 #f59e0b;
    }

    .appliance-last-added > td:last-child {
        box-shadow: inset 0 3px 0 #f59e0b, inset 0 -3px 0 #f59e0b, inset -3px 0 0 #f59e0b;
    }

    .swal-photo-gallery {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: 12px;
        max-height: 68vh;
        overflow-y: auto;
        padding: 2px;
    }

    .swal-photo-gallery button {
        position: relative;
        aspect-ratio: 1;
        overflow: hidden;
        border: 1px solid #d7dee8;
        border-radius: 8px;
        background: #f1f5f9;
        cursor: pointer;
        padding: 0;
    }

    .swal-photo-gallery img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.2s ease, filter 0.2s ease;
    }

    .swal-photo-gallery button:hover img {
        transform: scale(1.04);
        filter: brightness(0.86);
    }

    .swal-photo-gallery span {
        position: absolute;
        left: 8px;
        bottom: 8px;
        border-radius: 6px;
        background: rgba(15, 23, 42, 0.72);
        color: #fff;
        font-size: 12px;
        font-weight: 700;
        padding: 4px 8px;
        opacity: 0;
        transition: opacity 0.2s ease;
    }

    .swal-photo-gallery button:hover span {
        opacity: 1;
    }

    .swal-photo-preview {
        max-height: 78vh;
        width: auto;
        object-fit: contain;
    }
</style>
@endpush

@push('scripts')
@role('developer')
<script>
    (function () {
        const $modal = $('#fix-unit-labels-modal');

        if (! $modal.length) {
            return;
        }

        const previewUrl = $modal.data('preview-url');
        const $sort = $('#unit-label-sort');
        const $summary = $modal.find('[data-unit-label-summary]');
        const $changes = $modal.find('[data-unit-label-changes]');
        const $confirm = $modal.find('[data-unit-label-confirm]');
        const $help = $modal.find('[data-unit-label-sort-help]');
        const keepNumbersHelp = "Unit Label keeps each item's current number when that number is unique. An item already named in this format wins if two items share a number.";
        const renumberHelp = 'Items are numbered 001, 002, 003 in this order. Existing numbers are replaced.';

        function escapeHtml(value) {
            return $('<div>').text(value || '').html();
        }

        function closeModal() {
            $modal.addClass('hidden').removeClass('flex').attr('aria-hidden', 'true');
        }

        function renderPreview(payload) {
            const changes = payload.changes || [];
            const unchanged = payload.unchanged || 0;

            $help.text(payload.keeps_numbers ? keepNumbersHelp : renumberHelp);
            $changes.empty();

            if (! changes.length) {
                $summary.text(unchanged
                    ? 'Every unit label already matches this format.'
                    : 'This truck has no items to rename.');
                $changes.append('<tr><td colspan="3" class="px-3 py-4 text-center text-gray-500">Nothing to update.</td></tr>');
                $confirm.prop('disabled', true).text('Update labels');

                return;
            }

            const noun = changes.length === 1 ? 'label' : 'labels';
            const skipped = unchanged ? ' ' + unchanged + ' already match and will be left alone.' : '';
            $summary.text('This will update ' + changes.length + ' ' + noun + '.' + skipped);
            $confirm.prop('disabled', false).text('Update ' + changes.length + ' ' + noun);

            changes.forEach(function (change) {
                $changes.append(
                    '<tr>'
                    + '<td class="px-3 py-2 text-gray-700">' + escapeHtml(change.from || '—') + '</td>'
                    + '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(change.to) + '</td>'
                    + '<td class="px-3 py-2 text-gray-700">' + escapeHtml(change.serial_number || '—') + '</td>'
                    + '</tr>'
                );
            });
        }

        function loadPreview() {
            $summary.text('Loading changes…');
            $changes.html('<tr><td colspan="3" class="px-3 py-4 text-center text-gray-500">Loading…</td></tr>');
            $confirm.prop('disabled', true);

            const url = previewUrl + '?sort=' + encodeURIComponent($sort.val());

            fetch(url, {
                headers: { 'Accept': 'application/json' },
            }).then(function (response) {
                if (! response.ok) {
                    throw new Error('Unable to preview unit labels.');
                }

                return response.json();
            }).then(renderPreview).catch(function (error) {
                $summary.text(error.message || 'Unable to preview unit labels.');
                $changes.html('<tr><td colspan="3" class="px-3 py-4 text-center text-gray-500">Preview unavailable.</td></tr>');
                $confirm.prop('disabled', true);
            });
        }

        $('[data-open-unit-labels]').on('click', function () {
            $modal.removeClass('hidden').addClass('flex').attr('aria-hidden', 'false');
            loadPreview();
        });

        $sort.on('change', loadPreview);
        $modal.on('click', '[data-close-unit-labels]', closeModal);
        $modal.on('click', function (event) {
            if (event.target === $modal[0]) {
                closeModal();
            }
        });
    })();
</script>
@endrole
<script src="{{ asset('vendor/sweetalert2-11.26.25/sweetalert2.all.min.js') }}"></script>
<script>
    const allTruckApplianceIds = @json($truck->appliances->pluck('id')->values());

    $('[data-toggle-row]').on('click', function () {
        const $row = $('#' + $(this).data('toggle-row')).toggleClass('hidden');

        if (! $row.hasClass('hidden')) {
            if (typeof syncTableInlinePanels === 'function') {
                syncTableInlinePanels($row.closest('[data-wide-table], .overflow-x-auto').get(0) || document);
            }
            $row[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            $row.find('input, select, textarea').filter(':visible:first').trigger('focus');
        }
    });

    const openEditForm = '{{ old('_form') }}';
    if (openEditForm && openEditForm.startsWith('edit-appliance-')) {
        const $row = $('#appliance-' + openEditForm);
        if ($row.length) {
            setTimeout(function () {
                $row[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                $row.find('input, select, textarea').filter(':visible:first').trigger('focus');
            }, 150);
        }
    }

    $('[data-cost-toggle]').on('click', function (event) {
        event.stopPropagation();
        $(this).siblings('[data-cost-details]').toggleClass('hidden');
    });

    function categoryType($select) {
        const selected = $select.data('select2') ? ($select.select2('data')[0] || {}) : {};

        return selected.type || $select.find('option:selected').attr('data-type') || 'appliance';
    }

    function updateLegacyFormState($form) {
        const $category = $form.find('[data-legacy-category]');
        const category = $category.val();
        const isFurniture = $form.find('[data-item-type-input]').val() === 'furniture';
        const showSubcategory = category !== '';
        const showFuel = !isFurniture && ['Ranges', 'Dryers'].includes(category);

        $form.find('[data-subcategory-container]').toggleClass('hidden', !showSubcategory);
        $form.find('[data-fuel-type-container]').toggleClass('hidden', !showFuel);
        $form.find('[data-appliance-only]').toggleClass('hidden', isFurniture);
        $form.find('[data-appliance-only]').find('[name="serial_number"]').prop('required', !isFurniture);
        $form.find('[data-model-field] [name="model_number"]').prop('required', !isFurniture);
        $form.find('[data-model-field] [data-required-marker]').toggleClass('hidden', isFurniture);
        $form.find('[data-model-field] [data-optional-marker]').toggleClass('hidden', !isFurniture);

        if (!showSubcategory) {
            $form.find('select[name="subcategory"]').val(null).trigger('change');
        }

        if (!showFuel) {
            $form.find('select[name="fuel_type"]').val('N/A');
        }
    }

    $('[data-appliance-form]').each(function () {
        updateLegacyFormState($(this));
    });

    // Switching the item type limits the category and model dropdowns (and quick-create) to that type.
    $(document).on('click', '[data-item-type-option]', function () {
        const $button = $(this);
        const $form = $button.closest('[data-appliance-form]');
        const type = $button.data('itemTypeOption');

        if ($button.prop('disabled') || $form.find('[data-item-type-input]').val() === type) {
            return;
        }

        $form.find('[data-item-type-input]').val(type);
        $form.find('[data-item-type-option]').each(function () {
            $(this).attr('aria-pressed', $(this).data('itemTypeOption') === type ? 'true' : 'false');
        });

        const $category = $form.find('[data-legacy-category]');
        const $model = $form.find('[data-legacy-model-select]');
        $category.data('itemType', type);
        $model.data('itemType', type);

        if ($category.val() && categoryType($category) !== type) {
            $category.val(null).trigger('change');
            $model.val(null).trigger('change');
        }

        updateLegacyFormState($form);
    });

    $('[data-legacy-category]').on('change', function () {
        const $form = $(this).closest('[data-appliance-form]');
        updateLegacyFormState($form);
        $form.find('select[name="subcategory"]').val(null).trigger('change');
    });

    $(document).on('select2:select', '[data-legacy-category]', function (event) {
        const type = event.params && event.params.data ? event.params.data.type : null;

        if (type) {
            $(this).find('option:selected').attr('data-type', type);
        }

        updateLegacyFormState($(this).closest('[data-appliance-form]'));
    });

    function applyModelInfo($form, modelNumber) {
        const category = $form.find('[data-legacy-category]').val();

        if (!modelNumber.length || !category) {
            return;
        }

        $.getJSON('{{ route('admin.dropdowns.truck-model-info') }}', {
            category: category,
            model_number: modelNumber,
        }).done(function (data) {
            const suggestion = (data.suggestions || [])[0];

            if (!suggestion) {
                return;
            }

            $form.find('input[name="brand"]').val(suggestion.brand || '');
            $form.find('input[name="product_name"]').val(suggestion.product_name || '');
            $form.find('input[name="msrp"]').val(suggestion.msrp || '');
        });
    }

    $(document).on('select2:select change', '[data-legacy-model-select]', function () {
        applyModelInfo($(this).closest('[data-appliance-form]'), ($(this).val() || '').trim());
    });

    function truckApplianceIds(onlySelected) {
        if (!onlySelected) {
            return allTruckApplianceIds;
        }

        const selector = onlySelected ? '[data-truck-appliance-checkbox]:checked' : '[data-truck-appliance-checkbox]';
        return $(selector).map(function () {
            return $(this).val();
        }).get();
    }

    function openPrintUrl(type, onlySelected) {
        const ids = truckApplianceIds(onlySelected);
        if (!ids.length) {
            alert('Please select at least one appliance.');
            return;
        }

        if (type === 'stickers') {
            const url = new URL('{{ route('admin.inventory.stickers') }}');
            url.searchParams.set('ids', ids.join(','));
            window.open(url.toString(), '_blank');
            return;
        }

        const url = new URL('{{ route('admin.inventory.index') }}');
        url.searchParams.set('print', '1');
        url.searchParams.set('ids', ids.join(','));
        window.open(url.toString(), '_blank');
    }

    $('[data-truck-select-all]').on('change', function () {
        $('[data-truck-appliance-checkbox]').prop('checked', $(this).is(':checked'));
        syncMoveSelection();
    });

    $('[data-truck-select-all-button]').on('click', function () {
        $('[data-truck-appliance-checkbox]').prop('checked', true);
        $('[data-truck-select-all]').prop('checked', true);
        syncMoveSelection();
    });

    $('[data-truck-reset-selection]').on('click', function () {
        $('[data-truck-appliance-checkbox], [data-truck-select-all]').prop('checked', false);
        syncMoveSelection();
    });

    $('[data-truck-appliance-checkbox]').on('change', syncMoveSelection);

    function selectedMoveIds() {
        return $('[data-truck-appliance-checkbox]:checked').map(function () {
            return $(this).val();
        }).get();
    }

    function syncMoveSelection() {
        const count = selectedMoveIds().length;
        const $button = $('[data-open-move-units]');

        $button.toggleClass('hidden', count === 0);
        $button.find('[data-move-count]').text(count);
    }

    function refreshMoveConfirm() {
        const count = selectedMoveIds().length;
        const noun = count === 1 ? 'unit' : 'units';
        const $select = $('#move-units-truck');
        const truckName = $select.find('option:selected').text();
        const hasTruck = Boolean($select.val());
        const $summary = $('[data-move-summary]');
        const $confirm = $('[data-move-confirm]');

        if (! count) {
            $summary.text('Select at least one unit.');
            $confirm.prop('disabled', true).text('Move units');

            return;
        }

        if (! $select.length) {
            $summary.text('There is no other truck to move ' + count + ' ' + noun + ' to.');
            $confirm.prop('disabled', true).text('Move units');

            return;
        }

        $summary.text(hasTruck
            ? 'Move ' + count + ' ' + noun + ' to ' + truckName + '.'
            : 'Choose a truck to move ' + count + ' ' + noun + '.');
        $confirm.prop('disabled', ! hasTruck).text(hasTruck ? 'Move ' + count + ' ' + noun : 'Move units');
    }

    $('[data-open-move-units]').on('click', function () {
        const ids = selectedMoveIds();
        const $holder = $('[data-move-unit-ids]');

        $holder.empty();
        ids.forEach(function (id) {
            $holder.append($('<input>', { type: 'hidden', name: 'appliance_ids[]', value: id }));
        });
        $('#move-units-truck').val('');
        refreshMoveConfirm();
        $('#move-units-modal').removeClass('hidden').addClass('flex').attr('aria-hidden', 'false');
    });

    $('#move-units-truck').on('change', refreshMoveConfirm);

    $('[data-close-move-units]').on('click', function () {
        $('#move-units-modal').addClass('hidden').removeClass('flex').attr('aria-hidden', 'true');
    });

    $('#move-units-modal').on('click', function (event) {
        if (event.target === this) {
            $(this).addClass('hidden').removeClass('flex').attr('aria-hidden', 'true');
        }
    });

    $('[data-truck-print-selected-sheets]').on('click', function () {
        openPrintUrl('sheets', true);
    });

    $('[data-truck-print-selected-stickers]').on('click', function () {
        openPrintUrl('stickers', true);
    });

    $('[data-truck-print-all-sheets]').on('click', function () {
        openPrintUrl('sheets', false);
    });

    $('[data-truck-print-all-stickers]').on('click', function () {
        openPrintUrl('stickers', false);
    });

    function escapeHtml(value) {
        return $('<div>').text(value || '').html();
    }

    function buildPhotoGalleryHtml(payload) {
        const appliance = payload.appliance || {};
        const photos = payload.photos || [];
        const subtitle = [appliance.unit_label, appliance.serial_number].filter(Boolean).join(' | ');
        let body = '';

        if (!photos.length) {
            body = '<div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-10 text-center text-gray-500"><i class="fas fa-images text-3xl text-gray-400"></i><p class="mt-3 text-sm font-semibold">No photos uploaded for this appliance.</p></div>';
        } else {
            body = '<div class="swal-photo-gallery">'
                + photos.map(function (photo) {
                    const photoUrl = escapeHtml(photo.url);

                    return '<button type="button" data-preview-photo="' + photoUrl + '">'
                        + '<img src="' + photoUrl + '" alt="Appliance photo">'
                        + '<span><i class="fas fa-search-plus mr-1"></i>View</span>'
                        + '</button>';
                }).join('')
                + '</div>';
        }

        return (subtitle ? '<p class="mb-4 text-sm text-gray-500">' + escapeHtml(subtitle) + '</p>' : '') + body;
    }

    function showPhotoGallery(payload) {
        Swal.fire({
            title: 'Appliance Photos',
            html: buildPhotoGalleryHtml(payload),
            showConfirmButton: false,
            showCloseButton: true,
            width: 'min(94vw, 980px)'
        });
    }

    $('[data-photo-modal-url]').on('click', function () {
        const url = $(this).data('photo-modal-url');

        Swal.fire({
            title: 'Appliance Photos',
            html: '<div class="py-8 text-center text-gray-600"><i class="fas fa-spinner fa-spin text-3xl text-blue-600"></i><p class="mt-3 text-sm font-semibold">Loading photos...</p></div>',
            showConfirmButton: false,
            showCloseButton: true,
            allowOutsideClick: false,
            width: 'min(94vw, 980px)'
        });

        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Unable to load photos.');
                }
                return response.json();
            })
            .then(function (payload) {
                window.currentPhotoGalleryPayload = payload;
                showPhotoGallery(payload);
            })
            .catch(function (error) {
                Swal.close();
                toastr.error(error.message || 'Unable to load photos.');
            });
    });

    $(document).on('click', '[data-preview-photo]', function () {
        Swal.fire({
            imageUrl: $(this).data('preview-photo'),
            imageAlt: 'Appliance photo',
            showConfirmButton: false,
            showCloseButton: true,
            width: 'min(94vw, 1080px)',
            padding: '1rem',
            background: '#fff',
            customClass: {
                image: 'swal-photo-preview'
            },
            didClose: function () {
                if (window.currentPhotoGalleryPayload) {
                    setTimeout(function () {
                        showPhotoGallery(window.currentPhotoGalleryPayload);
                    }, 80);
                }
            }
        });
    });
</script>
@endpush
