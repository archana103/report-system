<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CapacityImport extends Model
{
    protected $fillable = ['capacity_product_id', 'original_filename', 'storage_path', 'plant_rows', 'value_rows', 'project_rows', 'uploaded_by'];

    public function product()
    {
        return $this->belongsTo(CapacityProduct::class, 'capacity_product_id');
    }
}
