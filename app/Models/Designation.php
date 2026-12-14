<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Designation extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'description',
        'level',
        'parent_id',
        'employee_count',
        'responsibilities',
        'requirements',
        'min_salary',
        'max_salary',
        'is_active',
    ];

    protected $casts = [
        'responsibilities' => 'array',
        'requirements' => 'array',
        'is_active' => 'boolean',
        'min_salary' => 'decimal:2',
        'max_salary' => 'decimal:2',
        'employee_count' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'parent_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(Designation::class, 'parent_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(User::class, 'designation_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByLevel($query, $level)
    {
        return $query->where('level', $level);
    }

    public function scopeMain($query)
    {
        return $query->whereNull('parent_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name_ar ?? $this->name;
    }

    public function updateEmployeeCount(): void
    {
        $this->employee_count = $this->employees()->count();
        $this->save();
    }

    /**
     * Check if setting a parent would create a circular reference
     */
    public function wouldCreateCircularReference($parentId): bool
    {
        if (! $parentId || $parentId == $this->id) {
            return false;
        }

        // Get all descendants of this designation
        $descendants = $this->getAllDescendants();

        // If the proposed parent is among descendants, it would create a circular reference
        return $descendants->contains('id', $parentId);
    }

    /**
     * Get all descendants of this designation
     */
    public function getAllDescendants()
    {
        $descendants = collect();

        foreach ($this->children as $child) {
            $descendants->push($child);
            $descendants = $descendants->merge($child->getAllDescendants());
        }

        return $descendants;
    }

    /**
     * Get all ancestors of this designation
     */
    public function getAllAncestors()
    {
        $ancestors = collect();
        $current = $this->parent;

        while ($current) {
            $ancestors->push($current);
            $current = $current->parent;
        }

        return $ancestors;
    }

    /**
     * Check if this designation can be deleted
     */
    public function canBeDeleted(): bool
    {
        return $this->employees()->count() === 0 && $this->children()->count() === 0
            && ! $this->role?->users()->exists();
    }
}
