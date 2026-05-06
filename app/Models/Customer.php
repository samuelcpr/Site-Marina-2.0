<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'customers';
    public $timestamps = false;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password_hash',
        'consent_lgpd',
        'marketing_opt_in',
        'chat_archived',
        'loyalty_points',
    ];

    protected $casts = [
        'consent_lgpd' => 'boolean',
        'marketing_opt_in' => 'boolean',
        'chat_archived' => 'boolean',
        'loyalty_points' => 'integer',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }
}
