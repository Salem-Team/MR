<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ترحيل شهر من أقساط سلفة. المعتمد (approved) وحده لا يُخصم فيه؛ pending و rejected طلبات بلا أثر. */
class SalaryAdvancePostponement extends Model
{
    protected $fillable = ['salary_advance_request_id', 'month', 'year', 'created_by', 'status', 'reason', 'rejection_reason', 'decided_by', 'decided_at'];
}
