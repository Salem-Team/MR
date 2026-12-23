<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetAddition extends Model
{
    protected $fillable = ['asset_id', 'added_on', 'amount', 'description', 'user_id'];

    protected $casts = ['added_on' => 'date:Y-m-d', 'amount' => 'decimal:2'];
}
