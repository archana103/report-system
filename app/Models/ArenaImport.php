<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArenaImport extends Model
{
    protected $fillable = ['arena_market_id', 'original_filename', 'storage_path', 'share_rows', 'years', 'uploaded_by'];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
