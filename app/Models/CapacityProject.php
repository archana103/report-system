<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A new plant, expansion, closure ... at a plant (Projects sheet). */
class CapacityProject extends Model
{
    public $timestamps = false;

    protected $fillable = ['capacity_product_id', 'capacity_plant_id', 'year', 'project_type', 'capacity_change', 'project_status', 'note'];

    protected $casts = ['year' => 'integer', 'capacity_change' => 'float'];

    public function plant()
    {
        return $this->belongsTo(CapacityPlant::class, 'capacity_plant_id');
    }
}
