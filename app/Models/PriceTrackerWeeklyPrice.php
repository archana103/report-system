<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceTrackerWeeklyPrice extends Model
{
    protected $fillable = [
        'price_tracker_region_series_id',
        'week_start',
        'price_usd',
        'growth_rate_percentage',
    ];

    protected $casts = [
        'week_start'             => 'date',
        'price_usd'              => 'decimal:4',
        'growth_rate_percentage' => 'decimal:4',
    ];

    public function regionSeries()
    {
        return $this->belongsTo(PriceTrackerRegionSeries::class, 'price_tracker_region_series_id');
    }
}
