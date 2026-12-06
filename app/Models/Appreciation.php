<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Appreciation extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'award_type_id',
        'award_name',
        'description',
        'value',
        'award_date',
        'awarded_by',
        'achievement',
        'notes',
        'certificate_path',
        'is_public',
    ];

    protected $casts = [
        'award_date' => 'date',
        'value' => 'decimal:2',
        'is_public' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function awardType(): BelongsTo
    {
        return $this->belongsTo(AwardType::class);
    }

    public function awardedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopeForYear($query, $year)
    {
        return $query->whereYear('award_date', $year);
    }

    public function scopeForMonth($query, $year, $month)
    {
        return $query->whereYear('award_date', $year)
            ->whereMonth('award_date', $month);
    }

    /**
     * Get certificate download URL
     */
    public function getCertificateUrlAttribute(): ?string
    {
        if (! $this->certificate_path) {
            return null;
        }

        return Storage::disk('public')->url($this->certificate_path);
    }

    /**
     * Check if appreciation has certificate
     */
    public function hasCertificate(): bool
    {
        return ! empty($this->certificate_path) && Storage::disk('public')->exists($this->certificate_path);
    }

    /**
     * Get formatted award value
     */
    public function getFormattedValueAttribute(): string
    {
        if ((float) $this->value > 0) {
            return number_format((float) $this->value, 2).' EGP';
        }

        return 'N/A';
    }

    /**
     * Get appreciation summary for display
     */
    public function getSummary(): array
    {
        return [
            'id' => $this->id,
            'award_name' => $this->award_name,
            'award_type' => $this->awardType->name,
            'recipient' => $this->user->name,
            'awarded_by' => $this->awardedBy->name,
            'award_date' => $this->award_date->format('Y-m-d'),
            'value' => $this->value,
            'formatted_value' => $this->formatted_value,
            'has_certificate' => $this->hasCertificate(),
            'is_public' => $this->is_public,
            'achievement' => $this->achievement,
        ];
    }

    /**
     * Get user's total appreciations for a period
     */
    public static function getUserTotal($userId, $year = null, $month = null): array
    {
        $query = static::where('user_id', $userId);

        if ($year) {
            $query->whereYear('award_date', $year);
        }

        if ($month) {
            $query->whereMonth('award_date', $month);
        }

        return [
            'total_count' => $query->count(),
            'total_value' => $query->sum('value'),
            'public_count' => $query->where('is_public', true)->count(),
            'with_certificate' => $query->whereNotNull('certificate_path')->count(),
        ];
    }

    /**
     * Get top performers for a period
     */
    public static function getTopPerformers($year = null, $limit = 10): array
    {
        $year = $year ?? now()->year;

        return static::select('user_id')
            ->selectRaw('COUNT(*) as total_appreciations')
            ->selectRaw('SUM(value) as total_value')
            ->whereYear('award_date', $year)
            ->with('user:id,name,employee_code')
            ->groupBy('user_id')
            ->orderByDesc('total_appreciations')
            ->orderByDesc('total_value')
            ->limit($limit)
            ->get()
            ->map(function ($item) {
                return [
                    'user_id' => $item->user_id,
                    'name' => $item->user->name,
                    'employee_code' => $item->user->employee_code,
                    'total_appreciations' => $item->total_appreciations,
                    'total_value' => $item->total_value,
                ];
            })
            ->toArray();
    }
}
