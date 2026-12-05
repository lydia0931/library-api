<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $fillable = [
        'name', 'category_id', 'author', 'quantity', 'price', 'description',
    ];
}