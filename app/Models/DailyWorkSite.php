<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** لوكيشن يوم بعينه: يحل محل مواقع الموظف الدائمة في ذلك اليوم فقط. */
class DailyWorkSite extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'user_id', 'work_site_id', 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workSite(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class);
    }
}
