<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScaleProduct extends Model
{
    protected $fillable = ['product_id', 'mass_unit'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
