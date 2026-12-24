<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArenaEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['arena_market_id', 'year', 'company', 'event', 'note'];

    protected $casts = ['year' => 'integer'];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
