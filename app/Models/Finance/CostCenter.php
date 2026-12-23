<?php

namespace App\Models\Finance;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class CostCenter extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'code', 'name', 'project_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** مركز التكلفة التابع للمشروع: يُنشأ معه ويتغير اسمه معه. */
    public static function syncForProject(Project $project): void
    {
        $center = static::withoutGlobalScope('tenant')->firstOrNew(['project_id' => $project->id]);
        $center->fill(['code' => $project->code ?: 'PRJ-'.$project->id, 'name' => $project->name]);
        if (! $center->exists) {
            $center->tenant_id = $project->tenant_id;
        }
        $center->save();
    }

    public static function idForProject(?int $projectId): ?int
    {
        return $projectId
            ? static::withoutGlobalScope('tenant')->where('project_id', $projectId)->value('id')
            : null;
    }

    /** مركز تكلفة العميل: مركز مشروعه الوحيد؛ بلا مشروع أو بأكثر من مشروع بلا مركز (لا تخمين). */
    public static function idForClient(?int $clientId): ?int
    {
        $ids = $clientId ? \App\Models\Project::query()->where('client_id', $clientId)->limit(2)->pluck('id') : collect();

        return $ids->count() === 1 ? static::idForProject($ids->first()) : null;
    }

    /** خيارات القوائم المنسدلة: النشطة، مع المختار حالياً ولو أوقف. */
    public static function options(array $include = []): Collection
    {
        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_filter($include)))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'project_id']);
    }

    public static function existsRule(): Exists
    {
        return Rule::exists('cost_centers', 'id')->where(function ($query) {
            if (($tid = static::currentTenantId()) !== null) {
                $query->where('tenant_id', $tid);
            }
        });
    }

    public function isUsed(): bool
    {
        foreach (['journal_entry_lines', 'expenses', 'custodies', 'custody_expenses', 'payments', 'invoices', 'client_file_invoice_payments'] as $table) {
            if (DB::table($table)->where('cost_center_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
