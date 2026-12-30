<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplicant extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['new', 'screening', 'interview', 'offer', 'hired', 'rejected'];

    protected $fillable = ['tenant_id', 'job_opening_id', 'name', 'phone', 'email', 'cv_path', 'notes', 'status', 'date_of_birth', 'gender', 'marital_status', 'experience_years'];

    protected $casts = ['date_of_birth' => 'date:Y-m-d'];

    protected $attributes = ['status' => 'new'];

    /** مسار السيرة على القرص الخاص لا يخرج للواجهة */
    protected $hidden = ['cv_path'];

    protected $appends = ['has_cv'];

    public function getHasCvAttribute(): bool
    {
        return (bool) $this->cv_path;
    }

    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(JobApplicantStatusLog::class, 'applicant_id');
    }
}
