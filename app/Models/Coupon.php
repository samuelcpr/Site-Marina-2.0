<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $table = 'coupons';
    public $timestamps = false;

    protected $fillable = [
        'code',
        'type',
        'value',
        'active',
        'starts_at',
        'ends_at',
    ];
}
