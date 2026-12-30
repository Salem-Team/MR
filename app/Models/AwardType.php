<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AwardType extends Model
{
    use BelongsToTenant, HasFactory;

    /**
     * Default icon/color per category type for consistent UI/UX.
     *
     * @var array<string, array{icon:string,color:string,label_ar:string}>
     */
    public const TYPE_META = [
        'recognition' => ['icon' => 'tabler-heart-handshake', 'color' => '#1C75BC', 'label_ar' => 'تقدير / شكر'],
        'achievement' => ['icon' => 'tabler-rosette-discount-check', 'color' => '#7367F0', 'label_ar' => 'إنجاز'],
        'performance' => ['icon' => 'tabler-chart-line', 'color' => '#0EA5E9', 'label_ar' => 'أداء'],
        'bonus' => ['icon' => 'tabler-cash', 'color' => '#16A34A', 'label_ar' => 'مكافأة مالية'],
        'incentive' => ['icon' => 'tabler-target-arrow', 'color' => '#10B981', 'label_ar' => 'حافز'],
        'monetary' => ['icon' => 'tabler-currency-dollar', 'color' => '#22C55E', 'label_ar' => 'نقدي'],
        'gift' => ['icon' => 'tabler-gift', 'color' => '#F59E0B', 'label_ar' => 'هدية'],
        'certificate' => ['icon' => 'tabler-certificate', 'color' => '#F97316', 'label_ar' => 'شهادة'],
        'trophy' => ['icon' => 'tabler-trophy', 'color' => '#EAB308', 'label_ar' => 'كأس / درع'],
    ];

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'description',
        'type',
        'default_amount',
        'icon',
        'color',
        'is_active',
    ];

    protected $casts = [
        'default_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function appreciations(): HasMany
    {
        return $this->hasMany(Appreciation::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name_ar ?? $this->name;
    }

    public static function defaultIconForType(string $type): string
    {
        return self::TYPE_META[$type]['icon'] ?? 'tabler-award';
    }

    public static function defaultColorForType(string $type): string
    {
        return self::TYPE_META[$type]['color'] ?? '#1C75BC';
    }

    /**
     * Get award type statistics
     */
    public function getStatistics($year = null): array
    {
        $year = $year ?? now()->year;

        $query = $this->appreciations()->whereYear('award_date', $year);

        return [
            'total_awards' => $query->count(),
            'total_value' => $query->sum('value'),
            'unique_recipients' => $query->distinct('user_id')->count(),
            'average_value' => $query->avg('value') ?? 0,
            'year' => $year,
        ];
    }

    /**
     * Get monthly distribution of awards
     */
    public function getMonthlyDistribution($year = null): array
    {
        $year = $year ?? now()->year;

        $awards = $this->appreciations()
            ->whereYear('award_date', $year)
            ->selectRaw('substr(CAST(award_date AS CHAR(10)), 6, 2) as month, COUNT(*) as count, SUM(value) as total_value')
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $distribution = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthData = $awards->firstWhere('month', $i);
            $distribution[] = [
                'month' => $i,
                'month_name' => date('F', mktime(0, 0, 0, $i, 1)),
                'count' => $monthData ? $monthData->count : 0,
                'total_value' => $monthData ? $monthData->total_value : 0,
            ];
        }

        return $distribution;
    }

    /**
     * Check if award type is monetary
     */
    public function isMonetary(): bool
    {
        return in_array($this->type, ['bonus', 'incentive', 'monetary']);
    }

    /**
     * Check if award type requires certificate
     */
    public function requiresCertificate(): bool
    {
        return in_array($this->type, ['certificate', 'achievement', 'recognition']);
    }
}
