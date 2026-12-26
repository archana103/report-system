<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\ContactUsController;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/contact-us', [ContactUsController::class, 'index'])->name('contact_us.index');
    Route::post('/contact-us/bulk-delete', [ContactUsController::class, 'bulkDestroy'])->name('contact_us.bulk_delete');
    Route::post('/contact-us/bulk-status', [ContactUsController::class, 'bulkStatus'])->name('contact_us.bulk_status');
    Route::patch('/contact-us/{id}/status', [ContactUsController::class, 'updateStatus'])->name('contact_us.status');
    Route::delete('/contact-us/{id}', [ContactUsController::class, 'destroy'])->name('contact_us.destroy');
});
