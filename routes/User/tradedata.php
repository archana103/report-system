<?php

use App\Http\Controllers\Frontend\TradeDataController;

Route::get('/trade-data', [TradeDataController::class, 'index'])->name('trade-data.index');
Route::post('/trade-data/request', [TradeDataController::class, 'requestAccess'])->middleware('throttle:forms')->name('trade-data.request');
Route::get('/trade-data/{slug}/shipments', [TradeDataController::class, 'shipments'])->where('slug', '[A-Za-z0-9\-_]+')->middleware('throttle:data-api')->name('trade-data.shipments');
Route::get('/trade-data/{slug}', [TradeDataController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('trade-data.show');
