<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TradePartnerValue extends Model
{
    public $timestamps = false;

    protected $fillable = ['trade_dataset_id', 'flow', 'hs_code', 'product', 'partner_iso', 'partner_country', 'value_usd'];

    protected $casts = ['value_usd' => 'float'];
}
