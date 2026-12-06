<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Safe sync endpoint: receives payload from local/dev and applies ONLY inserts + updates.
 * No deletes. Conflict handling by updated_at. Optional dry run and backup.
 */
class InternalSyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $dryRun = $request->boolean('dry_run', false);
        $payload = $request->input('payload', []);

        if (! is_array($payload)) {
            return ApiResponse::error('Payload must be an object of tables.', 422, 'SYNC_PAYLOAD_INVALID');
        }

        $allowed = config('sync.allowed_tables', []);
        if (empty($allowed)) {
            return ApiResponse::error('No tables allowed for sync. Configure SYNC_ALLOWED_TABLES.', 403, 'SYNC_NO_TABLES');
        }

        $report = [
            'dry_run' => $dryRun,
            'tables' => [],
            'errors' => [],
            'conflicts' => [],
            'backup_done' => false,
        ];

        foreach ($payload as $table => $rows) {
            if (! in_array($table, $allowed, true)) {
                $report['errors'][] = "Table not allowed: {$table}";

                continue;
            }
            if (! Schema::hasTable($table)) {
                $report['errors'][] = "Table does not exist: {$table}";

                continue;
            }
            if (! is_array($rows)) {
                $report['errors'][] = "Payload for {$table} must be an array of rows.";

                continue;
            }

            $result = $this->applyTablePayload($table, $rows, $dryRun);
            $report['tables'][$table] = $result;
            $report['conflicts'] = array_merge($report['conflicts'], $result['conflicts'] ?? []);
        }

        if (! $dryRun && count($report['errors']) === 0 && config('sync.backup_before_sync', true)) {
            $report['backup_done'] = $this->triggerBackup();
        }

        if ($dryRun) {
            return response()->json(['message' => 'Dry run completed. No changes applied.', 'report' => $report]);
        }

        return response()->json(['message' => 'Sync applied.', 'report' => $report]);
    }

    private function applyTablePayload(string $table, array $rows, bool $dryRun): array
    {
        $result = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'conflicts' => []];
        $strategy = config('sync.conflict_strategy', 'skip');
        $primaryKey = $this->getPrimaryKey($table);
        $timestamps = Schema::hasColumns($table, ['updated_at']);

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = isset($row[$primaryKey]) ? $row[$primaryKey] : null;
            $payloadUpdatedAt = isset($row['updated_at']) ? $row['updated_at'] : null;

            $allowedColumns = $this->getTableColumns($table);
            $data = array_intersect_key($row, array_flip($allowedColumns));

            if ($id === null || $id === '') {
                if (! $dryRun) {
                    try {
                        unset($data[$primaryKey]);
                        if ($timestamps && ! isset($data['created_at'])) {
                            $data['created_at'] = now();
                            $data['updated_at'] = now();
                        }
                        DB::table($table)->insert($data);
                        $result['inserted']++;
                    } catch (\Throwable $e) {
                        Log::warning("Sync insert failed: {$table}", ['error' => $e->getMessage(), 'row' => $row]);
                        $result['conflicts'][] = ['table' => $table, 'action' => 'insert', 'error' => $e->getMessage()];
                    }
                } else {
                    $result['inserted']++;
                }

                continue;
            }

            $existing = DB::table($table)->where($primaryKey, $id)->first();
            if (! $existing) {
                if (! $dryRun) {
                    try {
                        if ($timestamps && ! isset($data['created_at'])) {
                            $data['created_at'] = $data['updated_at'] ?? now();
                        }
                        DB::table($table)->insert($data);
                        $result['inserted']++;
                    } catch (\Throwable $e) {
                        Log::warning("Sync insert (id) failed: {$table}", ['error' => $e->getMessage()]);
                        $result['conflicts'][] = ['table' => $table, 'id' => $id, 'action' => 'insert', 'error' => $e->getMessage()];
                    }
                } else {
                    $result['inserted']++;
                }

                continue;
            }

            if ($strategy === 'skip' && $timestamps && $payloadUpdatedAt !== null) {
                $existingUpdated = $existing->updated_at ?? null;
                if ($existingUpdated && strtotime((string) $payloadUpdatedAt) < strtotime($existingUpdated)) {
                    $result['skipped']++;
                    $result['conflicts'][] = ['table' => $table, 'id' => $id, 'reason' => 'production_newer'];

                    continue;
                }
            }

            if (! $dryRun) {
                try {
                    unset($data[$primaryKey]);
                    if ($timestamps) {
                        $data['updated_at'] = now();
                    }
                    DB::table($table)->where($primaryKey, $id)->update($data);
                    $result['updated']++;
                } catch (\Throwable $e) {
                    Log::warning("Sync update failed: {$table}", ['id' => $id, 'error' => $e->getMessage()]);
                    $result['conflicts'][] = ['table' => $table, 'id' => $id, 'action' => 'update', 'error' => $e->getMessage()];
                }
            } else {
                $result['updated']++;
            }
        }

        return $result;
    }

    private function getPrimaryKey(string $table): string
    {
        $columns = Schema::getColumnListing($table);
        if (in_array('id', $columns, true)) {
            return 'id';
        }

        return $columns[0] ?? 'id';
    }

    private function getTableColumns(string $table): array
    {
        return Schema::getColumnListing($table);
    }

    private function triggerBackup(): bool
    {
        try {
            Artisan::call('db:backup');

            return true;
        } catch (\Throwable $e) {
            Log::warning('Sync backup failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
