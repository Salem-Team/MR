<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Remove load-test users (@system.local) and optional [LOADTEST] seed data.
 */
class LoadTestDeprovisionCommand extends Command
{
    protected $signature = 'loadtest:deprovision
                            {--dry-run : Show counts only}
                            {--force : Allow running in APP_ENV=production}';

    protected $description = 'Remove load_test_user_*@system.local users and [LOADTEST] seed client/project';

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to deprovision in production without --force.');

            return 1;
        }

        $dry = (bool) $this->option('dry-run');

        $userQuery = User::query()->where('email', 'like', 'load_test_user%@system.local');
        $userCount = (clone $userQuery)->count();

        $clientQuery = Client::query()->where(function ($q): void {
            $q->where('email', 'loadtest-seed-client@system.local')
                ->orWhere('name', 'like', '[LOADTEST]%')
                ->orWhere('company', '[LOADTEST]');
        });
        $clientCount = (clone $clientQuery)->count();

        $projectQuery = Project::query()->where('code', 'like', 'LOADTEST-PRJ-%')
            ->orWhere('name', 'like', '[LOADTEST]%');
        $projectCount = (clone $projectQuery)->count();

        $this->table(
            ['Entity', 'Matching rows'],
            [
                ['users (load_test_user_*@system.local)', $userCount],
                ['clients (loadtest / [LOADTEST])', $clientCount],
                ['projects (LOADTEST-PRJ-* / [LOADTEST])', $projectCount],
            ]
        );

        if ($dry) {
            return 0;
        }

        DB::transaction(function () use ($userQuery, $clientQuery, $projectQuery): void {
            Project::query()->whereKey(
                (clone $projectQuery)->pluck('id')
            )->forceDelete();

            Client::query()->whereKey(
                (clone $clientQuery)->pluck('id')
            )->forceDelete();

            foreach ($userQuery->cursor() as $user) {
                $user->roles()->detach();
                $user->forceDelete();
            }
        });

        Cache::forget('app_permission_slugs');
        $this->info('Deprovision complete.');

        return 0;
    }
}
