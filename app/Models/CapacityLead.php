<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Get every plant and figure" form on the Capacity Atlas pages. */
class CapacityLead extends Model
{
    protected $fillable = [
        'capacity_product_id', 'full_name', 'work_email', 'company', 'phone', 'country', 'subject',
        'requirement', 'consent_at', 'status', 'admin_notes',
    ];

    protected $casts = ['consent_at' => 'datetime'];

    public static array $statuses = [
        'new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'converted' => 'Converted', 'closed' => 'Closed',
    ];

    public static array $subjects = [
        'Request full plant data', 'Request sample', 'Ask for pricing', 'Add my product to Capacity Atlas',
    ];

    public function product()
    {
        return $this->belongsTo(CapacityProduct::class, 'capacity_product_id');
    }
}
