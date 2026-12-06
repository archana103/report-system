<?php

use App\Http\Controllers\Frontend\PriceTrackerController;

Route::get('/price-tracker', [PriceTrackerController::class, 'index'])->name('price-tracker.index');
Route::post('/price-tracker/unlock', [PriceTrackerController::class, 'unlock'])->middleware('throttle:10,1')->name('price-tracker.unlock');
Route::post('/price-tracker/alert', [PriceTrackerController::class, 'alert'])->middleware('throttle:10,1')->name('price-tracker.alert');
Route::post('/price-tracker/request', [PriceTrackerController::class, 'requestPrices'])->middleware('throttle:10,1')->name('price-tracker.request');
Route::get('/price-tracker/alerts/{lead}/stop', [PriceTrackerController::class, 'stopAlert'])->middleware('signed')->name('price-tracker.alert.stop');
Route::get('/price-tracker/{slug}', [PriceTrackerController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('price-tracker.show');
