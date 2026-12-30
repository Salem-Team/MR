<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** شهر رحّلته الموارد البشرية من أقساط سلفة: لا يُخصم ولا يُسدَّد فيه. */
class SalaryAdvancePostponement extends Model
{
    protected $fillable = ['salary_advance_request_id', 'month', 'year', 'created_by'];
}
