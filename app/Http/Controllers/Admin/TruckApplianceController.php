<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ItemType;
use App\Enums\TruckCostMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTruckApplianceRequest;
use App\Http\Requests\UpdateTruckApplianceRequest;
use App\Imports\StagedCsvImport;
use App\Imports\TruckApplianceCsvImport;
use App\Models\Truck;
use App\Models\TruckAppliance;
use App\Models\UserAction;
use App\Support\TruckItems;
use App\Support\TruckPricing;
use App\Support\TruckUnitLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TruckApplianceController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:appliance.create')->only('store');
        $this->middleware('permission:appliance.edit')->only('update');
        $this->middleware('permission:appliance.delete')->only('destroy');
        $this->middleware('permission:appliance.create')->only([
            'importPreview',
            'importReview',
            'importConfirm',
            'importCancel',
        ]);
        $this->middleware('permission:trucks.view')->only('export');
        $this->middleware('permission:appliance.move-units')->only('moveSelected');
    }

    public function store(StoreTruckApplianceRequest $request, Truck $truck, TruckItems $items)
    {
        abort_unless((int) $request->validated('truck_id') === $truck->id, 403);

        $items->create($truck, $request->validated(), $request->user());

        return redirect()->route('admin.trucks.show', $truck)->with('success', __('Appliance added successfully.'));
    }

    public function update(UpdateTruckApplianceRequest $request, Truck $truck, TruckAppliance $appliance, TruckItems $items)
    {
        abort_unless($appliance->truck_id === $truck->id, 404);
        abort_unless((int) $request->validated('truck_id') === $truck->id, 403);

        $items->update($appliance, $request->validated(), $request->user());

        return redirect()->route('admin.trucks.show', $truck)->with('success', __('Appliance updated successfully.'));
    }

    public function destroy(Request $request, Truck $truck, TruckAppliance $appliance)
    {
        abort_unless($request->user()?->can('appliance.delete'), 403);
        abort_unless($appliance->truck_id === $truck->id, 404);

        UserAction::log('delete_appliance', $appliance->id, [
            'truck_id' => $truck->id,
            'photos_deleted' => count($appliance->photos ?? []),
        ]);

        $appliance->delete();
        TruckPricing::recalculate($truck);

        return redirect()->route('admin.trucks.show', $truck)->with('success', __('Appliance removed successfully.'));
    }

    public function moveSelected(Request $request, Truck $truck): RedirectResponse
    {
        abort_unless($request->user()?->can('appliance.move-units'), 403);

        $data = $request->validate([
            'truck_id' => ['required', 'integer', 'exists:trucks,id', Rule::notIn([$truck->id])],
            'appliance_ids' => ['required', 'array', 'min:1'],
            'appliance_ids.*' => ['integer', 'distinct'],
        ]);

        $destination = Truck::query()->findOrFail($data['truck_id']);
        $ids = array_values(array_unique(array_map(intval(...), $data['appliance_ids'])));
        $appliances = $truck->appliances()->whereIn('id', $ids)->get();

        if ($appliances->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'appliance_ids' => 'Select units that are still on this truck.',
            ]);
        }

        DB::transaction(function () use ($appliances, $destination, $truck, $request): void {
            foreach ($appliances as $appliance) {
                $appliance->update([
                    'truck_id' => $destination->id,
                    'updated_by' => $request->user()->id,
                ]);

                $appliance->statusHistories()->create([
                    'status' => $appliance->status ?: 'Triage',
                    'notes' => 'Moved from '.$truck->name.' to '.$destination->name.'.',
                    'parts_ordered' => false,
                    'user_id' => $request->user()->id,
                ]);
            }

            TruckPricing::recalculate($truck);
            TruckPricing::recalculate($destination);
        });

        UserAction::log('move_truck_items', null, [
            'from_truck_id' => $truck->id,
            'to_truck_id' => $destination->id,
            'to_truck_name' => $destination->name,
            'appliance_ids' => $ids,
        ]);

        $count = count($ids);

        return redirect()
            ->route('admin.trucks.show', $truck)
            ->with('success', 'Moved '.$count.' '.($count === 1 ? 'unit' : 'units').' to '.$destination->name.'.');
    }

    /**
     * Save the truck's Cost Method and re-price every item on it.
     */
    public function applyCostMethod(Request $request, Truck $truck): RedirectResponse
    {
        abort_unless($request->user()?->can('appliance.edit'), 403);

        $data = $request->validate([
            'cost_method' => ['required', Rule::enum(TruckCostMethod::class)],
            'cost_percent' => ['exclude_unless:cost_method,'.TruckCostMethod::FixedPercent->value, 'required', 'numeric', 'min:0', 'max:100'],
        ], [
            'cost_percent.required' => __('Enter the percentage of MSRP each item cost.'),
        ]);

        $method = TruckCostMethod::from($data['cost_method']);
        $percent = $method === TruckCostMethod::FixedPercent ? $data['cost_percent'] : null;

        DB::transaction(function () use ($truck, $method, $percent, $request): void {
            $truck->update([
                'cost_method' => $method,
                'cost_percent' => $percent,
                'updated_by' => $request->user()->id,
            ]);

            TruckPricing::recalculate($truck);
        });

        UserAction::log('set_cost_method', null, [
            'truck_id' => $truck->id,
            'cost_method' => $method->value,
            'cost_percent' => $percent,
        ]);

        return redirect()
            ->route('admin.trucks.show', $truck)
            ->with('success', __('Cost method saved and applied to this truck’s items.'));
    }

    public function export(Request $request, Truck $truck)
    {
        abort_unless($request->user()?->can('trucks.view'), 403);

        $truck->load(['appliances.category', 'appliances.model', 'appliances.parts']);
        $safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $truck->name ?: 'unknown_truck');

        $headers = [
            'Content-Type' => 'text/csv',
        ];

        return response()->streamDownload(function () use ($truck) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Unit Label', 'Category', 'Sub-Category', 'Brand', 'Model #', 'Product Name', 'Quantity', 'Our Cost', 'Serial #', 'Receiving Condition', 'MSRP', 'Fuel Type', 'Status', 'Total Parts Cost', 'Sold Price', 'Sold By', 'Sold Date']);
            $fallbackUnitNumber = TruckUnitLabels::maxTrailingNumber($truck) + 1;

            $appliances = $truck->appliances->sortBy(function (TruckAppliance $appliance) {
                preg_match('/(\d+)$/', (string) $appliance->unit_label, $matches);

                return isset($matches[1]) ? (int) $matches[1] : PHP_INT_MAX;
            });

            foreach ($appliances as $appliance) {
                $unitLabel = $appliance->unit_label;
                if (! $unitLabel) {
                    $unitLabel = TruckUnitLabels::format((string) $truck->name, $fallbackUnitNumber);
                    $fallbackUnitNumber++;
                }

                fputcsv($handle, [
                    $unitLabel,
                    $appliance->category?->name ?? '',
                    $appliance->subcategory,
                    $appliance->brand,
                    $appliance->model?->model_number ?? '',
                    $appliance->product_name,
                    $appliance->quantity ?? 1,
                    $appliance->price,
                    $appliance->serial_number,
                    $appliance->receiving_condition,
                    $appliance->msrp,
                    $appliance->fuel_type,
                    $appliance->status,
                    $appliance->partsCost(),
                    $appliance->sold_price,
                    $appliance->sold_by,
                    $appliance->sold_at?->format('Y-m-d H:i'),
                ]);
            }

            fclose($handle);
        }, $safeName.'_appliances.csv', $headers);
    }

    public function importPreview(Request $request, Truck $truck)
    {
        abort_unless($request->user()?->can('appliance.create'), 403);

        $data = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $this->stagedCsvImport()->stage($request, $data['csv_file'], [
            'truck_id' => $truck->id,
        ]);

        return redirect()->route('admin.trucks.appliances.import.review', $truck);
    }

    public function importReview(Request $request, Truck $truck, TruckApplianceCsvImport $importer)
    {
        abort_unless($request->user()?->can('appliance.create'), 403);

        $staging = $this->stagedCsvImport();

        try {
            $staged = $staging->require($request, ['truck_id' => $truck->id]);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.trucks.show', $truck)
                ->with('error', $exception->errors()['csv_file'][0] ?? __('Upload the CSV again.'));
        }

        $preview = $importer->preview($truck, $staging->absolutePath($staged), $request->user());

        return view('admin.shared.csv-import-review', [
            'title' => 'Review Appliance Import',
            'subtitle' => $truck->name,
            'preview' => $preview,
            'confirmRoute' => route('admin.trucks.appliances.import.confirm', $truck),
            'cancelRoute' => route('admin.trucks.appliances.import.cancel', $truck),
            'backRoute' => route('admin.trucks.show', $truck),
            'backLabel' => 'Back to truck',
            'matchHelp' => 'Review the changes below. Matching uses unit label first, then serial number. Confirm only when there are no errors.',
            'chooseCategoryTypes' => true,
        ]);
    }

    public function importConfirm(Request $request, Truck $truck, TruckApplianceCsvImport $importer)
    {
        abort_unless($request->user()?->can('appliance.create'), 403);

        $staging = $this->stagedCsvImport();

        try {
            $staged = $staging->require($request, ['truck_id' => $truck->id]);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.trucks.show', $truck)
                ->with('error', $exception->errors()['csv_file'][0] ?? __('Upload the CSV again.'));
        }

        $absolutePath = $staging->absolutePath($staged);

        try {
            $preview = $importer->preview($truck, $absolutePath, $request->user());

            if (! $preview->canConfirm()) {
                return redirect()
                    ->route('admin.trucks.appliances.import.review', $truck)
                    ->with('error', __('Fix the CSV errors before confirming the import.'));
            }

            $categoryTypes = $this->categoryTypesForNewCategories(
                $request,
                $preview->sideEffects['Categories'] ?? [],
            );

            $result = $importer->commit($truck, $absolutePath, $request->user(), $categoryTypes);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.trucks.appliances.import.review', $truck)
                ->withInput()
                ->withErrors($exception->errors());
        }

        $staging->discard($request);

        return redirect()
            ->route('admin.trucks.show', $truck)
            ->with('success', __("Import successful! Added {$result->imported}, updated {$result->updated}."));
    }

    public function importCancel(Request $request, Truck $truck)
    {
        abort_unless($request->user()?->can('appliance.create'), 403);

        $this->stagedCsvImport()->discard($request);

        return redirect()->route('admin.trucks.show', $truck)->with('success', __('Import cancelled.'));
    }

    private function stagedCsvImport(): StagedCsvImport
    {
        return new StagedCsvImport('appliance_csv_import');
    }

    /**
     * @param  list<string>  $newCategories
     * @return array<string, string>
     */
    private function categoryTypesForNewCategories(Request $request, array $newCategories): array
    {
        if ($newCategories === []) {
            return [];
        }

        $validated = $request->validate([
            'new_categories' => ['sometimes', 'array'],
            'new_categories.*.name' => ['required', 'string', 'max:255'],
            'new_categories.*.type' => ['required', Rule::enum(ItemType::class)],
        ], [
            'new_categories.*.type.enum' => 'Choose Appliance or Furniture for each new category.',
        ]);

        $types = [];

        foreach ($validated['new_categories'] ?? [] as $category) {
            if (! in_array($category['name'], $newCategories, true)) {
                continue;
            }

            $types[$category['name']] = $category['type'];
        }

        return $types;
    }
}
