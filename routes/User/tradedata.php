<?php

use App\Http\Controllers\Frontend\TradeDataController;

Route::get('/trade-data', [TradeDataController::class, 'index'])->name('trade-data.index');
Route::post('/trade-data/request', [TradeDataController::class, 'requestAccess'])->middleware('throttle:10,1')->name('trade-data.request');
Route::get('/trade-data/{slug}/shipments', [TradeDataController::class, 'shipments'])->where('slug', '[A-Za-z0-9\-_]+')->middleware('throttle:120,1')->name('trade-data.shipments');
Route::get('/trade-data/{slug}', [TradeDataController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('trade-data.show');
