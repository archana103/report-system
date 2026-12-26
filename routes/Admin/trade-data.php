<?php

use App\Http\Controllers\Admin\TradeDataController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {

    // Upload format (must stay above the {tradeDataset} routes)
    Route::get('/trade-datasets/template', [TradeDataController::class, 'template'])->name('trade-datasets.template');

    // Uploaded workbooks, downloaded back from S3
    Route::get('/trade-data-imports/{import}/download', [TradeDataController::class, 'downloadImport'])->whereNumber('import')->name('trade-data-imports.download');

    // Leads from the "Request full access" form
    Route::get('/trade-data-leads',            [TradeDataController::class, 'leads'])->name('trade-data-leads.index');
    Route::post('/trade-data-leads/bulk-delete', [TradeDataController::class, 'bulkDestroyLeads'])->name('trade-data-leads.bulk_delete');
    Route::post('/trade-data-leads/bulk-status', [TradeDataController::class, 'bulkStatusLeads'])->name('trade-data-leads.bulk_status');
    Route::get('/trade-data-leads/export',     [TradeDataController::class, 'exportLeads'])->name('trade-data-leads.export');
    Route::put('/trade-data-leads/{lead}',     [TradeDataController::class, 'updateLead'])->whereNumber('lead')->name('trade-data-leads.update');
    Route::delete('/trade-data-leads/{lead}',  [TradeDataController::class, 'destroyLead'])->whereNumber('lead')->name('trade-data-leads.destroy');

    // Datasets
    Route::get('/trade-datasets',                          [TradeDataController::class, 'index'])->name('trade-datasets.index');
    Route::get('/trade-datasets/create',                   [TradeDataController::class, 'create'])->name('trade-datasets.create');
    Route::post('/trade-datasets',                         [TradeDataController::class, 'store'])->name('trade-datasets.store');
    Route::get('/trade-datasets/{tradeDataset}/edit',      [TradeDataController::class, 'edit'])->whereNumber('tradeDataset')->name('trade-datasets.edit');
    Route::put('/trade-datasets/{tradeDataset}',           [TradeDataController::class, 'update'])->whereNumber('tradeDataset')->name('trade-datasets.update');
    Route::delete('/trade-datasets/{tradeDataset}',        [TradeDataController::class, 'destroy'])->whereNumber('tradeDataset')->name('trade-datasets.destroy');
    Route::post('/trade-datasets/{tradeDataset}/toggle',   [TradeDataController::class, 'toggleActive'])->whereNumber('tradeDataset')->name('trade-datasets.toggle');
    Route::get('/trade-datasets/{tradeDataset}/export',    [TradeDataController::class, 'exportData'])->whereNumber('tradeDataset')->name('trade-datasets.export');
});
