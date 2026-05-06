<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShippingMethod extends Model
{
    protected $table = 'shipping_methods';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'price',
        'active',
    ];
}
