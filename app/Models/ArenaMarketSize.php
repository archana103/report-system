<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArenaMarketSize extends Model
{
    public $timestamps = false;

    protected $fillable = ['arena_market_id', 'year', 'size'];

    protected $casts = ['year' => 'integer', 'size' => 'float'];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
