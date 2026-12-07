<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** إعداد التوزيع التلقائي للعملاء (صف واحد لكل مستأجر). */
class CrmAutoAssignment extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'enabled', 'team_ids', 'user_ids'];

    protected $casts = ['enabled' => 'boolean', 'team_ids' => 'array', 'user_ids' => 'array', 'turn' => 'integer'];

    /** الدور التالي (round robin)، أو null عند التعطيل أو خلو المجموعة. */
    public static function nextAssignee(?int $tenantId): ?int
    {
        return DB::transaction(function () use ($tenantId) {
            $query = static::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('enabled', true);
            // الكتابة أولًا تقفل الصف حتى نهاية المعاملة فلا يأخذ طلبان متزامنان نفس الدور
            if (! (clone $query)->increment('turn')) {
                return null;
            }
            $row = $query->first();
            $pool = $row->pool();

            return $pool ? $pool[($row->turn - 1) % count($pool)] : null;
        });
    }

    /** @return array<int, int> المحدد من الفرق المفعلة والمستخدمين، وإن لم يُحدد شيء فكل الموظفين النشطين */
    public function pool(): array
    {
        $users = User::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $this->tenant_id)->where('status', 'active')->whereHrEmployeesRoster();

        if ($this->team_ids || $this->user_ids) {
            $members = DB::table('crm_team_user')
                ->join('crm_teams', 'crm_teams.id', '=', 'crm_team_user.crm_team_id')
                ->whereIn('crm_teams.id', $this->team_ids ?? [])->where('crm_teams.is_active', true)
                ->pluck('crm_team_user.user_id');
            $users->whereIn('id', $members->merge($this->user_ids ?? [])->all());
        }

        return $users->orderBy('id')->pluck('id')->all();
    }
}
