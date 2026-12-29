<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A factory (plant) of a Capacity Atlas product. */
class CapacityPlant extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'capacity_product_id', 'plant_code', 'name', 'company', 'company_group', 'country', 'region', 'city',
        'latitude', 'longitude', 'status', 'start_year', 'technology', 'notes',
    ];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'start_year' => 'integer'];

    public function product()
    {
        return $this->belongsTo(CapacityProduct::class, 'capacity_product_id');
    }

    public function values()
    {
        return $this->hasMany(CapacityValue::class)->orderBy('year');
    }
}
