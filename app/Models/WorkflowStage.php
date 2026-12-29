<?php

namespace App\Models;

use App\Services\ClientWorkflowService;
use Illuminate\Database\Eloquent\Model;

/** مرحلة رحلة مخصصة لمستأجر. المحذوفة تبقى (active=false) ليظل اسمها في السجل. المستأجر صريح دائماً: هو مستأجر العميل. */
class WorkflowStage extends Model
{
    protected $fillable = ['tenant_id', 'key', 'name', 'role', 'position', 'active', 'merged_into', 'icon', 'department', 'config'];

    protected $casts = ['active' => 'boolean', 'config' => 'array'];

    /**
     * كل المراحل بالترتيب، ومنها المحذوفة. المراحل الأساسية دورها ثابت من الكود.
     *
     * @return array<string, array{name: string, role: string, active: bool, merged_into: ?string, icon: ?string}>
     */
    public static function allFor(?int $tenantId): array
    {
        $slot = 'workflow_stages.'.(int) $tenantId;
        if (app()->bound($slot)) {
            return app($slot);
        }
        $stages = static::query()->where('tenant_id', $tenantId)->orderBy('position')->get()
            ->mapWithKeys(fn (self $s) => [$s->key => ['name' => $s->name, 'role' => ClientWorkflowService::STAGES[$s->key] ?? $s->role, 'active' => $s->active, 'merged_into' => $s->merged_into, 'icon' => $s->icon, 'department' => ClientWorkflowService::STAGE_DEPARTMENTS[$s->key] ?? $s->department, 'fields' => $s->config['fields'] ?? [], 'conditions' => $s->config['conditions'] ?? []]])
            ->all() ?: self::defaults();
        app()->instance($slot, $stages);

        return $stages;
    }

    /** مراحل المستأجر بترتيب هذا العميل وأسمائه؛ من لم يُخصص يتبع الافتراضي. */
    public static function forClient(Client $c): array
    {
        $all = self::allFor($c->tenant_id);
        if ($order = $c->stage_overrides['order'] ?? []) {
            $keys = array_values(array_intersect($order, array_keys($all)));
            // مرحلة أضيفت بعد تخصيص العميل تأتي بعد سابقتها في الافتراضي
            $prev = null;
            foreach (array_keys($all) as $key) {
                if (! in_array($key, $keys, true)) {
                    array_splice($keys, $prev === null ? 0 : array_search($prev, $keys, true) + 1, 0, [$key]);
                }
                $prev = $key;
            }
            $all = array_replace(array_flip($keys), $all);
        }
        foreach ($c->stage_overrides['names'] ?? [] as $key => $name) {
            if (isset($all[$key])) {
                $all[$key]['name'] = $name;
            }
        }

        return $all;
    }

    /** المراحل العاملة فقط بالترتيب. */
    public static function flow(?int $tenantId): array
    {
        return array_filter(self::allFor($tenantId), fn (array $s) => $s['active']);
    }

    public static function label(?int $tenantId, string $key): ?string
    {
        return self::allFor($tenantId)[$key]['name'] ?? null;
    }

    /** المراحل المدمجة في $key مباشرة أو عبر سلسلة دمج (أ ← ب ← ج). لا دوائر: الهدف دائماً مرحلة عاملة. */
    public static function mergedKeys(?int $tenantId, string $key): array
    {
        $all = self::allFor($tenantId);

        return array_values(array_filter(array_keys($all), function (string $k) use ($all, $key) {
            while ($next = $all[$k]['merged_into'] ?? null) {
                if ($next === $key) {
                    return true;
                }
                $k = $next;
            }

            return false;
        }));
    }

    /** أول تعديل ينسخ المراحل الافتراضية لصفوف المستأجر. */
    public static function materialize(int $tenantId): void
    {
        if (static::query()->where('tenant_id', $tenantId)->exists()) {
            return;
        }
        foreach (array_keys(self::defaults()) as $i => $key) {
            static::create(['tenant_id' => $tenantId, 'key' => $key, 'name' => ClientWorkflowService::LABELS[$key], 'position' => $i]);
        }
    }

    public static function forgetCache(int $tenantId): void
    {
        app()->forgetInstance('workflow_stages.'.$tenantId);
    }

    private static function defaults(): array
    {
        $out = [];
        foreach (ClientWorkflowService::STAGES as $key => $role) {
            $out[$key] = ['name' => ClientWorkflowService::LABELS[$key], 'role' => $role, 'active' => true, 'merged_into' => null, 'icon' => null, 'department' => ClientWorkflowService::STAGE_DEPARTMENTS[$key] ?? null, 'fields' => [], 'conditions' => []];
        }

        return $out;
    }
}
