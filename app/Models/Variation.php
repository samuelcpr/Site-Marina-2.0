<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Variation extends Model
{
    protected $table = 'variations';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'type',
        'price_delta',
        'active',
    ];

    protected $casts = [
        'price_delta' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_variations');
    }
}
