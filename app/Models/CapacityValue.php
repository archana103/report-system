<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Capacity and production of one plant in one year. */
class CapacityValue extends Model
{
    public $timestamps = false;

    protected $fillable = ['capacity_product_id', 'capacity_plant_id', 'year', 'capacity', 'production', 'note'];

    protected $casts = ['year' => 'integer', 'capacity' => 'float', 'production' => 'float'];

    public function plant()
    {
        return $this->belongsTo(CapacityPlant::class, 'capacity_plant_id');
    }
}
