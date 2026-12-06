<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Rule-based adaptive UX: no ML, no external AI — aggregates first-party events + CRM state.
 */
final class AdaptiveUxService
{
    public static function forgetCache(int $userId): void
    {
        Cache::forget(self::cacheKey($userId));
    }

    private static function cacheKey(int $userId): string
    {
        return 'adaptive_ux:v2:user:'.$userId;
    }

    /**
     * @return array{
     *     enabled: bool,
     *     context: string,
     *     shortcuts: list<array{path: string, title: string, visits: int}>,
     *     recent_paths: list<array{path: string, title: string}>,
     *     suggestions: list<array{id: string, message: string, href: ?string, tone: string}>,
     *     friction: list<array{id: string, message: string, tone: string}>,
     *     ui_mode: string,
     *     role: string
     * }
     */
    public function buildPayload(?User $user): array
    {
        if ($user === null || ! config('adaptive_ux.enabled', true)) {
            return self::emptyPayload();
        }

        $ttl = max(60, (int) config('adaptive_ux.cache_ttl_seconds', 600));

        return Cache::remember(self::cacheKey($user->id), $ttl, fn () => $this->computePayload($user));
    }

    /**
     * Payload ثابت خفيف — ضيف، أو تخفيف عند ضغط السيرفر (LoadAwareness).
     *
     * @return array{
     *     enabled: bool,
     *     context: string,
     *     shortcuts: list<array{path: string, title: string, visits: int}>,
     *     recent_paths: list<array{path: string, title: string}>,
     *     suggestions: list<array{id: string, message: string, href: ?string, tone: string}>,
     *     friction: list<array{id: string, message: string, tone: string}>,
     *     ui_mode: string,
     *     role: string
     * }
     */
    public static function emptyPayload(): array
    {
        return [
            'enabled' => false,
            'context' => 'regular',
            'shortcuts' => [],
            'recent_paths' => [],
            'suggestions' => [],
            'friction' => [],
            'ui_mode' => 'standard',
            'role' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function computePayload(User $user): array
    {
        $context = $this->resolveContext($user);
        $roleSlug = strtolower(trim((string) ($user->role ?? ''))) ?: 'default';

        $counts = [];

        $this->applyRolePathBoosts($user, $roleSlug, $counts);
        $shortcuts = $this->shortcutsFromCounts($counts, 5);

        $uiMode = match ($context) {
            'new' => 'guided',
            'power' => 'dense',
            default => 'standard',
        };

        return [
            'enabled' => true,
            'context' => $context,
            'shortcuts' => $shortcuts,
            'recent_paths' => [],
            'suggestions' => $this->buildSuggestions($user, $context),
            'friction' => [],
            'ui_mode' => $uiMode,
            'role' => $roleSlug,
        ];
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function applyRolePathBoosts(User $user, string $roleSlug, array &$counts): void
    {
        $map = config('adaptive_ux.role_path_boost', []);
        $rows = array_merge(
            is_array($map['default'] ?? null) ? $map['default'] : [],
            is_array($map[$roleSlug] ?? null) ? $map[$roleSlug] : [],
        );

        foreach ($rows as $row) {
            if (! is_array($row) || empty($row['path'])) {
                continue;
            }
            $path = (string) $row['path'];
            $boost = max(0, (int) ($row['boost'] ?? 0));
            $perm = isset($row['permission']) && $row['permission'] !== '' && $row['permission'] !== null
                ? (string) $row['permission']
                : null;
            if ($perm !== null && ! $user->hasPermission($perm)) {
                continue;
            }
            $counts[$path] = ($counts[$path] ?? 0) + $boost;
        }
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{path: string, title: string, visits: int}>
     */
    private function shortcutsFromCounts(array $counts, int $limit): array
    {
        if ($counts === []) {
            return [];
        }
        arsort($counts, SORT_NUMERIC);
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $path => $visits) {
            $out[] = [
                'path' => (string) $path,
                'title' => $this->pathTitle((string) $path),
                'visits' => (int) $visits,
            ];
        }

        return $out;
    }

    private function resolveContext(User $user): string
    {
        $days = $user->created_at ? $user->created_at->diffInDays(now()) : 999;
        $newMaxDays = (int) config('adaptive_ux.thresholds.new_user_max_account_days', 14);

        if ($days < $newMaxDays) {
            return 'new';
        }

        return 'regular';
    }

    private function pathTitle(string $path): string
    {
        $labels = config('adaptive_ux.path_labels', []);
        if (isset($labels[$path])) {
            return $labels[$path];
        }

        $trim = trim($path, '/') ?: '/';

        return $trim;
    }

    /**
     * @return list<array{id: string, message: string, href: ?string, tone: string}>
     */
    private function buildSuggestions(User $user, string $context): array
    {
        $out = [];

        if ($context === 'new') {
            $out[] = [
                'id' => 'onboarding_nav',
                'message' => 'ابدأ من «المشاريع» أو «المهام» لعرض عملك اليومي.',
                'href' => '/work/projects',
                'tone' => 'info',
            ];
        }

        if (! Schema::hasTable('tasks')) {
            return $out;
        }

        $openTasks = Task::query()
            ->where('assigned_to', $user->id)
            ->where('status', '!=', 'completed')
            ->count();

        if ($openTasks > 0) {
            $out[] = [
                'id' => 'open_tasks',
                'message' => $openTasks === 1
                    ? 'لديك مهمة واحدة غير مكتملة — يمكنك متابعتها من قائمة المهام.'
                    : "لديك {$openTasks} مهام غير مكتملة — راجع قائمة المهام.",
                'href' => '/work/tasks',
                'tone' => 'info',
            ];
        }

        return $out;
    }

}
