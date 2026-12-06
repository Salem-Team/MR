<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KPITask extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'kpi_tasks';

    protected static function booted(): void
    {
        static::creating(function (KPITask $row) {
            if (empty($row->tenant_id) && $row->kpi_id) {
                $row->tenant_id = KPI::query()->whereKey($row->kpi_id)->value('tenant_id');
            }
        });
    }

    protected $fillable = [
        'tenant_id',
        'kpi_id',
        'task_id',
        'task_name',
        'is_completed',
        'completed_at',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'completed_at' => 'date',
    ];

    /**
     * Get the KPI this task belongs to
     */
    public function kpi(): BelongsTo
    {
        return $this->belongsTo(KPI::class, 'kpi_id');
    }

    /**
     * Get the task (if linked)
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Get the user who created this KPI task
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get task name (from linked task or manual name)
     */
    public function getTaskNameAttribute($value): string
    {
        if ($this->task) {
            return $this->task->name;
        }

        return $value ?? '';
    }

    /**
     * Mark task as completed
     */
    public function markAsCompleted($notes = null): void
    {
        $this->update([
            'is_completed' => true,
            'completed_at' => now(),
            'notes' => $notes ?? $this->notes,
        ]);
    }

    /**
     * Mark task as incomplete
     */
    public function markAsIncomplete(): void
    {
        $this->update([
            'is_completed' => false,
            'completed_at' => null,
        ]);
    }

    /**
     * Scope for completed tasks
     */
    public function scopeCompleted($query)
    {
        return $query->where('is_completed', true);
    }

    /**
     * Scope for incomplete tasks
     */
    public function scopeIncomplete($query)
    {
        return $query->where('is_completed', false);
    }
}
