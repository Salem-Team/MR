<?php

namespace App\Models;

use App\Services\ClientWorkflowService;
use Illuminate\Database\Eloquent\Model;

/** مرحلة رحلة مخصصة لمستأجر. المحذوفة تبقى (active=false) ليظل اسمها في السجل. المستأجر صريح دائماً: هو مستأجر العميل. */
class WorkflowStage extends Model
{
    protected $fillable = ['tenant_id', 'client_id', 'key', 'name', 'role', 'position', 'active', 'merged_into', 'icon', 'department', 'config'];

    /** مرحلة أساسية اختار الأدمن أنها بلا قسم؛ null يعني القسم الافتراضي من الكود. */
    public const NO_DEPARTMENT = 'none';

    protected $casts = ['active' => 'boolean', 'config' => 'array'];

    /**
     * كل المراحل بالترتيب، ومنها المحذوفة وما يخص عميلاً واحداً (client_id). المراحل الأساسية دورها ثابت من الكود.
     *
     * @return array<string, array{name: string, role: string, active: bool, merged_into: ?string, icon: ?string}>
     */
    public static function allFor(?int $tenantId): array
    {
        $slot = 'workflow_stages.'.(int) $tenantId;
        if (app()->bound($slot)) {
            return app($slot);
        }
        $stages = static::query()->where('tenant_id', $tenantId)->orderBy('position')->orderBy('id')->get()
            ->mapWithKeys(fn (self $s) => [$s->key => ['client_id' => $s->client_id, 'name' => $s->name, 'role' => ClientWorkflowService::STAGES[$s->key] ?? $s->role, 'active' => $s->active, 'merged_into' => $s->merged_into, 'icon' => $s->icon, 'department' => $s->department === self::NO_DEPARTMENT ? null : ($s->department ?? ClientWorkflowService::STAGE_DEPARTMENTS[$s->key] ?? null), 'fields' => $s->config['fields'] ?? [], 'conditions' => $s->config['conditions'] ?? []]])
            ->all() ?: self::defaults();
        app()->instance($slot, $stages);

        return $stages;
    }

    /** المراحل المشتركة ومعها ما يخص هذا العميل، بالترتيب الافتراضي. */
    public static function defaultFor(Client $c): array
    {
        return array_filter(self::allFor($c->tenant_id), fn (array $s) => $s['client_id'] === null || (int) $s['client_id'] === (int) $c->id);
    }

    /** مراحل هذا العميل بترتيبه وأسمائه وما حذفه أو دمجه؛ من لم يُخصص يتبع الافتراضي. */
    public static function forClient(Client $c): array
    {
        $all = self::defaultFor($c);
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
        foreach (['names' => 'name', 'icons' => 'icon'] as $part => $attribute) {
            foreach ($c->stage_overrides[$part] ?? [] as $key => $value) {
                if (isset($all[$key])) {
                    $all[$key][$attribute] = $value;
                }
            }
        }
        foreach ($c->stage_overrides['state'] ?? [] as $key => $state) {
            if (isset($all[$key])) {
                $all[$key] = [...$all[$key], 'active' => $state['active'], 'merged_into' => $state['merged_into']];
            }
        }

        return $all;
    }

    /** المراحل المشتركة العاملة بالترتيب (بلا مراحل العملاء الخاصة). */
    public static function flow(?int $tenantId): array
    {
        return array_filter(self::allFor($tenantId), fn (array $s) => $s['active'] && $s['client_id'] === null);
    }

    public static function label(?int $tenantId, string $key): ?string
    {
        return self::allFor($tenantId)[$key]['name'] ?? null;
    }

    /** المراحل المدمجة في $key مباشرة أو عبر سلسلة دمج (أ ← ب ← ج). لا دوائر: الهدف دائماً مرحلة عاملة. */
    public static function mergedKeys(Client $c, string $key): array
    {
        $all = self::forClient($c);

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
            $out[$key] = ['client_id' => null, 'name' => ClientWorkflowService::LABELS[$key], 'role' => $role, 'active' => true, 'merged_into' => null, 'icon' => null, 'department' => ClientWorkflowService::STAGE_DEPARTMENTS[$key] ?? null, 'fields' => [], 'conditions' => []];
        }

        return $out;
    }
}
