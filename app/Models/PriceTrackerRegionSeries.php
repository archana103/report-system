<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PriceTrackerRegionSeries extends Model
{
    use HasFactory;

    protected $fillable = [
        'price_tracker_id',
        'region',
        'country',
        'drivers',
        'is_active',
    ];

    protected $casts = [
        'drivers'   => 'array',
        'is_active' => 'boolean',
    ];

    public function tracker()
    {
        return $this->belongsTo(PriceTracker::class, 'price_tracker_id');
    }

    public function monthlyPrices()
    {
        return $this->hasMany(PriceTrackerMonthlyPrice::class)->orderBy('month');
    }

    public function weeklyPrices()
    {
        return $this->hasMany(PriceTrackerWeeklyPrice::class, 'price_tracker_region_series_id')->orderBy('week_start');
    }

    public function imports()
    {
        return $this->hasMany(PriceTrackerImport::class);
    }

    public function leads()
    {
        return $this->hasMany(PriceTrackerLead::class);
    }

    public function getRegionLabelAttribute(): string
    {
        return PriceTracker::regionLabel($this->region);
    }

    // Drivers as a parsed array (one per line from textarea input)
    public function setDriversFromText(string $text): void
    {
        $this->drivers = array_values(
            array_filter(array_map('trim', explode("\n", $text)))
        );
    }

    public function getDriversAsText(): string
    {
        return implode("\n", $this->drivers ?? []);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
