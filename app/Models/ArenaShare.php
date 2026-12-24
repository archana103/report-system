<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArenaShare extends Model
{
    public $timestamps = false;

    protected $fillable = ['arena_market_id', 'year', 'company', 'company_group', 'hq_country', 'share'];

    protected $casts = ['year' => 'integer', 'share' => 'float'];

    public function market()
    {
        return $this->belongsTo(ArenaMarket::class, 'arena_market_id');
    }
}
