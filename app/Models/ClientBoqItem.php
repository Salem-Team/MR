<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientBoqItem extends Model
{
    protected $fillable = ['client_boq_id', 'group_no', 'group_name', 'code', 'description', 'unit', 'qty', 'unit_price', 'sort', 'sub_statement', 'notes', 'extra'];

    protected $casts = ['extra' => 'array'];
}
