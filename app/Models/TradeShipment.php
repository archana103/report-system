<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TradeShipment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'trade_dataset_id', 'record_id', 'shipment_date', 'flow', 'hs_code', 'product', 'partner_iso', 'partner_country',
        'port', 'buyer', 'supplier', 'quantity', 'unit', 'unit_value_usd', 'value_usd', 'mode',
    ];

    protected $casts = ['shipment_date' => 'date', 'quantity' => 'float', 'unit_value_usd' => 'float', 'value_usd' => 'float'];
}
