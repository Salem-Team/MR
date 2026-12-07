<?php

namespace App\Console\Commands;

use App\Enums\NotificationPriority;
use App\Models\Task;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * إشعارات مواعيد المهام — تعمل يومياً عبر الجدولة:
 *  1. المهام المتأخرة: إشعار المسؤول عن المهمة + مدير الملف (مع عدد أيام التأخير).
 *  2. المهام القريبة من الاستحقاق (خلال 48 ساعة افتراضياً): إشعار المسؤول.
 *  3. ملخص يومي للإدارة (superadmin/admin) بإجمالي المهام المتأخرة مع رابط مباشر للقائمة المفلترة.
 * منع التكرار: إشعار واحد كحد أقصى لكل مهمة/مستلم/يوم عبر الكاش.
 */
class NotifyTaskDeadlinesCommand extends Command
{
    protected $signature = 'notifications:task-deadlines
                            {--hours=48 : Hours before due date to consider "approaching"}
                            {--dry-run : List tasks only, do not send notifications}';

    protected $description = 'Notify assignees, project managers and admins about overdue/approaching task deadlines. Run daily via scheduler.';

    private const CACHE_PREFIX = 'notification:task_reminder:';

    public function handle(): int
    {
        $hours = max(1, min(168, (int) $this->option('hours')));
        $dryRun = (bool) $this->option('dry-run');

        $now = now();
        $startOfToday = $now->copy()->startOfDay();
        $approachingUntil = $now->copy()->addHours($hours);
        $cacheTtl = $now->copy()->endOfDay()->diffInSeconds($now);

        $overdueTasks = Task::query()
            ->overdue()
            ->with(['assignedUser:id,name,email,status', 'project:id,name,project_manager_id', 'project.projectManager:id,name,email,status'])
            ->get();

        $approachingTasks = Task::query()
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$startOfToday, $approachingUntil])
            ->whereNotIn('status', Task::nonOverdueStatuses())
            ->whereNotNull('assigned_to')
            ->with('assignedUser:id,name,email,status')
            ->get();

        $notifiedOverdue = $this->notifyOverdue($overdueTasks, $dryRun, $cacheTtl);
        $notifiedApproaching = $this->notifyApproaching($approachingTasks, $hours, $dryRun, $cacheTtl);
        $digestSent = $this->sendAdminDigest($overdueTasks->count(), $dryRun, $cacheTtl);

        $this->info("Overdue: {$notifiedOverdue} notification(s). Approaching: {$notifiedApproaching} notification(s). Admin digest: {$digestSent} recipient(s).");

        return self::SUCCESS;
    }

    /**
     * إشعار المسؤول عن المهمة ومدير الملف لكل مهمة متأخرة (مرة واحدة يومياً لكل مستلم).
     */
    private function notifyOverdue($tasks, bool $dryRun, int $cacheTtl): int
    {
        $today = now()->toDateString();
        $sent = 0;

        foreach ($tasks as $task) {
            $days = max(1, (int) $task->overdue_days);
            $daysLabel = $days === 1 ? 'يوم واحد' : ($days === 2 ? 'يومين' : $days.' أيام');
            $message = 'المهمة «'.$task->name.'» متأخرة منذ '.$daysLabel
                .' (الاستحقاق: '.$task->due_date?->format('Y-m-d').')'
                .($task->project ? ' — مشروع: '.$task->project->name : '').'.';

            $recipients = collect([$task->assignedUser, $task->project?->projectManager])
                ->filter(fn ($u) => $u && $u->status === 'active')
                ->unique('id');

            foreach ($recipients as $user) {
                $cacheKey = self::CACHE_PREFIX.'overdue:'.$task->id.':'.$user->id.':'.$today;
                if (Cache::has($cacheKey)) {
                    continue;
                }
                if ($dryRun) {
                    $this->line("Overdue: Task #{$task->id} {$task->name} ({$daysLabel}) -> {$user->name}");
                    $sent++;

                    continue;
                }
                NotificationService::warning(
                    $user,
                    'مهمة متأخرة',
                    $message,
                    route('work.tasks.show', $task),
                    'عرض المهمة',
                    NotificationPriority::HIGH->value
                );
                Cache::put($cacheKey, true, $cacheTtl);
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * إشعار المسؤول بالمهام التي تستحق قريباً.
     */
    private function notifyApproaching($tasks, int $hours, bool $dryRun, int $cacheTtl): int
    {
        $today = now()->toDateString();
        $sent = 0;

        foreach ($tasks as $task) {
            $user = $task->assignedUser;
            if (! $user || $user->status !== 'active') {
                continue;
            }
            $cacheKey = self::CACHE_PREFIX.'approaching:'.$task->id.':'.$today;
            if (Cache::has($cacheKey)) {
                continue;
            }
            if ($dryRun) {
                $this->line("Approaching: Task #{$task->id} {$task->name} (due {$task->due_date?->format('Y-m-d')}) -> {$user->name}");
                $sent++;

                continue;
            }
            NotificationService::warning(
                $user,
                'موعد مهمة قريب',
                'المهمة «'.$task->name.'» تستحق خلال '.$hours.' ساعة ('.$task->due_date?->format('Y-m-d').').',
                route('work.tasks.show', $task),
                'عرض المهمة',
                NotificationPriority::HIGH->value
            );
            Cache::put($cacheKey, true, $cacheTtl);
            $sent++;
        }

        return $sent;
    }

    /**
     * ملخص يومي للإدارة بإجمالي المهام المتأخرة مع رابط للقائمة المفلترة.
     */
    private function sendAdminDigest(int $overdueCount, bool $dryRun, int $cacheTtl): int
    {
        if ($overdueCount === 0) {
            return 0;
        }

        $today = now()->toDateString();
        $admins = User::query()
            ->whereIn('role', ['superadmin', 'admin'])
            ->where('status', 'active')
            ->get(['id', 'name', 'email']);

        $countLabel = $overdueCount === 1 ? 'مهمة واحدة متأخرة' : ($overdueCount === 2 ? 'مهمتان متأخرتان' : $overdueCount.' مهام متأخرة');
        $sent = 0;

        foreach ($admins as $admin) {
            $cacheKey = self::CACHE_PREFIX.'digest:'.$admin->id.':'.$today;
            if (Cache::has($cacheKey)) {
                continue;
            }
            if ($dryRun) {
                $this->line("Digest: {$countLabel} -> {$admin->name}");
                $sent++;

                continue;
            }
            NotificationService::warning(
                $admin,
                'ملخص المهام المتأخرة',
                'يوجد حالياً '.$countLabel.' تتطلب المتابعة والتدخل.',
                route('work.tasks.index', ['overdue' => 1]),
                'عرض المهام المتأخرة',
                NotificationPriority::HIGH->value
            );
            Cache::put($cacheKey, true, $cacheTtl);
            $sent++;
        }

        return $sent;
    }
}
