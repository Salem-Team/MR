<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** موقع عمل: لا يسجّل موظفه الحضور أو الانصراف إلا من داخل نطاقه. */
class WorkSite extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** أقصى سماح لخطأ GPS بالمتر؛ الدقة يرسلها الجهاز فلا يُعتمد عليها بلا سقف. */
    private const MAX_ACCURACY_SLACK = 50;

    protected $fillable = ['tenant_id', 'name', 'lat', 'lng', 'radius', 'project_id'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'radius' => 'integer'];

    public function employees(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function extraEmployees(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** ساعات الحضور في الموقع تُحمَّل على مركز تكلفة هذا المشروع. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** أحد مواقع الموظف المحددة، وإلا أقرب موقع يغطي النقطة (موظف يتنقل بين المواقع). */
    public static function forPunch(User $user, float $lat, float $lng, float $accuracy = 0, ?string $date = null): ?self
    {
        return static::query()->where('tenant_id', $user->tenant_id)
            ->when($user->allowedWorkSiteIds($date), fn ($q, $ids) => $q->whereKey($ids))->get()
            ->filter(fn (self $s) => $s->covers($lat, $lng, $accuracy))
            ->sortBy(fn (self $s) => $s->distanceTo($lat, $lng))->first();
    }

    public function distanceTo(float $lat, float $lng): float
    {
        $dLat = deg2rad($lat - $this->lat);
        $dLng = deg2rad($lng - $this->lng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->lat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return 6371000 * 2 * asin(min(1, sqrt($a)));
    }

    public function covers(float $lat, float $lng, float $accuracy = 0): bool
    {
        return $this->distanceTo($lat, $lng) <= $this->radius + min(max($accuracy, 0), self::MAX_ACCURACY_SLACK);
    }
}
