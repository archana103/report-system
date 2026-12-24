<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Request full data" form on the Arena pages. */
class ArenaLead extends Model
{
    protected $fillable = [
        'arena_market_id', 'full_name', 'work_email', 'company', 'phone', 'country', 'subject',
        'requirement', 'consent_at', 'status', 'admin_notes',
    ];

    protected $casts = ['consent_at' => 'datetime'];

    public static array $statuses = [
        'new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'converted' => 'Converted', 'closed' => 'Closed',
    ];

    public static array $subjects = [
        'Request full market data', 'Request sample', 'Ask for pricing', 'Add my market to Arena',
    ];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
