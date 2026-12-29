<?php

namespace App\Support;

use App\Models\ClientAssignment;
use App\Models\ModuleSetting;
use App\Models\Project;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** مراحل المشروع: القائمة من الإعدادات، وحالة كل مرحلة من مصدرها المسجل وإلا مما حدده المستخدم. */
class ProjectStages
{
    /**
     * المراحل الأساسية بترتيب الملحق الفني.
     * source: client = تتم من رحلة العميل (نفس مفتاح مرحلة سير العمل)، project = تتبع حالة المشروع، manual = يدوية.
     */
    public const STAGES = [
        'data' => ['title' => 'البيانات', 'source' => 'data', 'visible' => false],
        'visit' => ['title' => 'المعاينة والمقاسات', 'source' => 'client'],
        'design2d' => ['title' => 'تصميم 2D', 'source' => 'client'],
        'design3d' => ['title' => 'تصميم 3D', 'source' => 'client'],
        'drawings' => ['title' => 'اللوحات الفنية', 'source' => 'manual'],
        'execution' => ['title' => 'التنفيذ', 'source' => 'project'],
        'delivery' => ['title' => 'التسليم', 'source' => 'project'],
    ];

    public const STATES = ['none', 'current', 'done'];

    /** @return array<int, array{key: string, title: string, visible: bool, custom: bool, source: string}> */
    public static function get(?int $tenantId): array
    {
        return self::normalize(ModuleSetting::get(self::settingKey($tenantId)) ?? []);
    }

    public static function save(?int $tenantId, array $stages): void
    {
        ModuleSetting::set(self::settingKey($tenantId), self::normalize($stages));
    }

    /** يكمّل أي مرحلة أساسية ناقصة، فلا يكسر الصفحةَ إعدادٌ محفوظ قديم. */
    public static function normalize(array $stages): array
    {
        $missing = array_diff(array_keys(self::STAGES), array_column($stages, 'key'));

        return array_map(function (array $s) {
            $base = self::STAGES[$s['key']] ?? null;

            return [
                'key' => $s['key'],
                'title' => $s['title'] ?? $base['title'],
                'visible' => (bool) ($s['visible'] ?? $base['visible'] ?? true),
                'custom' => ! $base,
                'source' => $base['source'] ?? 'manual',
            ];
        }, [...array_values($stages), ...array_map(fn ($key) => ['key' => $key], array_values($missing))]);
    }

    /** مراحل رحلة العميل المكتملة لكل عميل. @return Collection<int, array<int, string>> */
    public static function clientDone(iterable $clientIds): Collection
    {
        return ClientAssignment::query()
            ->whereIn('client_id', $clientIds)
            ->whereNotNull('completed_at')
            ->get(['client_id', 'stage'])
            ->groupBy('client_id')
            ->map(fn (Collection $g) => $g->pluck('stage')->all());
    }

    /**
     * المراحل الظاهرة بحالتها في هذا المشروع. editable = يحددها المستخدم؛ المسجل في رحلة العميل لا يُلغى من هنا.
     *
     * @param  array<int, string>  $clientDone
     * @return array<int, array{key: string, title: string, state: string, editable: bool}>
     */
    public static function of(Project $project, array $clientDone): array
    {
        $completed = $project->status === 'completed';

        return array_values(array_map(function (array $s) use ($project, $clientDone, $completed) {
            $auto = match (true) {
                $s['source'] === 'data' => $project->client_id !== null ? 'done' : 'none',
                $s['key'] === 'execution' => $completed ? 'done' : ($project->status === 'in_progress' ? 'current' : 'none'),
                $s['key'] === 'delivery' => $completed ? 'done' : 'none',
                $s['source'] === 'client' && in_array($s['key'], $clientDone, true) => 'done',
                default => null,
            };

            return [
                'key' => $s['key'],
                'title' => $s['title'],
                'state' => $auto ?? $project->stage_states[$s['key']] ?? 'none',
                'editable' => $auto === null,
            ];
        }, Arr::where(self::get($project->tenant_id), fn ($s) => $s['visible'])));
    }

    private static function settingKey(?int $tenantId): string
    {
        return 'projects.stages.'.($tenantId ?? 0);
    }
}
