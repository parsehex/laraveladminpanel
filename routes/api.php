<?php

use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\CatalogModelController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ClaudeController;
use App\Http\Controllers\Api\V1\CustomSaleController;
use App\Http\Controllers\Api\V1\FurnitureActionController;
use App\Http\Controllers\Api\V1\InventoryLocationController;
use App\Http\Controllers\Api\V1\InventoryStatusController;
use App\Http\Controllers\Api\V1\ItemController;
use App\Http\Controllers\Api\V1\ItemLocationController;
use App\Http\Controllers\Api\V1\ItemSaleController;
use App\Http\Controllers\Api\V1\ItemStatusController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PartController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\TruckController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (v1)
|--------------------------------------------------------------------------
|
| Authenticate with a personal access token created on the admin Profile page:
| Authorization: Bearer {token}
|
| Every endpoint checks the same permission as the matching admin page, so a
| token can never see more than its owner can in the browser.
|
*/

$referenceData = 'permission:inventory.view|trucks.view|models.view|appliance.create|appliance.edit';

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware(['auth:sanctum', 'api.user', 'abilities:read'])
    ->group(function () use ($referenceData) {
        Route::get('me', MeController::class)->name('me');

        Route::get('claude/guide', [ClaudeController::class, 'guide'])->name('claude.guide');
        Route::get('claude/skill', [ClaudeController::class, 'skill'])->name('claude.skill');

        Route::get('trucks', [TruckController::class, 'index'])
            ->middleware('permission:trucks.view')
            ->name('trucks.index');
        Route::get('trucks/{truck}', [TruckController::class, 'show'])
            ->middleware('permission:trucks.view')
            ->name('trucks.show');

        Route::get('items', [ItemController::class, 'index'])
            ->middleware('permission:inventory.view')
            ->name('items.index');
        Route::get('items/{item}', [ItemController::class, 'show'])
            ->middleware('permission:inventory.view')
            ->name('items.show');

        Route::get('models', [CatalogModelController::class, 'index'])
            ->middleware('permission:models.view')
            ->name('models.index');
        Route::get('models/{model}', [CatalogModelController::class, 'show'])
            ->middleware('permission:models.view')
            ->name('models.show');

        Route::get('categories', [CategoryController::class, 'index'])
            ->middleware($referenceData)
            ->name('categories.index');
        Route::get('brands', [BrandController::class, 'index'])
            ->middleware($referenceData)
            ->name('brands.index');
        Route::get('statuses', [InventoryStatusController::class, 'index'])
            ->middleware($referenceData)
            ->name('statuses.index');
        Route::get('locations', [InventoryLocationController::class, 'index'])
            ->middleware($referenceData)
            ->name('locations.index');

        Route::get('parts', [PartController::class, 'index'])
            ->middleware('permission:parts.view')
            ->name('parts.index');

        Route::get('sales', [SaleController::class, 'index'])
            ->middleware('permission:sales.view')
            ->name('sales.index');
        Route::get('custom-sales', [CustomSaleController::class, 'index'])
            ->middleware('permission:sales.view')
            ->name('custom-sales.index');

        /*
        | Changes. Tokens need the "write" ability ("Allow changes" on the Profile page) on top of the
        | owner's permission. Changes are recorded as made via the API (see App\Support\ActionSource).
        */
        Route::middleware('abilities:write')->group(function () {
            Route::post('trucks/{truck}/items', [ItemController::class, 'store'])
                ->middleware('permission:appliance.create')
                ->name('items.store');
            Route::patch('items/{item}', [ItemController::class, 'update'])
                ->middleware('permission:appliance.edit')
                ->name('items.update');
            Route::patch('items/{item}/status', ItemStatusController::class)
                ->middleware('permission:appliance.edit')
                ->name('items.status.update');
            Route::patch('items/{item}/location', ItemLocationController::class)
                ->middleware('permission:appliance.edit')
                ->name('items.location.update');
            Route::post('items/{item}/sell', [ItemSaleController::class, 'store'])
                ->middleware('permission:sales.create')
                ->name('items.sell');
            Route::patch('items/{item}/sale', [ItemSaleController::class, 'update'])
                ->middleware('permission:sales.edit|appliance.edit')
                ->name('items.sale.update');

            Route::post('custom-sales', [CustomSaleController::class, 'store'])
                ->middleware('permission:sales.create')
                ->name('custom-sales.store');

            Route::post('models', [CatalogModelController::class, 'store'])
                ->middleware('permission:models.create')
                ->name('models.store');
            Route::post('models/{model}/furniture-actions', FurnitureActionController::class)
                ->middleware('permission:appliance.edit')
                ->name('models.furniture-actions');
        });
    });
