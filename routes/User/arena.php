<?php

use App\Http\Controllers\Frontend\ArenaController;

Route::get('/arena', [ArenaController::class, 'index'])->name('arena.index');
Route::post('/arena/request', [ArenaController::class, 'requestAccess'])->middleware('throttle:forms')->name('arena.request');
Route::get('/arena/{slug}', [ArenaController::class, 'show'])->where('slug', '[A-Za-z0-9\-_]+')->name('arena.show');
