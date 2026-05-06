<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Driver extends Model
{
    protected $table = 'drivers';
    public $timestamps = true;

    protected $fillable = [
        'name',
        'phone',
        'vehicle',
        'commission_rate',
        'online',
        'active',
        'password_hash',
    ];

    protected $casts = [
        'commission_rate' => 'decimal:2',
        'online' => 'boolean',
        'active' => 'boolean',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'driver_id');
    }

    public function activeOrders()
    {
        return $this->orders()->whereIn('status', ['saiu_para_entrega']);
    }
}