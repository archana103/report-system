<?php

use App\Http\Controllers\Frontend\PriceTrackerController;

Route::get('/price-tracker', [PriceTrackerController::class, 'index'])->name('price-tracker.index');
Route::post('/price-tracker/unlock', [PriceTrackerController::class, 'unlock'])->middleware('throttle:forms')->name('price-tracker.unlock');
Route::post('/price-tracker/alert', [PriceTrackerController::class, 'alert'])->middleware('throttle:forms')->name('price-tracker.alert');
Route::post('/price-tracker/request', [PriceTrackerController::class, 'requestPrices'])->middleware('throttle:forms')->name('price-tracker.request');
Route::get('/price-tracker/alerts/{lead}/stop', [PriceTrackerController::class, 'stopAlert'])->middleware('signed')->name('price-tracker.alert.stop');
// Small pieces for the page script (must stay above the {slug} route)
Route::get('/price-tracker/api/list', [PriceTrackerController::class, 'listJson'])->middleware('throttle:data-api')->name('price-tracker.list');
Route::get('/price-tracker/api/data/{slug}', [PriceTrackerController::class, 'dataJson'])->where('slug', '[A-Za-z0-9\-_]+')->middleware('throttle:data-api')->name('price-tracker.data');
Route::get('/price-tracker/{slug}', [PriceTrackerController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('price-tracker.show');
