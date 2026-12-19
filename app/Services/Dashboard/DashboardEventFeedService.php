<?php

namespace App\Services\Dashboard;

use App\Jobs\WarmTenantDashboardSnapshotsJob;
use App\Models\DashboardEventFeed;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only activity feed for dashboard (does not modify counters or daily metrics).
 */
final class DashboardEventFeedService
{
    public function push(int $tenantId, string $type, int $entityId, ?int $clientId, array $payload, ?Carbon $createdAt = null): void
    {
        if (! Schema::hasTable('dashboard_event_feed')) {
            return;
        }
        if (! config('dashboard.use_event_feed', true)) {
            return;
        }

        $at = $createdAt ?? now();

        DashboardEventFeed::query()->create([
            'tenant_id' => $tenantId,
            'type' => $type,
            'entity_id' => $entityId,
            'client_id' => $clientId,
            'payload' => $payload,
            'created_at' => $at,
        ]);

        $this->bumpFeedCacheVersion($tenantId);

        if (Schema::hasTable('dashboard_snapshots') && (bool) config('dashboard.invalidate_snapshots_on_feed_push', true)) {
            try {
                app(DashboardSnapshotService::class)->deleteForTenant($tenantId);
                if ((bool) config('dashboard.snapshot_dispatch_warm_on_feed_push', true)) {
                    WarmTenantDashboardSnapshotsJob::dispatch($tenantId)->afterCommit();
                }
            } catch (\Throwable) {
                // never block feed writes
            }
        }
    }

    public function hasAnyForTenant(int $tenantId): bool
    {
        if ($tenantId <= 0 || ! $this->enabled()) {
            return false;
        }

        return DashboardEventFeed::query()->where('tenant_id', $tenantId)->exists();
    }

    /**
     * @return list<array{type: string, title: string, description: string, date: string, date_raw: ?string, status: mixed, amount: mixed}>
     */
    public function activityTimeline(
        User $user,
        Carbon $start,
        Carbon $end,
        bool $canViewProjects,
        bool $canViewContracts,
        int $limit = 8
    ): array {
        if (! $this->enabled()) {
            return [];
        }

        $tid = (int) ($user->tenant_id ?? 0);
        if ($tid <= 0) {
            return [];
        }

        $types = ['invoice', 'payment', 'task'];
        if ($canViewProjects) {
            $types[] = 'project';
        }
        if ($canViewContracts) {
            $types[] = 'contract';
        }

        $clientId = $user->role === 'client' ? (int) $user->resolveLinkedClientId() : null; // 0 = بلا ربط: لا شيء

        $ver = $this->feedCacheVersion($tid);
        $cacheKey = $this->feedCacheKey('act', $ver, $tid, $start, $end, $clientId, implode(',', $types), $limit);
        $ttl = (int) config('dashboard.event_feed_cache_ttl', 45);

        return Cache::remember($cacheKey, max(1, $ttl), function () use ($tid, $start, $end, $types, $clientId, $limit, $user) {
            $q = DashboardEventFeed::query()
                ->where('tenant_id', $tid)
                ->whereBetween('created_at', [$start, $end])
                ->whereIn('type', $types)
                ->orderByDesc('created_at')
                ->limit($limit);

            if ($clientId !== null) {
                $q->where('client_id', $clientId);
            }

            return $q->get()->map(fn ($row) => $this->mapRowToTimeline($row))->values()->all();
        });
    }

    /**
     * @return list<array{id: int, amount: float, client_name: string, invoice_number: string, payment_date: string, status: mixed, payment_method: mixed}>
     */
    public function recentPayments(User $user, Carbon $start, Carbon $end, int $limit = 5): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $tid = (int) ($user->tenant_id ?? 0);
        if ($tid <= 0) {
            return [];
        }

        $clientId = $user->role === 'client' ? (int) $user->resolveLinkedClientId() : null; // 0 = بلا ربط: لا شيء

        $ver = $this->feedCacheVersion($tid);
        $cacheKey = $this->feedCacheKey('pay', $ver, $tid, $start, $end, $clientId, 'payment', $limit);
        $ttl = (int) config('dashboard.event_feed_cache_ttl', 45);

        return Cache::remember($cacheKey, max(1, $ttl), function () use ($tid, $start, $end, $clientId, $limit, $user) {
            $q = DashboardEventFeed::query()
                ->where('tenant_id', $tid)
                ->where('type', 'payment')
                ->whereBetween('created_at', [$start, $end])
                ->orderByDesc('created_at')
                ->limit($limit);

            if ($clientId !== null) {
                $q->where('client_id', $clientId);
            }

            $rows = $q->get();
            if ($rows->isEmpty()) {
                $q2 = DashboardEventFeed::query()
                    ->where('tenant_id', $tid)
                    ->where('type', 'payment')
                    ->orderByDesc('created_at')
                    ->limit($limit);
                if ($clientId !== null) {
                    $q2->where('client_id', $clientId);
                }
                $rows = $q2->get();
            }

            return $rows->map(function ($row) {
                $p = $row->payload ?? [];

                return [
                    'id' => (int) $row->entity_id,
                    'amount' => (float) ($p['amount'] ?? 0),
                    'client_name' => (string) ($p['client_name'] ?? 'غير محدد'),
                    'invoice_number' => (string) ($p['invoice_number'] ?? 'N/A'),
                    'payment_date' => (string) ($p['payment_date_label'] ?? ''),
                    'status' => $p['status'] ?? null,
                    'payment_method' => $p['payment_method'] ?? null,
                ];
            })->values()->all();
        });
    }

    private function mapRowToTimeline(DashboardEventFeed $row): array
    {
        $p = $row->payload ?? [];
        $dt = $row->created_at;

        return [
            'type' => $row->type,
            'title' => (string) ($p['title'] ?? ''),
            'description' => (string) ($p['description'] ?? ''),
            'date' => $dt ? $dt->diffForHumans() : '',
            'date_raw' => $dt ? $dt->format('Y-m-d H:i') : null,
            'status' => $p['status'] ?? null,
            'amount' => $p['amount'] ?? null,
        ];
    }

    private function feedCacheVersion(int $tenantId): int
    {
        return (int) Cache::get('dashboard_feed_ver:'.$tenantId, 0);
    }

    private function bumpFeedCacheVersion(int $tenantId): void
    {
        $key = 'dashboard_feed_ver:'.$tenantId;
        Cache::put($key, $this->feedCacheVersion($tenantId) + 1, now()->addYears(10));
    }

    private function feedCacheKey(string $prefix, int $ver, int $tid, Carbon $start, Carbon $end, ?int $clientId, string $types, int $limit): string
    {
        return sprintf(
            'dashboard_feed:%s:v%d:%d:%s:%s:%s:%s:%d',
            $prefix,
            $ver,
            $tid,
            $start->format('Y-m-d\TH:i'),
            $end->format('Y-m-d\TH:i'),
            (string) ($clientId ?? 0),
            md5($types),
            $limit
        );
    }

    private function enabled(): bool
    {
        return config('dashboard.use_event_feed', true) && Schema::hasTable('dashboard_event_feed');
    }
}
