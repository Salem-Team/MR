<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Remind users shortly before native calendar events start (organizer + attendees).
 * Deduped per event per reminder horizon via cache so repeats do not spam.
 */
class SendCalendarEventRemindersCommand extends Command
{
    protected $signature = 'calendar:send-reminders
                            {--minutes= : Minutes before start (default: config calendar.reminder_minutes_before)}
                            {--dry-run : List matches only}';

    protected $description = 'Send in-app notifications for upcoming calendar events (deduped).';

    public function handle(): int
    {
        $configured = (int) config('calendar.reminder_minutes_before', 15);
        $minutes = (int) ($this->option('minutes') ?: $configured);
        $minutes = max(5, min(180, $minutes));

        $window = (int) config('calendar.reminder_window_minutes', 8);
        $window = max(2, min(30, $window));

        $dryRun = (bool) $this->option('dry-run');

        $now = now();
        $targetStart = $now->copy()->addMinutes($minutes);
        $lower = $targetStart->copy()->subMinutes((int) ceil($window / 2));
        $upper = $targetStart->copy()->addMinutes((int) ceil($window / 2));

        $events = CalendarEvent::query()
            ->with('user:id,name,tenant_id')
            ->where('start_date', '>=', $lower)
            ->where('start_date', '<=', $upper)
            ->where('start_date', '>', $now)
            ->orderBy('start_date')
            ->limit(200)
            ->get();

        $sent = 0;
        $cacheTtl = max(3600, $minutes * 120);
        $prefix = 'calendar:reminder:'.$minutes.'m:';

        foreach ($events as $event) {
            $cacheKey = $prefix.$event->id;
            if (Cache::has($cacheKey)) {
                continue;
            }

            $userIds = array_filter(array_unique(array_merge(
                [$event->user_id],
                is_array($event->attendees) ? array_map('intval', $event->attendees) : []
            )));

            $start = $event->start_date instanceof Carbon ? $event->start_date : Carbon::parse($event->start_date);
            $when = $start->timezone(config('app.timezone'))->format('Y-m-d H:i');

            $notifiedAny = false;

            foreach ($userIds as $uid) {
                $user = User::query()->where('id', $uid)->where('status', 'active')->first();
                if (! $user) {
                    continue;
                }

                $title = 'تذكير: حدث التقويم';
                $body = '«'.$event->title.'» يبدأ خلال حوالي '.$minutes.' دقيقة ('.$when.').';

                if ($dryRun) {
                    $this->line("[dry-run] User #{$uid} — {$title} — {$body}");
                    $notifiedAny = true;

                    continue;
                }

                NotificationService::activity(
                    $user,
                    $title,
                    $body,
                    route('calendar.index', [
                        'year' => $start->year,
                        'month' => $start->month,
                        'view' => 'day',
                        'cursor' => $start->format('Y-m-d'),
                    ]),
                    'فتح التقويم',
                    ['source' => 'calendar_reminder', 'calendar_event_id' => $event->id],
                    \App\Enums\NotificationPriority::NORMAL->value,
                );
                $notifiedAny = true;
            }

            if ($notifiedAny && ! $dryRun) {
                Cache::put($cacheKey, true, $cacheTtl);
                $sent++;
            } elseif ($dryRun && $notifiedAny) {
                $sent++;
            }
        }

        $this->info($dryRun ? "Would notify for {$sent} event(s)." : "Sent reminders for {$sent} event(s).");

        return self::SUCCESS;
    }
}
