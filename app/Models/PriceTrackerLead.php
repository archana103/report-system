<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PriceTrackerLead extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'work_email',
        'company',
        'price_tracker_id',
        'price_tracker_region_series_id',
        'unlock_context',
        'consent_at',
        'status',
        'admin_notes',
        'alert_rule',
        'alert_active',
        'alert_last_period',
        'alert_last_sent_at',
    ];

    // Follow-up status options shown in admin
    public static array $statuses = [
        'new'       => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'converted' => 'Converted',
        'closed'    => 'Closed',
    ];

    protected $casts = [
        'consent_at' => 'datetime',
        'alert_rule' => 'array',
        'alert_active' => 'boolean',
        'alert_last_sent_at' => 'datetime',
    ];

    /** Price alerts with a condition that are still switched on. */
    public function scopeActiveAlerts($query)
    {
        return $query->where('unlock_context', 'like', 'alert:%')
            ->whereNotNull('alert_rule')
            ->where('alert_active', true);
    }

    public function tracker()
    {
        return $this->belongsTo(PriceTracker::class, 'price_tracker_id');
    }

    public function regionSeries()
    {
        return $this->belongsTo(PriceTrackerRegionSeries::class, 'price_tracker_region_series_id');
    }
}
