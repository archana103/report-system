<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class PriceTrackerMonthlyPrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'price_tracker_region_series_id',
        'month',
        'price_usd',
        'growth_rate_percentage',
    ];

    protected $casts = [
        'month'                   => 'date',
        'price_usd'               => 'decimal:4',
        'growth_rate_percentage'  => 'decimal:4',
    ];

    public function regionSeries()
    {
        return $this->belongsTo(PriceTrackerRegionSeries::class, 'price_tracker_region_series_id');
    }

    // Normalize an input like "2026-09" or "2026-9" to a date string "2026-09-01"
    public static function normalizeMonth(string $value): string
    {
        // Accept YYYY-MM or YYYY-M
        if (preg_match('/^(\d{4})-(\d{1,2})$/', trim($value), $m)) {
            return sprintf('%04d-%02d-01', (int)$m[1], (int)$m[2]);
        }
        // Accept a full date
        try {
            return Carbon::parse($value)->startOfMonth()->toDateString();
        } catch (\Exception $e) {
            throw new \InvalidArgumentException("Invalid month value: {$value}");
        }
    }

    // Free data: every month up to and including the current month
    public function scopePublic($query)
    {
        return $query->where('month', '<=', now()->endOfMonth()->toDateString());
    }

    // Locked data: every month after the current month (shown only after the visitor fills the form)
    public function scopeLocked($query)
    {
        return $query->where('month', '>', now()->endOfMonth()->toDateString());
    }

    public function getIsLockedAttribute(): bool
    {
        return $this->month && $this->month->gt(now()->endOfMonth());
    }
}
