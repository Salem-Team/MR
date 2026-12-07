<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class NotifyProjectRenewalRemindersCommand extends Command
{
    protected $signature = 'projects:notify-renewals';

    protected $description = 'إشعارات تذكير تجديد/مراجعة المشاريع عند تاريخ renewal_reminder_date';

    public function handle(): int
    {
        $today = Carbon::now()->toDateString();

        $projects = Project::query()
            ->whereNotNull('renewal_reminder_date')
            ->whereDate('renewal_reminder_date', '<=', $today)
            ->whereNull('renewal_reminded_at')
            ->with(['teamMembers:id', 'projectManager:id'])
            ->limit(300)
            ->get();

        $count = 0;
        foreach ($projects as $project) {
            $userIds = collect([$project->project_manager_id])
                ->merge($project->teamMembers->pluck('id'))
                ->filter()
                ->unique()
                ->values();

            $title = 'تذكير تجديد المشروع';
            $msg = 'المشروع «'.$project->name.'» ('.$project->code.') يحتاج مراجعة/تجديد';
            if ($project->renewal_note) {
                $msg .= ' — '.$project->renewal_note;
            }
            $url = route('work.projects.show', $project);

            foreach ($userIds as $uid) {
                $u = User::query()->find((int) $uid);
                if ($u) {
                    NotificationService::notify(
                        $u,
                        'warning',
                        $title,
                        $msg,
                        $url,
                        'فتح المشروع',
                        ['source' => 'project_renewal', 'project_id' => $project->id],
                        'high',
                        'tabler-calendar-event'
                    );
                }
            }

            $project->forceFill(['renewal_reminded_at' => now()])->saveQuietly();
            $count++;
        }

        $this->info("Processed {$count} project renewal reminder(s).");

        return self::SUCCESS;
    }
}
