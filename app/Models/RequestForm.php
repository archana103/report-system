<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestForm extends Model
{
    protected $fillable = [
        'name',
        'email',
        'usage',
        'phone',
        'subject',
        'specific_research_requirement',
        'report_name',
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
