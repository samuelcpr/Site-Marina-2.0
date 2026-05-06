<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $table = 'orders';
    public $timestamps = false;

    protected $fillable = [
        'customer_id',
        'total',
        'delivery_fee',
        'status',
        'payment_method',
        'shipping_method',
        'address',
        'payment_status',
        'delivery_type',
        'driver_name',
        'driver_id',
        'delivery_assigned_at',
        'delivered_at',
        'eta_minutes',
        'eta_updated_at',
        'order_code',
        'cancelled_at',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'eta_minutes' => 'integer',
        'delivery_assigned_at' => 'datetime',
        'delivered_at' => 'datetime',
        'eta_updated_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
}
