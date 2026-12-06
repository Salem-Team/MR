<?php

namespace App\Services\Dashboard;

use App\Models\Contract;
use App\Models\Project;
use App\Models\Task;
use App\Models\TenantWorkCounter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Atomic increment/decrement of tenant_work_counters (no full scans).
 * Drift is corrected by {@see ReconcileDashboardWorkCountersCommand}.
 */
final class TenantWorkCounterAdjustmentService
{
    private const PROJECT_STATUSES = ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'];

    private const TASK_STATUSES = ['todo', 'in_progress', 'review', 'completed', 'cancelled'];

    private const CONTRACT_STATUSES = ['draft', 'active', 'completed', 'cancelled', 'expired'];

    public function applyProjectTransition(?Project $before, Project $after): void
    {
        if (! $this->tablesReady()) {
            return;
        }
        $tenantId = (int) ($after->tenant_id ?? $before?->tenant_id ?? 0);
        if ($tenantId <= 0) {
            return;
        }

        $this->ensureTenantRowExists($tenantId);

        $prevVisible = $before === null ? false : $before->deleted_at === null;
        $newVisible = $after->deleted_at === null;
        $prevStatus = $before?->status ?? 'planning';
        $newStatus = $after->status ?? 'planning';

        if (! $prevVisible && ! $newVisible) {
            return;
        }

        DB::transaction(function () use ($tenantId, $prevVisible, $newVisible, $prevStatus, $newStatus) {
            $row = $this->lockRow($tenantId);
            if (! $row) {
                return;
            }

            if (! $prevVisible && $newVisible) {
                $this->applyDelta($row, $this->projectColumn($newStatus), 1);
                $this->applyDelta($row, 'projects_total', 1);
            } elseif ($prevVisible && ! $newVisible) {
                $this->applyDelta($row, $this->projectColumn($prevStatus), -1);
                $this->applyDelta($row, 'projects_total', -1);
            } elseif ($prevVisible && $newVisible && $prevStatus !== $newStatus) {
                $this->applyDelta($row, $this->projectColumn($prevStatus), -1);
                $this->applyDelta($row, $this->projectColumn($newStatus), 1);
            }

            $row->save();
        });
    }

    public function applyTaskTransition(?Task $before, Task $after): void
    {
        if (! $this->tablesReady()) {
            return;
        }
        $tenantId = (int) ($after->tenant_id ?? $before?->tenant_id ?? 0);
        if ($tenantId <= 0) {
            return;
        }

        $this->ensureTenantRowExists($tenantId);

        $prevVisible = $before === null ? false : $before->deleted_at === null;
        $newVisible = $after->deleted_at === null;
        $prevStatus = $before?->status ?? 'todo';
        $newStatus = $after->status ?? 'todo';

        if (! $prevVisible && ! $newVisible) {
            return;
        }

        DB::transaction(function () use ($tenantId, $prevVisible, $newVisible, $prevStatus, $newStatus) {
            $row = $this->lockRow($tenantId);
            if (! $row) {
                return;
            }

            if (! $prevVisible && $newVisible) {
                $this->applyDelta($row, $this->taskColumn($newStatus), 1);
                $this->applyDelta($row, 'tasks_total', 1);
            } elseif ($prevVisible && ! $newVisible) {
                $this->applyDelta($row, $this->taskColumn($prevStatus), -1);
                $this->applyDelta($row, 'tasks_total', -1);
            } elseif ($prevVisible && $newVisible && $prevStatus !== $newStatus) {
                $this->applyDelta($row, $this->taskColumn($prevStatus), -1);
                $this->applyDelta($row, $this->taskColumn($newStatus), 1);
            }

            $row->save();
        });
    }

    public function applyContractTransition(?Contract $before, Contract $after): void
    {
        if (! $this->tablesReady()) {
            return;
        }
        $tenantId = (int) ($after->tenant_id ?? $before?->tenant_id ?? 0);
        if ($tenantId <= 0) {
            return;
        }

        $this->ensureTenantRowExists($tenantId);

        $prevVisible = $before === null ? false : $before->deleted_at === null;
        $newVisible = $after->deleted_at === null;
        $prevStatus = $before?->status ?? 'draft';
        $newStatus = $after->status ?? 'draft';
        $prevValue = (float) ($before?->value ?? 0);
        $newValue = (float) ($after->value ?? 0);

        if (! $prevVisible && ! $newVisible) {
            return;
        }

        DB::transaction(function () use ($tenantId, $prevVisible, $newVisible, $prevStatus, $newStatus, $prevValue, $newValue) {
            $row = $this->lockRow($tenantId);
            if (! $row) {
                return;
            }

            if (! $prevVisible && $newVisible) {
                $this->applyDelta($row, $this->contractColumn($newStatus), 1);
                $this->applyDelta($row, 'contracts_total', 1);
                if ($newStatus === 'active') {
                    $this->applyValueDelta($row, $newValue);
                }
            } elseif ($prevVisible && ! $newVisible) {
                $this->applyDelta($row, $this->contractColumn($prevStatus), -1);
                $this->applyDelta($row, 'contracts_total', -1);
                if ($prevStatus === 'active') {
                    $this->applyValueDelta($row, -$prevValue);
                }
            } elseif ($prevVisible && $newVisible) {
                if ($prevStatus !== $newStatus) {
                    $this->applyDelta($row, $this->contractColumn($prevStatus), -1);
                    $this->applyDelta($row, $this->contractColumn($newStatus), 1);
                    if ($prevStatus === 'active') {
                        $this->applyValueDelta($row, -$prevValue);
                    }
                    if ($newStatus === 'active') {
                        $this->applyValueDelta($row, $newValue);
                    }
                } elseif ($newStatus === 'active' && abs($newValue - $prevValue) > 0.00001) {
                    $this->applyValueDelta($row, $newValue - $prevValue);
                }
            }

            $row->save();
        });
    }

    private function ensureTenantRowExists(int $tenantId): void
    {
        TenantWorkCounter::firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'projects_total' => 0,
                'projects_planning' => 0,
                'projects_in_progress' => 0,
                'projects_on_hold' => 0,
                'projects_completed' => 0,
                'projects_cancelled' => 0,
                'tasks_total' => 0,
                'tasks_todo' => 0,
                'tasks_in_progress' => 0,
                'tasks_review' => 0,
                'tasks_completed' => 0,
                'tasks_cancelled' => 0,
                'contracts_total' => 0,
                'contracts_draft' => 0,
                'contracts_active' => 0,
                'contracts_completed' => 0,
                'contracts_cancelled' => 0,
                'contracts_expired' => 0,
                'contracts_active_value_sum' => 0,
                'reconcile_version' => 0,
            ]
        );
    }

    private function lockRow(int $tenantId): ?TenantWorkCounter
    {
        $row = TenantWorkCounter::query()->where('tenant_id', $tenantId)->lockForUpdate()->first();
        if ($row === null) {
            Log::channel('single')->debug('tenant_work_counters row missing; skipped delta (reconcile will fill)', [
                'tenant_id' => $tenantId,
            ]);

            return null;
        }

        return $row;
    }

    /**
     * Saturating delta on an UNSIGNED column: never below zero.
     * Counter drift (e.g. row at 0 while a project still exists) previously made
     * `col + (-1)` blow up with SQLSTATE[22003] BIGINT UNSIGNED out of range and
     * turned a simple delete into a 500. Row is locked (lockForUpdate), so
     * mutating in-memory then a single save() is atomic.
     */
    private function applyDelta(TenantWorkCounter $row, string $col, int $delta): void
    {
        $row->{$col} = max(0, (int) $row->{$col} + $delta);
    }

    private function applyValueDelta(TenantWorkCounter $row, float $delta): void
    {
        $row->contracts_active_value_sum = max(0.0, (float) $row->contracts_active_value_sum + $delta);
    }

    private function projectColumn(string $status): string
    {
        if (! in_array($status, self::PROJECT_STATUSES, true)) {
            Log::channel('single')->warning('Unknown project status in work counter delta', ['status' => $status]);

            return 'projects_planning';
        }

        return match ($status) {
            'planning' => 'projects_planning',
            'in_progress' => 'projects_in_progress',
            'on_hold' => 'projects_on_hold',
            'completed' => 'projects_completed',
            'cancelled' => 'projects_cancelled',
            default => 'projects_planning',
        };
    }

    private function taskColumn(string $status): string
    {
        if (! in_array($status, self::TASK_STATUSES, true)) {
            Log::channel('single')->warning('Unknown task status in work counter delta', ['status' => $status]);

            return 'tasks_todo';
        }

        return match ($status) {
            'todo' => 'tasks_todo',
            'in_progress' => 'tasks_in_progress',
            'review' => 'tasks_review',
            'completed' => 'tasks_completed',
            'cancelled' => 'tasks_cancelled',
            default => 'tasks_todo',
        };
    }

    private function contractColumn(string $status): string
    {
        if (! in_array($status, self::CONTRACT_STATUSES, true)) {
            Log::channel('single')->warning('Unknown contract status in work counter delta', ['status' => $status]);

            return 'contracts_draft';
        }

        return match ($status) {
            'draft' => 'contracts_draft',
            'active' => 'contracts_active',
            'completed' => 'contracts_completed',
            'cancelled' => 'contracts_cancelled',
            'expired' => 'contracts_expired',
            default => 'contracts_draft',
        };
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('tenant_work_counters');
    }
}
