<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\BlogRequestController;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/blog-requests', [BlogRequestController::class, 'index'])->name('blog_requests.index');
    Route::post('/blog-requests/bulk-delete', [BlogRequestController::class, 'bulkDestroy'])->name('blog_requests.bulk_delete');
    Route::post('/blog-requests/bulk-status', [BlogRequestController::class, 'bulkStatus'])->name('blog_requests.bulk_status');
    Route::patch('/blog-requests/{id}/status', [BlogRequestController::class, 'updateStatus'])->name('blog_requests.status');
    Route::delete('/blog-requests/{id}', [BlogRequestController::class, 'destroy'])->name('blog_requests.destroy');
});
