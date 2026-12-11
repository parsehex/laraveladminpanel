<?php

use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\ApplianceDemanufactureController;
use App\Http\Controllers\Admin\ApplianceRepairController;
use App\Http\Controllers\Admin\ApplianceTestingController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DeliveryController;
use App\Http\Controllers\Admin\DemanFlowController;
use App\Http\Controllers\Admin\DropdownController;
use App\Http\Controllers\Admin\FurnitureAssemblyController;
use App\Http\Controllers\Admin\FurnitureModelController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\InventoryLocationController;
use App\Http\Controllers\Admin\InventoryStatusController;
use App\Http\Controllers\Admin\KitCatalogPartController;
use App\Http\Controllers\Admin\KitController;
use App\Http\Controllers\Admin\ModelController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\NotificationSettingsController;
use App\Http\Controllers\Admin\PartController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\SubcategoryController;
use App\Http\Controllers\Admin\SuggestionController;
use App\Http\Controllers\Admin\TestingFlowController;
use App\Http\Controllers\Admin\TruckApplianceController;
use App\Http\Controllers\Admin\TruckController;
use App\Http\Controllers\Admin\UserActionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserInvitationController;
use App\Http\Controllers\Admin\UserPreferenceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuthentikController;
use App\Http\Controllers\InvitationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect('/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/auth/authentik', [AuthentikController::class, 'redirect'])->name('auth.authentik.redirect');

    Route::middleware('throttle:20,1')->group(function () {
        Route::get('/invite/{token}', [InvitationController::class, 'show'])->name('invitation.show');
        Route::post('/invite/{token}', [InvitationController::class, 'accept'])->name('invitation.accept');
    });
});

Route::get('/auth/authentik/callback', [AuthentikController::class, 'callback'])
    ->middleware('throttle:20,1')
    ->name('auth.authentik.callback');

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

/*
| Example: granular route protection (OR semantics with "|")
| Route::post('users', [UserController::class, 'store'])->middleware('permission:users.create|users.edit');
*/

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])
        ->middleware('permission:admin.dashboard')
        ->name('dashboard');
    Route::get('/executive-dashboard', [AdminDashboardController::class, 'executive'])
        ->middleware('permission:executive-dashboard.view')
        ->name('executive-dashboard.index');
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');
    Route::get('/profile/change-password', [ProfileController::class, 'editPassword'])
        ->name('profile.password.edit');
    Route::put('/profile/change-password', [ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');
    Route::post('/profile/authentik', [AuthentikController::class, 'connect'])
        ->name('profile.authentik.connect');
    Route::post('/profile/api-tokens', [ApiTokenController::class, 'store'])
        ->name('profile.api-tokens.store');
    Route::delete('/profile/api-tokens/{tokenId}', [ApiTokenController::class, 'destroy'])
        ->whereNumber('tokenId')
        ->name('profile.api-tokens.destroy');
    Route::post('/suggestions', [SuggestionController::class, 'store'])
        ->name('suggestions.store');
    Route::post('/dashboard/suggestions', [SuggestionController::class, 'store'])
        ->middleware('permission:admin.dashboard')
        ->name('dashboard.suggestions.store');
    Route::post('/dashboard/input-requests', [AdminDashboardController::class, 'storeInputRequest'])
        ->middleware('permission:suggestions.complete')
        ->name('dashboard.input-requests.store');
    Route::post('/dashboard/suggestions/{suggestion}/responses', [AdminDashboardController::class, 'storeSuggestionResponse'])
        ->middleware('permission:admin.dashboard')
        ->name('dashboard.suggestions.responses.store');
    Route::patch('/dashboard/suggestions/{suggestion}/complete', [AdminDashboardController::class, 'completeSuggestion'])
        ->middleware('permission:suggestions.complete')
        ->name('dashboard.suggestions.complete');

    Route::get('dropdowns/categories', [DropdownController::class, 'categories'])
        ->middleware('permission:models.view|models.create|models.edit|appliance.create|appliance.edit')
        ->name('dropdowns.categories');
    Route::get('dropdowns/subcategories', [DropdownController::class, 'subcategories'])
        ->middleware('permission:appliance.create|appliance.edit')
        ->name('dropdowns.subcategories');
    Route::get('dropdowns/models', [DropdownController::class, 'models'])
        ->middleware('permission:parts.view|parts.create|parts.edit|models.view|appliance.create|appliance.edit')
        ->name('dropdowns.models');
    Route::get('dropdowns/brands', [DropdownController::class, 'brands'])
        ->middleware('permission:models.view|models.create|models.edit|appliance.create|appliance.edit')
        ->name('dropdowns.brands');
    Route::get('dropdowns/kit-parts', [DropdownController::class, 'kitParts'])
        ->middleware('permission:kits.view|kits.manage|kit-parts.view')
        ->name('dropdowns.kit-parts');
    Route::post('dropdowns/categories', [DropdownController::class, 'storeCategory'])
        ->middleware('permission:category.create')
        ->name('dropdowns.categories.store');
    Route::post('dropdowns/subcategories', [DropdownController::class, 'storeSubcategory'])
        ->middleware('permission:category.create')
        ->name('dropdowns.subcategories.store');
    Route::post('dropdowns/models', [DropdownController::class, 'storeModel'])
        ->middleware('permission:models.create')
        ->name('dropdowns.models.store');
    Route::post('dropdowns/brands', [DropdownController::class, 'storeBrand'])
        ->middleware('permission:models.create|models.edit|appliance.create|appliance.edit')
        ->name('dropdowns.brands.store');
    Route::get('dropdowns/truck-model-info', [DropdownController::class, 'truckModelInfo'])
        ->middleware('permission:appliance.create|appliance.edit')
        ->name('dropdowns.truck-model-info');
    Route::post('dropdowns/kit-parts', [DropdownController::class, 'storeKitPart'])
        ->middleware('permission:kits.manage|kit-parts.create')
        ->name('dropdowns.kit-parts.store');

    Route::post('users/invitations', [UserInvitationController::class, 'store'])
        ->name('users.invitations.store');
    Route::delete('users/invitations/{invitation}', [UserInvitationController::class, 'destroy'])
        ->name('users.invitations.destroy');
    Route::resource('users', UserController::class);

    Route::resource('roles', RoleController::class)->except(['show']);

    Route::get('sales', [SalesController::class, 'index'])
        ->middleware('permission:sales.view')
        ->name('sales.index');
    Route::post('sales/mark-sold', [SalesController::class, 'markSold'])
        ->middleware('permission:sales.create')
        ->name('sales.mark-sold');
    Route::patch('sales/{appliance}/sold-price', [SalesController::class, 'updateSoldPrice'])
        ->middleware('permission:sales.edit')
        ->name('sales.sold-price.update');

    Route::get('deliveries', [DeliveryController::class, 'index'])
        ->middleware('permission:deliveries.view')
        ->name('deliveries.index');
    Route::get('deliveries/appliances/search', [DeliveryController::class, 'searchAppliances'])
        ->middleware('permission:deliveries.view')
        ->name('deliveries.appliances.search');
    Route::post('deliveries', [DeliveryController::class, 'store'])
        ->middleware('permission:deliveries.create')
        ->name('deliveries.store');
    Route::post('deliveries/{delivery}/complete', [DeliveryController::class, 'complete'])
        ->middleware('permission:deliveries.complete')
        ->name('deliveries.complete');
    Route::post('deliveries/{delivery}/restore', [DeliveryController::class, 'restore'])
        ->middleware('permission:deliveries.complete')
        ->name('deliveries.restore');

    Route::get('notification-settings', [NotificationSettingsController::class, 'index'])
        ->name('notification-settings.index');
    Route::put('notification-settings', [NotificationSettingsController::class, 'update'])
        ->name('notification-settings.update');

    Route::get('notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('notifications.read');

    Route::put('preferences', [UserPreferenceController::class, 'update'])
        ->name('preferences.update');
    Route::delete('preferences', [UserPreferenceController::class, 'destroy'])
        ->name('preferences.destroy');

    Route::get('kits', [KitController::class, 'index'])
        ->middleware('permission:kits.view')
        ->name('kits.index');
    Route::post('kits', [KitController::class, 'store'])
        ->middleware('permission:kits.manage')
        ->name('kits.store');
    Route::patch('kits/{kit}', [KitController::class, 'update'])
        ->middleware('permission:kits.manage')
        ->name('kits.update');
    Route::delete('kits/{kit}', [KitController::class, 'destroy'])
        ->middleware('permission:kits.manage')
        ->name('kits.destroy');
    Route::post('kits/{kit}/parts', [KitController::class, 'addParts'])
        ->middleware('permission:kits.manage')
        ->name('kits.parts.store');
    Route::delete('kits/{kit}/parts/{part}', [KitController::class, 'destroyPart'])
        ->middleware('permission:kits.manage')
        ->name('kits.parts.destroy');
    Route::post('kits/assignments', [KitController::class, 'assign'])
        ->middleware('permission:kits.manage')
        ->name('kits.assignments.store');
    Route::patch('kits/assignments/{assignment}/start', [KitController::class, 'start'])
        ->middleware('permission:kits.build|kits.manage')
        ->name('kits.assignments.start');
    Route::patch('kits/assignments/{assignment}/built', [KitController::class, 'built'])
        ->middleware('permission:kits.build|kits.manage')
        ->name('kits.assignments.built');
    Route::patch('kits/assignments/{assignment}/confirm', [KitController::class, 'confirm'])
        ->middleware('permission:kits.manage')
        ->name('kits.assignments.confirm');
    Route::delete('kits/assignments/{assignment}', [KitController::class, 'destroyAssignment'])
        ->middleware('permission:kits.manage')
        ->name('kits.assignments.destroy');
    Route::post('kits/assignments/{assignment}/messages', [KitController::class, 'message'])
        ->middleware('permission:kits.build|kits.manage')
        ->name('kits.messages.store');
    Route::post('kits/inventory/adjust-stock', [KitController::class, 'adjustStock'])
        ->middleware('permission:kits.manage')
        ->name('kits.inventory.adjust-stock');
    Route::post('kits/inventory/adjust-min-level', [KitController::class, 'adjustMinLevel'])
        ->middleware('permission:kits.manage')
        ->name('kits.inventory.adjust-min-level');
    Route::post('kits/resources', [KitController::class, 'storeResource'])
        ->middleware('permission:kits.manage')
        ->name('kits.resources.store');
    Route::delete('kits/resources/{resource}', [KitController::class, 'destroyResource'])
        ->middleware('permission:kits.manage')
        ->name('kits.resources.destroy');
    Route::get('kits/{kit}/sop', [KitController::class, 'sop'])
        ->middleware('permission:kits.view')
        ->name('kits.sop');

    Route::get('categories', [CategoryController::class, 'index'])
        ->middleware('permission:categories.manage')
        ->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])
        ->middleware('permission:categories.manage')
        ->name('categories.store');
    Route::patch('categories/{category}', [CategoryController::class, 'update'])
        ->middleware('permission:categories.manage')
        ->name('categories.update');
    Route::post('categories/{category}/subcategories', [SubcategoryController::class, 'store'])
        ->middleware('permission:categories.manage')
        ->name('categories.subcategories.store');
    Route::patch('categories/{category}/subcategories/{subcategory}', [SubcategoryController::class, 'update'])
        ->middleware('permission:categories.manage')
        ->scopeBindings()
        ->name('categories.subcategories.update');

    Route::get('inventory-statuses', [InventoryStatusController::class, 'index'])
        ->middleware('permission:inventory-statuses.manage')
        ->name('inventory-statuses.index');
    Route::post('inventory-statuses', [InventoryStatusController::class, 'store'])
        ->middleware('permission:inventory-statuses.manage')
        ->name('inventory-statuses.store');
    Route::patch('inventory-statuses', [InventoryStatusController::class, 'update'])
        ->middleware('permission:inventory-statuses.manage')
        ->name('inventory-statuses.update');
    Route::post('inventory-statuses/{inventoryStatus}/archive', [InventoryStatusController::class, 'archive'])
        ->middleware('permission:inventory-statuses.manage')
        ->name('inventory-statuses.archive');
    Route::post('inventory-statuses/{inventoryStatus}/apply-auto-location', [InventoryStatusController::class, 'applyAutoLocation'])
        ->middleware('permission:inventory-statuses.manage')
        ->name('inventory-statuses.apply-auto-location');

    Route::get('inventory-locations', [InventoryLocationController::class, 'index'])
        ->middleware('permission:inventory-locations.manage')
        ->name('inventory-locations.index');
    Route::post('inventory-locations', [InventoryLocationController::class, 'store'])
        ->middleware('permission:inventory-locations.manage')
        ->name('inventory-locations.store');
    Route::post('inventory-locations/rename', [InventoryLocationController::class, 'rename'])
        ->middleware('permission:inventory-locations.manage')
        ->name('inventory-locations.rename');

    Route::get('testing-flows', [TestingFlowController::class, 'index'])
        ->middleware('permission:testing-flows.manage')
        ->name('testing-flows.index');
    Route::get('testing-flows/{flow}/edit', [TestingFlowController::class, 'edit'])
        ->middleware('permission:testing-flows.manage')
        ->name('testing-flows.edit');
    Route::put('testing-flows/{flow}', [TestingFlowController::class, 'update'])
        ->middleware('permission:testing-flows.manage')
        ->name('testing-flows.update');

    Route::get('deman-flows', [DemanFlowController::class, 'index'])
        ->middleware('permission:deman-flows.manage')
        ->name('deman-flows.index');
    Route::get('deman-flows/{flow}/edit', [DemanFlowController::class, 'edit'])
        ->middleware('permission:deman-flows.manage')
        ->name('deman-flows.edit');
    Route::put('deman-flows/{flow}', [DemanFlowController::class, 'update'])
        ->middleware('permission:deman-flows.manage')
        ->name('deman-flows.update');

    Route::get('user-actions', [UserActionController::class, 'index'])
        ->middleware('permission:user-actions.view')
        ->name('user-actions.index');

    Route::get('inventory', [InventoryController::class, 'index'])
        ->middleware('permission:inventory.view')
        ->name('inventory.index');
    Route::get('inventory/furniture', [InventoryController::class, 'furniture'])
        ->middleware('permission:inventory.view')
        ->name('inventory.furniture');
    Route::get('inventory/furniture/{model}', [FurnitureModelController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('inventory.furniture.show');
    Route::post('inventory/furniture/{model}/actions', [FurnitureModelController::class, 'performAction'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.furniture.actions');
    Route::get('inventory/scan', [InventoryController::class, 'scan'])
        ->middleware('permission:inventory.view')
        ->name('inventory.scan');
    Route::post('inventory/scan/resolve', [InventoryController::class, 'resolveScan'])
        ->middleware('permission:inventory.view')
        ->name('inventory.scan.resolve');
    Route::get('inventory/parts/search', [InventoryController::class, 'searchParts'])
        ->middleware('permission:parts.view|appliance.edit')
        ->name('inventory.parts.search');
    Route::get('inventory/stickers', [InventoryController::class, 'stickers'])
        ->middleware('permission:inventory.view')
        ->name('inventory.stickers');
    Route::get('inventory/{appliance}/repair', [ApplianceRepairController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('inventory.repair.show');
    Route::post('inventory/{appliance}/repair/diagnosis', [ApplianceRepairController::class, 'storeDiagnosis'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.repair.diagnosis.store');
    Route::post('inventory/{appliance}/repair/reevaluation', [ApplianceRepairController::class, 'storeReevaluation'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.repair.reevaluation.store');
    Route::get('inventory/{appliance}/repair-results', [ApplianceRepairController::class, 'indexResults'])
        ->middleware('permission:inventory.view')
        ->name('inventory.repair-results.index');
    Route::get('inventory/{appliance}/repair-results/{result}', [ApplianceRepairController::class, 'showResult'])
        ->middleware('permission:inventory.view')
        ->name('inventory.repair-results.show');
    Route::get('inventory/{appliance}/deman', [ApplianceDemanufactureController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('inventory.deman.show');
    Route::post('inventory/{appliance}/deman', [ApplianceDemanufactureController::class, 'store'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.deman.store');
    Route::get('inventory/{appliance}/testing', [ApplianceTestingController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('inventory.testing.show');
    Route::post('inventory/{appliance}/testing', [ApplianceTestingController::class, 'store'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.testing.store');
    Route::get('inventory/{appliance}/testing-results', [ApplianceTestingController::class, 'indexResults'])
        ->middleware('permission:inventory.view')
        ->name('inventory.testing-results.index');
    Route::get('inventory/{appliance}/testing-results/{result}', [ApplianceTestingController::class, 'showResult'])
        ->middleware('permission:inventory.view')
        ->name('inventory.testing-results.show');
    Route::get('inventory/{appliance}/floor', [InventoryController::class, 'floor'])
        ->middleware('permission:inventory.view')
        ->name('inventory.floor');
    Route::post('inventory/{appliance}/assembly/clock-in', [FurnitureAssemblyController::class, 'clockIn'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.assembly.clock-in');
    Route::post('inventory/{appliance}/assembly/clock-out', [FurnitureAssemblyController::class, 'clockOut'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.assembly.clock-out');
    Route::post('inventory/{appliance}/assembly/assembled', [FurnitureAssemblyController::class, 'markAssembled'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.assembly.assembled.store');
    Route::delete('inventory/{appliance}/assembly/assembled', [FurnitureAssemblyController::class, 'clearAssembled'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.assembly.assembled.destroy');
    Route::get('inventory/{appliance}', [InventoryController::class, 'show'])
        ->middleware('permission:inventory.view')
        ->name('inventory.show');
    Route::patch('inventory/{appliance}/location', [InventoryController::class, 'updateLocation'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.location.update');
    Route::patch('inventory/{appliance}/move-truck', [InventoryController::class, 'moveTruck'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.move-truck.update');
    Route::patch('inventory/{appliance}/status', [InventoryController::class, 'updateStatus'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.status.update');
    Route::patch('inventory/{appliance}/sold-details', [InventoryController::class, 'updateSoldDetails'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.sold-details.update');
    Route::post('inventory/{appliance}/parts', [InventoryController::class, 'storePart'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.parts.store');
    Route::delete('inventory/{appliance}/parts/{part}', [InventoryController::class, 'destroyPart'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.parts.destroy');
    Route::post('inventory/{appliance}/photos', [InventoryController::class, 'uploadPhotos'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.photos.store');
    Route::get('inventory/{appliance}/photos', [InventoryController::class, 'photos'])
        ->middleware('permission:inventory.view')
        ->name('inventory.photos.index');
    Route::get('inventory/{appliance}/photos/view', [InventoryController::class, 'showPhoto'])
        ->middleware('permission:inventory.view')
        ->name('inventory.photos.show');
    Route::delete('inventory/{appliance}/photos', [InventoryController::class, 'destroyPhoto'])
        ->middleware('permission:appliance.edit')
        ->name('inventory.photos.destroy');
    Route::delete('inventory/{appliance}', [InventoryController::class, 'destroy'])
        ->middleware('permission:appliance.delete')
        ->name('inventory.destroy');

    Route::get('parts', [PartController::class, 'index'])
        ->middleware('permission:parts.view')
        ->name('parts.index');
    Route::post('parts', [PartController::class, 'store'])
        ->middleware('permission:parts.create')
        ->name('parts.store');
    Route::post('parts/import', [PartController::class, 'importPreview'])
        ->middleware('permission:parts.create')
        ->name('parts.import');
    Route::get('parts/import/review', [PartController::class, 'importReview'])
        ->middleware('permission:parts.create')
        ->name('parts.import.review');
    Route::post('parts/import/confirm', [PartController::class, 'importConfirm'])
        ->middleware('permission:parts.create')
        ->name('parts.import.confirm');
    Route::post('parts/import/cancel', [PartController::class, 'importCancel'])
        ->middleware('permission:parts.create')
        ->name('parts.import.cancel');
    Route::put('parts/{part}', [PartController::class, 'update'])
        ->middleware('permission:parts.edit')
        ->name('parts.update');
    Route::delete('parts/{part}', [PartController::class, 'destroy'])
        ->middleware('permission:parts.delete')
        ->name('parts.destroy');

    Route::get('kit-parts', [KitCatalogPartController::class, 'index'])
        ->middleware('permission:kit-parts.view')
        ->name('kit-parts.index');
    Route::post('kit-parts', [KitCatalogPartController::class, 'store'])
        ->middleware('permission:kit-parts.create')
        ->name('kit-parts.store');
    Route::post('kit-parts/import', [KitCatalogPartController::class, 'importPreview'])
        ->middleware('permission:kit-parts.create')
        ->name('kit-parts.import');
    Route::get('kit-parts/import/review', [KitCatalogPartController::class, 'importReview'])
        ->middleware('permission:kit-parts.create')
        ->name('kit-parts.import.review');
    Route::post('kit-parts/import/confirm', [KitCatalogPartController::class, 'importConfirm'])
        ->middleware('permission:kit-parts.create')
        ->name('kit-parts.import.confirm');
    Route::post('kit-parts/import/cancel', [KitCatalogPartController::class, 'importCancel'])
        ->middleware('permission:kit-parts.create')
        ->name('kit-parts.import.cancel');
    Route::put('kit-parts/{kitPart}', [KitCatalogPartController::class, 'update'])
        ->middleware('permission:kit-parts.edit')
        ->name('kit-parts.update');
    Route::delete('kit-parts/{kitPart}', [KitCatalogPartController::class, 'destroy'])
        ->middleware('permission:kit-parts.delete')
        ->name('kit-parts.destroy');

    Route::get('models', [ModelController::class, 'index'])
        ->middleware('permission:models.view')
        ->name('models.index');
    Route::get('models/export', [ModelController::class, 'export'])
        ->middleware('permission:models.view')
        ->name('models.export');
    Route::get('models/proxy-image', [ModelController::class, 'proxyImage'])
        ->middleware('permission:models.view')
        ->name('models.proxy-image');
    Route::post('models/import-scraped', [ModelController::class, 'importScraped'])
        ->middleware('permission:models.create')
        ->name('models.import-scraped');
    Route::post('models', [ModelController::class, 'store'])
        ->middleware('permission:models.create')
        ->name('models.store');
    Route::get('models/{model}', [ModelController::class, 'show'])
        ->middleware('permission:models.view')
        ->name('models.show');
    Route::put('models/{model}', [ModelController::class, 'update'])
        ->middleware('permission:models.edit')
        ->name('models.update');
    Route::delete('models/{model}', [ModelController::class, 'destroy'])
        ->middleware('permission:models.delete')
        ->name('models.destroy');

    Route::get('trucks/{truck}/unit-labels', [TruckController::class, 'previewUnitLabels'])
        ->middleware('permission:trucks.view')
        ->name('trucks.unit-labels.preview');
    Route::post('trucks/{truck}/unit-labels', [TruckController::class, 'fixUnitLabels'])
        ->middleware('permission:trucks.view')
        ->name('trucks.unit-labels.fix');
    Route::post('trucks/import', [TruckController::class, 'importPreview'])
        ->middleware('permission:trucks.create')
        ->name('trucks.import');
    Route::get('trucks/import/review', [TruckController::class, 'importReview'])
        ->middleware('permission:trucks.create')
        ->name('trucks.import.review');
    Route::post('trucks/import/confirm', [TruckController::class, 'importConfirm'])
        ->middleware('permission:trucks.create')
        ->name('trucks.import.confirm');
    Route::post('trucks/import/cancel', [TruckController::class, 'importCancel'])
        ->middleware('permission:trucks.create')
        ->name('trucks.import.cancel');
    Route::post('trucks/{truck}/appliances/move', [TruckApplianceController::class, 'moveSelected'])
        ->middleware('permission:appliance.move-units')
        ->name('trucks.appliances.move');
    Route::post('trucks/{truck}/appliances', [TruckApplianceController::class, 'store'])
        ->middleware('permission:appliance.create')
        ->name('trucks.appliances.store');
    Route::post('trucks/{truck}/cost-method', [TruckApplianceController::class, 'applyCostMethod'])
        ->middleware('permission:appliance.edit')
        ->name('trucks.cost-method');
    Route::get('trucks/{truck}/appliances/export', [TruckApplianceController::class, 'export'])
        ->middleware('permission:trucks.view')
        ->name('trucks.appliances.export');
    Route::post('trucks/{truck}/appliances/import', [TruckApplianceController::class, 'importPreview'])
        ->middleware('permission:appliance.create')
        ->name('trucks.appliances.import');
    Route::get('trucks/{truck}/appliances/import/review', [TruckApplianceController::class, 'importReview'])
        ->middleware('permission:appliance.create')
        ->name('trucks.appliances.import.review');
    Route::post('trucks/{truck}/appliances/import/confirm', [TruckApplianceController::class, 'importConfirm'])
        ->middleware('permission:appliance.create')
        ->name('trucks.appliances.import.confirm');
    Route::post('trucks/{truck}/appliances/import/cancel', [TruckApplianceController::class, 'importCancel'])
        ->middleware('permission:appliance.create')
        ->name('trucks.appliances.import.cancel');
    Route::put('trucks/{truck}/appliances/{appliance}', [TruckApplianceController::class, 'update'])
        ->middleware('permission:appliance.edit')
        ->name('trucks.appliances.update');
    Route::delete('trucks/{truck}/appliances/{appliance}', [TruckApplianceController::class, 'destroy'])
        ->middleware('permission:appliance.delete')
        ->name('trucks.appliances.destroy');

    Route::resource('trucks', TruckController::class);
});
