<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes storage/app/deployment_info.json for /api/deployment/manifest drift checks.
 */
class DeployRecordInfoCommand extends Command
{
    protected $signature = 'deploy:record-info {--sha= : Git commit SHA (default: git rev-parse HEAD)}';

    protected $description = 'Record git SHA and Vite manifest hash after deploy';

    public function handle(): int
    {
        $sha = (string) ($this->option('sha') ?: '');
        if ($sha === '') {
            $rev = @shell_exec('git rev-parse HEAD 2>/dev/null');
            $sha = $rev !== null ? trim($rev) : 'unknown';
        }

        $hash = '';
        $paths = array_merge(
            File::glob(base_path('public/build/manifest.json')) ?: [],
            File::glob(base_path('public/build/.vite/manifest.json')) ?: [],
        );
        if ($paths !== []) {
            $hash = hash_file('sha256', $paths[0]) ?: '';
        }

        $payload = [
            'git_sha' => $sha,
            'deployed_at' => now()->toIso8601String(),
            'vite_manifest_sha256' => $hash,
        ];

        $dir = storage_path('app');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents(
            storage_path('app/deployment_info.json'),
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );

        $this->info('Recorded '.storage_path('app/deployment_info.json'));

        return self::SUCCESS;
    }
}
