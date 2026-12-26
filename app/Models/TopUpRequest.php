<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TopUpRequest extends Model
{
    protected $fillable = ['user_id', 'amount', 'reference', 'status'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
