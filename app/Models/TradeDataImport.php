<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TradeDataImport extends Model
{
    protected $fillable = [
        'trade_dataset_id', 'original_filename', 'storage_path', 'status',
        'monthly_rows', 'partner_rows', 'shipment_rows', 'uploaded_by',
    ];

    public function dataset()
    {
        return $this->belongsTo(TradeDataset::class, 'trade_dataset_id');
    }
}
