<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * After a native calendar event ends, notify involved users once (logic-based "missed" awareness).
 */
class NotifyMissedCalendarEventsCommand extends Command
{
    protected $signature = 'calendar:notify-missed
                            {--hours=36 : Look back window from now for ended events}
                            {--dry-run : List only}';

    protected $description = 'Notify organizer/attendees once after a calendar event has ended (deduped).';

    public function handle(): int
    {
        $hours = max(6, min(168, (int) $this->option('hours')));
        $dryRun = (bool) $this->option('dry-run');
        $now = now();
        $from = $now->copy()->subHours($hours);

        $events = CalendarEvent::query()
            ->where('end_date', '<', $now)
            ->where('end_date', '>=', $from)
            ->orderBy('end_date', 'desc')
            ->limit(300)
            ->get();

        $sent = 0;
        foreach ($events as $event) {
            $userIds = array_unique(array_filter(array_merge(
                [$event->user_id],
                is_array($event->attendees) ? array_map('intval', $event->attendees) : []
            )));

            foreach ($userIds as $uid) {
                $cacheKey = 'calendar:missed_notify:'.$event->id.':'.$uid;
                if (Cache::has($cacheKey)) {
                    continue;
                }

                $user = User::query()->where('id', $uid)->where('status', 'active')->first();
                if (! $user) {
                    continue;
                }

                $title = 'موعد انتهى';
                $end = $event->end_date->timezone(config('app.timezone'))->format('Y-m-d H:i');
                $message = 'انتهى الموعد «'.$event->title.'» ('.$end.'). راجع التقويم إن احتجت متابعة.';

                if ($dryRun) {
                    $this->line("[dry-run] user {$uid} event {$event->id} {$event->title}");
                    $sent++;

                    continue;
                }

                /** @var int $missedCount عدد إشعارات «موعد انتهى» لهذا المستخدم خلال نافذة زمنية — تصعيد أولوية قواعدي */
                $streakKey = 'calendar:missed_notify_streak:'.$uid;
                $missedCount = (int) Cache::get($streakKey, 0);
                $priority = match (true) {
                    $missedCount >= 6 => \App\Enums\NotificationPriority::CRITICAL->value,
                    $missedCount >= 3 => \App\Enums\NotificationPriority::HIGH->value,
                    default => \App\Enums\NotificationPriority::NORMAL->value,
                };

                NotificationService::activity(
                    $user,
                    $title,
                    $message,
                    route('calendar.index', [
                        'year' => $event->start_date->year,
                        'month' => $event->start_date->month,
                        'view' => 'day',
                        'cursor' => $event->start_date->format('Y-m-d'),
                    ]),
                    'التقويم',
                    ['source' => 'calendar_missed', 'calendar_event_id' => $event->id],
                    $priority,
                );
                Cache::put($cacheKey, true, now()->addDays(400));
                Cache::put($streakKey, $missedCount + 1, now()->addDays(7));
                $sent++;
            }
        }

        $this->info($dryRun ? "Would queue {$sent} notification(s)." : "Sent {$sent} missed-event notification(s).");

        return self::SUCCESS;
    }
}
