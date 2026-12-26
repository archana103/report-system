<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactUs extends Model
{
    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'country',
        'company_name',
        'specific_research_requirement',
        'status'
    ];

    public static array $statuses = [
        'new'       => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'converted' => 'Converted',
        'closed'    => 'Closed',
    ];
}
