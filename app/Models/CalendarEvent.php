<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CalendarEvent extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'meeting_type',
        'title',
        'description',
        'type',
        'start_date',
        'end_date',
        'color',
        'all_day',
        'location',
        'user_id',
        'client_document_id',
        'attendees',
        'notes',
        'is_recurring',
        'recurrence_pattern',
        'recurrence_end_date',
        'is_public',
    ];

    protected $casts = [
        'start_date' => 'datetime',
        'end_date' => 'datetime',
        'recurrence_end_date' => 'date',
        'all_day' => 'boolean',
        'is_recurring' => 'boolean',
        'is_public' => 'boolean',
        'attendees' => 'array',
    ];

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes
    public function scopeForDate($query, $date)
    {
        return $query->whereDate('start_date', $date);
    }

    public function scopeForMonth($query, $year, $month)
    {
        return $query->whereYear('start_date', $year)
            ->whereMonth('start_date', $month);
    }

    public function scopeForYear($query, $year)
    {
        return $query->whereYear('start_date', $year);
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId)
            ->orWhere('is_public', true)
            ->orWhereJsonContains('attendees', $userId);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeUpcoming($query)
    {
        return $query->where('start_date', '>=', now());
    }

    public function scopePast($query)
    {
        return $query->where('end_date', '<', now());
    }

    // Accessors
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'meeting' => 'اجتماع',
            'project' => 'مشروع',
            'task' => 'مهمة',
            'reminder' => 'تذكير',
            'holiday' => 'عطلة',
            'other' => 'أخرى',
            default => $this->type,
        };
    }

    public function getDurationAttribute(): int
    {
        return $this->start_date->diffInMinutes($this->end_date);
    }

    public function getIsPastAttribute(): bool
    {
        return $this->end_date->isPast();
    }

    public function getIsUpcomingAttribute(): bool
    {
        return $this->start_date->isFuture();
    }

    public function getIsTodayAttribute(): bool
    {
        return $this->start_date->isToday();
    }
}
