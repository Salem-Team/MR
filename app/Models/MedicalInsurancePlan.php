<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MedicalInsurancePlan extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'monthly_cost', 'employee_share'];

    protected $casts = ['monthly_cost' => 'float', 'employee_share' => 'float'];
}
