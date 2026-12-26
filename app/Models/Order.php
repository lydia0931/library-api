<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUS_PREPARING = 'preparing';
    public const STATUS_SENT = 'sent';
    public const STATUS_RECEIVED = 'received';

    public const NEXT_STATUS = [
        self::STATUS_PREPARING => self::STATUS_SENT,
        self::STATUS_SENT      => self::STATUS_RECEIVED,
    ];

    protected $fillable = [
        'user_id', 'total', 'status', 'payment_status', 'payment_method',
        'payment_info', 'address', 'latitude', 'longitude',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
}