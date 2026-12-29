<?php

use App\Http\Controllers\Admin\CapacityAtlasController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {

    // Upload format and report picker (must stay above the {capacityProduct} routes)
    Route::get('/capacity-atlas/template',      [CapacityAtlasController::class, 'template'])->name('capacity-atlas.template');
    Route::get('/capacity-atlas/report-search', [CapacityAtlasController::class, 'reportSearch'])->name('capacity-atlas.report-search');
    Route::get('/capacity-imports/{import}/download', [CapacityAtlasController::class, 'downloadImport'])->whereNumber('import')->name('capacity-imports.download');

    // Products
    Route::get('/capacity-atlas',                             [CapacityAtlasController::class, 'index'])->name('capacity-atlas.index');
    Route::get('/capacity-atlas/create',                      [CapacityAtlasController::class, 'create'])->name('capacity-atlas.create');
    Route::post('/capacity-atlas',                            [CapacityAtlasController::class, 'store'])->name('capacity-atlas.store');
    Route::get('/capacity-atlas/{capacityProduct}/edit',      [CapacityAtlasController::class, 'edit'])->whereNumber('capacityProduct')->name('capacity-atlas.edit');
    Route::put('/capacity-atlas/{capacityProduct}',           [CapacityAtlasController::class, 'update'])->whereNumber('capacityProduct')->name('capacity-atlas.update');
    Route::delete('/capacity-atlas/{capacityProduct}',        [CapacityAtlasController::class, 'destroy'])->whereNumber('capacityProduct')->name('capacity-atlas.destroy');
    Route::post('/capacity-atlas/{capacityProduct}/toggle',   [CapacityAtlasController::class, 'toggleActive'])->whereNumber('capacityProduct')->name('capacity-atlas.toggle');
    Route::get('/capacity-atlas/{capacityProduct}/export',    [CapacityAtlasController::class, 'exportData'])->whereNumber('capacityProduct')->name('capacity-atlas.export');

    // "Get every plant and figure" leads from the public Capacity Atlas pages
    Route::get('/capacity-atlas-leads',              [CapacityAtlasController::class, 'leads'])->name('capacity-atlas-leads.index');
    Route::post('/capacity-atlas-leads/bulk-delete', [CapacityAtlasController::class, 'bulkDestroyLeads'])->name('capacity-atlas-leads.bulk_delete');
    Route::post('/capacity-atlas-leads/bulk-status', [CapacityAtlasController::class, 'bulkStatusLeads'])->name('capacity-atlas-leads.bulk_status');
    Route::get('/capacity-atlas-leads/export',       [CapacityAtlasController::class, 'exportLeads'])->name('capacity-atlas-leads.export');
    Route::put('/capacity-atlas-leads/{lead}',       [CapacityAtlasController::class, 'updateLead'])->whereNumber('lead')->name('capacity-atlas-leads.update');
    Route::delete('/capacity-atlas-leads/{lead}',    [CapacityAtlasController::class, 'destroyLead'])->whereNumber('lead')->name('capacity-atlas-leads.destroy');
});
