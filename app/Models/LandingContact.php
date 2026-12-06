<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LandingContact extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'message',
    ];
}
