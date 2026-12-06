<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PriceTrackerImport extends Model
{
    use HasFactory;

    protected $fillable = [
        'price_tracker_region_series_id',
        'original_filename',
        'storage_path',
        'status',
        'total_rows',
        'imported_rows',
        'failed_rows',
        'error_summary',
        'uploaded_by',
    ];

    protected $casts = [
        'error_summary' => 'array',
    ];

    public function regionSeries()
    {
        return $this->belongsTo(PriceTrackerRegionSeries::class, 'price_tracker_region_series_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
