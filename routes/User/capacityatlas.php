<?php

use App\Http\Controllers\Frontend\CapacityAtlasController;

Route::get('/capacity-atlas', [CapacityAtlasController::class, 'index'])->name('capacity-atlas.index');
Route::post('/capacity-atlas/request', [CapacityAtlasController::class, 'requestAccess'])->middleware('throttle:forms')->name('capacity-atlas.request');
Route::get('/capacity-atlas/{slug}', [CapacityAtlasController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('capacity-atlas.show');
