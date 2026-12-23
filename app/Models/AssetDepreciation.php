<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssetDepreciation extends Model
{
    protected $fillable = ['asset_id', 'period', 'amount', 'journal_entry_id'];

    protected $casts = ['amount' => 'decimal:2'];
}
