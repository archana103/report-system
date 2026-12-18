<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TradeMonthlyValue extends Model
{
    public $timestamps = false;

    protected $fillable = ['trade_dataset_id', 'month', 'flow', 'hs_code', 'product', 'unit', 'value_usd', 'quantity'];

    protected $casts = ['month' => 'date', 'value_usd' => 'float', 'quantity' => 'float'];
}
