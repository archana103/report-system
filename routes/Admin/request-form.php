<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\RequestFormController;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/request-form', [RequestFormController::class, 'index'])->name('request_forms.index');
    Route::post('/request-form/bulk-delete', [RequestFormController::class, 'bulkDestroy'])->name('request_forms.bulk_delete');
    Route::post('/request-form/bulk-status', [RequestFormController::class, 'bulkStatus'])->name('request_forms.bulk_status');
    Route::patch('/request-form/{id}/status', [RequestFormController::class, 'updateStatus'])->name('request_forms.status');
    Route::delete('/request-form/{id}', [RequestFormController::class, 'destroy'])->name('request_forms.destroy');
});
