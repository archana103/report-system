<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
class ReportList extends Model
{
    use HasFactory;

    protected $fillable = [
        'report_category_id',
        'report_type',
        'name',
        'status',
    ];

    public function reportCategory()
    {
        return $this->belongsTo(ReportCategory::class, 'report_category_id');
    }

    public function reportDetail()
    {
        return $this->hasOne(ReportDetail::class, 'report_list_id');
    }

    public function priceTracker()
    {
        return $this->hasOne(PriceTracker::class, 'report_id');
    }

    // Kept for compatibility; a report has at most one tracker.
    public function priceTrackers()
    {
        return $this->hasMany(PriceTracker::class, 'report_id');
    }
    protected static function booted()
{
    $bumpVersion = function () {
        if (!Cache::has('userview_cache_version')) {
            Cache::forever('userview_cache_version', 1);
        }

        Cache::increment('userview_cache_version');
    };

    static::saved($bumpVersion);
    static::deleted($bumpVersion);
}
}
