<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'color',
        'icon',
    ];

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_tag')
            ->withTimestamps();
    }

    public function scopeByName($query, string $name)
    {
        return $query->where('name', $name);
    }

    public static function getPredefinedTags(): array
    {
        return [
            ['name' => 'bug', 'color' => '#EF4444', 'icon' => 'bug'],
            ['name' => 'feature', 'color' => '#3B82F6', 'icon' => 'star'],
            ['name' => 'urgent', 'color' => '#DC2626', 'icon' => 'exclamation'],
            ['name' => 'improvement', 'color' => '#10B981', 'icon' => 'arrow-up'],
            ['name' => 'documentation', 'color' => '#8B5CF6', 'icon' => 'document'],
            ['name' => 'testing', 'color' => '#F59E0B', 'icon' => 'beaker'],
        ];
    }

    public function getDisplayNameAttribute(): string
    {
        $labels = [
            'bug' => 'خطأ',
            'feature' => 'ميزة',
            'urgent' => 'عاجل',
            'improvement' => 'تحسين',
            'documentation' => 'توثيق',
            'testing' => 'اختبار',
        ];

        return $labels[$this->name] ?? $this->name;
    }
}
