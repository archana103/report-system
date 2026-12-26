<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\PriceTrackerController;
use App\Http\Controllers\Admin\PriceTrackerImportController;

Route::prefix('admin')->name('admin.')->group(function () {

    // Sample upload file (must stay above the {priceTracker} routes)
    Route::get('/price-trackers/template',              [PriceTrackerController::class, 'template'])->name('price-trackers.template');

    // Leads from the website forms (unlock, price alerts, price requests)
    Route::get('/price-tracker-leads',                 [PriceTrackerController::class, 'leads'])->name('price-tracker-leads.index');
    Route::post('/price-tracker-leads/bulk-delete', [PriceTrackerController::class, 'bulkDestroyLeads'])->name('price-tracker-leads.bulk_delete');
    Route::post('/price-tracker-leads/bulk-status', [PriceTrackerController::class, 'bulkStatusLeads'])->name('price-tracker-leads.bulk_status');
    Route::get('/price-tracker-leads/export',          [PriceTrackerController::class, 'exportLeads'])->name('price-tracker-leads.export');
    Route::put('/price-tracker-leads/{lead}',          [PriceTrackerController::class, 'updateLead'])->whereNumber('lead')->name('price-tracker-leads.update');
    Route::delete('/price-tracker-leads/{lead}',       [PriceTrackerController::class, 'destroyLead'])->whereNumber('lead')->name('price-tracker-leads.destroy');

    // CRUD
    Route::get('/price-trackers',                       [PriceTrackerController::class, 'index'])->name('price-trackers.index');
    Route::get('/price-trackers/create',                [PriceTrackerController::class, 'create'])->name('price-trackers.create');
    Route::post('/price-trackers',                      [PriceTrackerController::class, 'store'])->name('price-trackers.store');
    Route::get('/price-trackers/{priceTracker}/edit',   [PriceTrackerController::class, 'edit'])->name('price-trackers.edit');
    Route::put('/price-trackers/{priceTracker}',        [PriceTrackerController::class, 'update'])->name('price-trackers.update');
    Route::delete('/price-trackers/{priceTracker}',     [PriceTrackerController::class, 'destroy'])->name('price-trackers.destroy');
    // Remove a region's uploaded prices (monthly + weekly) so a new file can be uploaded
    Route::delete('/price-trackers/{priceTracker}/regions/{region}/data', [PriceTrackerController::class, 'clearRegionData'])->name('price-trackers.clear-region');
    Route::post('/price-trackers/{priceTracker}/toggle',[PriceTrackerController::class, 'toggleActive'])->name('price-trackers.toggle');

    // Import (Phase 2 — controller created in Phase 2)
    // Route::get('/price-trackers/template',                              [PriceTrackerImportController::class, 'template'])->name('price-trackers.import.template');
    // Route::post('/price-trackers/{priceTracker}/imports/preview',       [PriceTrackerImportController::class, 'preview'])->name('price-trackers.import.preview');
    // Route::post('/price-trackers/{priceTracker}/imports',               [PriceTrackerImportController::class, 'store'])->name('price-trackers.import.store');
    // Route::get('/price-trackers/{priceTracker}/imports',                [PriceTrackerImportController::class, 'history'])->name('price-trackers.import.history');

});
