<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectDesignStage extends Model
{
    use BelongsToTenant;

    public const TYPES = [
        'design_2d' => 'تصميمات 2D',
        'design_3d' => 'تصميمات 3D',
        'technical_drawings' => 'اللوحات الفنية',
        'measurements' => 'المقاسات والمعاينات',
    ];

    public const STATUSES = ['not_started', 'in_progress', 'done'];

    protected $fillable = ['tenant_id', 'project_id', 'type', 'status', 'assignee_id', 'due_date'];

    protected $casts = ['due_date' => 'date'];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
