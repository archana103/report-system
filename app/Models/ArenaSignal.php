<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArenaSignal extends Model
{
    public $timestamps = false;

    protected $fillable = ['arena_market_id', 'year', 'price_change', 'import_share', 'note'];

    protected $casts = ['year' => 'integer', 'price_change' => 'float', 'import_share' => 'float'];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
