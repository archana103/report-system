<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\WordImportController;

// Word import panel (reports, blogs, press releases)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/word-import/check-slug', [WordImportController::class, 'checkSlug'])->name('word_import.check_slug');
});
