<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Request full access" form on the Trade Data pages. */
class TradeDataLead extends Model
{
    protected $fillable = [
        'trade_dataset_id', 'full_name', 'work_email', 'company', 'phone', 'country', 'usage', 'subject',
        'hs_interest', 'requirement', 'viewed_hs', 'viewed_flow', 'consent_at', 'status', 'admin_notes',
    ];

    protected $casts = ['consent_at' => 'datetime'];

    // Same follow-up steps as price tracker leads
    public static array $statuses = [
        'new'       => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'converted' => 'Converted',
        'closed'    => 'Closed',
    ];

    // Options of the "Select subject" field on the website form
    public static array $subjects = [
        'Request full dataset',
        'Request sample export',
        'Ask for pricing',
        'Custom HS code and country pack',
    ];

    public function dataset()
    {
        return $this->belongsTo(TradeDataset::class, 'trade_dataset_id');
    }
}
