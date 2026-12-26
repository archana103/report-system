<?php

use App\Http\Controllers\Admin\ArenaController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {

    // Upload format and report picker (must stay above the {arenaMarket} routes)
    Route::get('/arena/template',        [ArenaController::class, 'template'])->name('arena.template');
    Route::get('/arena/report-search',   [ArenaController::class, 'reportSearch'])->name('arena.report-search');
    Route::get('/arena-imports/{import}/download', [ArenaController::class, 'downloadImport'])->whereNumber('import')->name('arena-imports.download');

    // Markets
    Route::get('/arena',                          [ArenaController::class, 'index'])->name('arena.index');
    Route::get('/arena/create',                   [ArenaController::class, 'create'])->name('arena.create');
    Route::post('/arena',                         [ArenaController::class, 'store'])->name('arena.store');
    Route::get('/arena/{arenaMarket}/edit',       [ArenaController::class, 'edit'])->whereNumber('arenaMarket')->name('arena.edit');
    Route::put('/arena/{arenaMarket}',            [ArenaController::class, 'update'])->whereNumber('arenaMarket')->name('arena.update');
    Route::delete('/arena/{arenaMarket}',         [ArenaController::class, 'destroy'])->whereNumber('arenaMarket')->name('arena.destroy');
    Route::post('/arena/{arenaMarket}/toggle',    [ArenaController::class, 'toggleActive'])->whereNumber('arenaMarket')->name('arena.toggle');
    Route::get('/arena/{arenaMarket}/export',     [ArenaController::class, 'exportData'])->whereNumber('arenaMarket')->name('arena.export');

    // "Request full data" leads from the public Arena pages
    Route::get('/arena-leads',             [ArenaController::class, 'leads'])->name('arena-leads.index');
    Route::post('/arena-leads/bulk-delete', [ArenaController::class, 'bulkDestroyLeads'])->name('arena-leads.bulk_delete');
    Route::post('/arena-leads/bulk-status', [ArenaController::class, 'bulkStatusLeads'])->name('arena-leads.bulk_status');
    Route::get('/arena-leads/export',      [ArenaController::class, 'exportLeads'])->name('arena-leads.export');
    Route::put('/arena-leads/{lead}',      [ArenaController::class, 'updateLead'])->whereNumber('lead')->name('arena-leads.update');
    Route::delete('/arena-leads/{lead}',   [ArenaController::class, 'destroyLead'])->whereNumber('lead')->name('arena-leads.destroy');
});
