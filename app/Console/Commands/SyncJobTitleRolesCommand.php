<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\JobTitleSync;
use App\Services\RbacCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncJobTitleRolesCommand extends Command
{
    protected $signature = 'rbac:sync-job-titles {--dry-run : Report what would change, then roll back}';

    protected $description = 'Link job titles and roles 1:1 and give users their job-title role (never detaches)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $count = ['designations linked' => 0, 'roles linked' => 0, 'user roles added' => 0, 'user titles set' => 0];

        DB::beginTransaction();
        try {
            foreach (JobTitleSync::designations()->whereNull('role_id')->orderBy('id')->get() as $designation) {
                JobTitleSync::linkDesignation($designation);
                $this->line("designation \"{$designation->name}\" -> role \"{$designation->role->slug}\"");
                $count['designations linked']++;
            }

            $linked = JobTitleSync::designations()->whereNotNull('role_id')->pluck('role_id')->all();
            foreach (Role::whereNotIn('id', $linked)->orderBy('id')->get() as $role) {
                if (JobTitleSync::isJobRole($role)) {
                    JobTitleSync::linkRole($role);
                    $this->line("role \"{$role->slug}\" -> designation");
                    $count['roles linked']++;
                }
            }

            $titles = JobTitleSync::designations()->whereNotNull('role_id')->pluck('id', 'role_id');
            foreach (User::with('roles')->lazyById() as $user) {
                if ($user->designation_id) {
                    $role = JobTitleSync::roleFor($user->designation_id);
                    if ($role && ! $user->roles->contains('id', $role->id)) {
                        $user->roles()->attach($role->id, ['assigned_at' => now()]);
                        $count['user roles added']++;
                    }

                    continue;
                }
                $jobRoles = $user->roles->filter(fn (Role $r) => JobTitleSync::isJobRole($r));
                if ($jobRoles->count() === 1 && isset($titles[$jobRoles->first()->id])) {
                    JobTitleSync::setDesignation($user, (int) $titles[$jobRoles->first()->id]);
                    $count['user titles set']++;
                }
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        RbacCacheService::bumpVersion();

        foreach ($count as $label => $n) {
            $this->info("{$label}: {$n}");
        }
        if ($dryRun) {
            $this->warn('Dry run: nothing was saved.');
        }

        return self::SUCCESS;
    }
}
