<?php

namespace App\Services\Calendar;

use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Rule-based calendar ranking, overlap detection, and productivity hints (no ML/AI).
 */
class CalendarSmartLayerService
{
    private const BEHAVIOR_CACHE_TTL_SECONDS = 60 * 60 * 24 * 90;

    /**
     * @param  list<array<string, mixed>>  $events
     * @return array{events: list<array<string, mixed>>, insights: array<string, mixed>}
     */
    public function enrich(User $user, array $events, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $weights = config('calendar.smart_weights', []);
        $base = (int) ($weights['base'] ?? 50);
        $missedTask = (int) ($weights['missed_task_or_deadline'] ?? 45);
        $todayUrgent = (int) ($weights['due_today'] ?? 38);
        $soonHours = (int) ($weights['within_hours'] ?? 48);
        $soonBoost = (int) ($weights['within_hours_boost'] ?? 22);
        $freqMult = (int) ($weights['frequency_multiplier'] ?? 6);
        $freqCap = (int) ($weights['frequency_cap'] ?? 28);
        $meetingToday = (int) ($weights['meeting_today'] ?? 25);
        $financeOverdue = (int) ($weights['finance_overdue'] ?? 40);

        $behavior = $this->getBehaviorMap($user);
        $now = now();

        foreach ($events as $i => $event) {
            $key = $this->eventKey($event);
            $events[$i]['event_key'] = $key;

            $start = Carbon::parse($event['start']);
            $end = Carbon::parse($event['end']);
            $module = (string) ($event['source_module'] ?? 'calendar');
            $kind = (string) ($event['event_kind'] ?? '');

            $score = $base;
            $labels = [];

            $isPast = $end->lt($now);
            $isToday = $start->isSameDay($now);
            $withinSoon = $start->between($now, $now->copy()->addHours($soonHours)) && ! $isPast;

            $missedRelevant = $isPast && in_array($kind, ['task_due', 'roadmap_task_due', 'project_deadline', 'invoice_due', 'contract_end', 'client_follow_up'], true);
            if ($missedRelevant) {
                $score += $missedTask;
                $labels[] = 'متأخر';
            }

            if ($isToday && in_array($module, ['tasks', 'finance', 'projects', 'crm'], true)) {
                $score += $todayUrgent;
                $labels[] = 'اليوم';
            }

            if ($isToday && $module === 'calendar' && ($event['type'] ?? '') === 'meeting') {
                $score += $meetingToday;
                $labels[] = 'اجتماع';
            }

            if ($isToday && $module === 'crm' && $kind === 'client_follow_up') {
                $score += (int) round($meetingToday * 0.85);
                $labels[] = 'متابعة عميل';
            }

            if (($kind === 'invoice_due' || ($event['type'] ?? '') === 'payment_due')
                && str_contains((string) ($event['color'] ?? ''), 'DC2626')) {
                $score += $financeOverdue;
                $labels[] = 'مالية عاجلة';
            }

            if ($withinSoon && ! $isPast) {
                $score += $soonBoost;
                $labels[] = 'قريباً';
            }

            $freq = (int) ($behavior[$key] ?? 0);
            $score += min($freqCap, $freq * $freqMult);

            $tier = 'low';
            if ($score >= (int) ($weights['tier_critical'] ?? 115)) {
                $tier = 'critical';
            } elseif ($score >= (int) ($weights['tier_high'] ?? 90)) {
                $tier = 'high';
            } elseif ($score >= (int) ($weights['tier_normal'] ?? 65)) {
                $tier = 'normal';
            }

            $events[$i]['smart_score'] = $score;
            $events[$i]['smart_tier'] = $tier;
            $events[$i]['smart_labels'] = array_values(array_unique($labels));
            $events[$i]['has_time_conflict'] = false;
        }

        $this->markTimeConflicts($events);

        usort($events, function (array $a, array $b) {
            $sa = (int) ($a['smart_score'] ?? 0);
            $sb = (int) ($b['smart_score'] ?? 0);
            if ($sa !== $sb) {
                return $sb <=> $sa;
            }

            return strcmp((string) $a['start'], (string) $b['start']);
        });

        $insights = [
            'suggestions' => $this->buildSuggestions($user, $events, $rangeStart, $rangeEnd),
            'stats' => [
                'event_count' => count($events),
                'conflict_count' => count(array_filter($events, fn ($e) => ! empty($e['has_time_conflict']))),
            ],
        ];

        return ['events' => array_values($events), 'insights' => $insights];
    }

    public function recordEventOpen(User $user, string $eventKey): void
    {
        $eventKey = preg_replace('/[^a-zA-Z0-9_|.\-:]/', '', $eventKey) ?? '';
        $eventKey = substr($eventKey, 0, 160);
        if ($eventKey === '') {
            return;
        }

        $cacheKey = $this->behaviorCacheKey($user);
        $map = Cache::get($cacheKey, []);
        if (! is_array($map)) {
            $map = [];
        }
        $map[$eventKey] = (int) ($map[$eventKey] ?? 0) + 1;
        if (count($map) > 250) {
            asort($map);
            $map = array_slice($map, -200, 200, true);
        }
        Cache::put($cacheKey, $map, self::BEHAVIOR_CACHE_TTL_SECONDS);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function eventKey(array $event): string
    {
        $mod = (string) ($event['source_module'] ?? 'calendar');

        return $mod.'|'.(string) ($event['id'] ?? '');
    }

    /**
     * @return array<string, int>
     */
    private function getBehaviorMap(User $user): array
    {
        $m = Cache::get($this->behaviorCacheKey($user), []);

        return is_array($m) ? $m : [];
    }

    private function behaviorCacheKey(User $user): string
    {
        $tid = $user->tenant_id ?? 0;

        return 'calendar:behavior:'.$tid.':'.$user->id;
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function markTimeConflicts(array &$events): void
    {
        $byDay = [];
        foreach ($events as $idx => $event) {
            if (! empty($event['all_day'])) {
                continue;
            }
            $day = substr((string) $event['start'], 0, 10);
            $byDay[$day][] = $idx;
        }

        foreach ($byDay as $indices) {
            if (count($indices) < 2) {
                continue;
            }
            usort($indices, function (int $a, int $b) use ($events) {
                return strcmp((string) $events[$a]['start'], (string) $events[$b]['start']);
            });

            $n = count($indices);
            for ($i = 0; $i < $n; $i++) {
                $ia = $indices[$i];
                $endA = Carbon::parse($events[$ia]['end'])->timestamp;
                for ($j = $i + 1; $j < $n; $j++) {
                    $ib = $indices[$j];
                    $startB = Carbon::parse($events[$ib]['start'])->timestamp;
                    if ($startB >= $endA) {
                        break;
                    }
                    $events[$ia]['has_time_conflict'] = true;
                    $events[$ib]['has_time_conflict'] = true;
                    $events[$ia]['smart_labels'] = array_values(array_unique(array_merge(
                        $events[$ia]['smart_labels'] ?? [],
                        ['تعارض وقت']
                    )));
                    $events[$ib]['smart_labels'] = array_values(array_unique(array_merge(
                        $events[$ib]['smart_labels'] ?? [],
                        ['تعارض وقت']
                    )));
                    $events[$ia]['smart_score'] = ((int) ($events[$ia]['smart_score'] ?? 0)) + 15;
                    $events[$ib]['smart_score'] = ((int) ($events[$ib]['smart_score'] ?? 0)) + 15;
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @return list<array{type: string, title: string, message: string, action_url?: string, action_label?: string}>
     */
    private function buildSuggestions(User $user, array $events, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $out = [];

        if (count($events) === 0) {
            $out[] = [
                'type' => 'empty_range',
                'title' => 'تقويمك خالٍ في هذه الفترة',
                'message' => 'أضف موعداً أو راجع المهام لجدولة عملك.',
                'action_url' => $user->can('calendar.create') ? route('calendar.index', ['view' => 'month', 'year' => $rangeStart->year, 'month' => $rangeStart->month]) : null,
                'action_label' => 'فتح التقويم',
            ];
        }

        if ($user->can('work.tasks.view')) {
            $open = $this->countOpenTasksForUser($user);
            if ($open > 0) {
                $out[] = [
                    'type' => 'open_tasks',
                    'title' => 'مهام مفتوحة',
                    'message' => 'لديك '.$open.' مهمة غير مكتملة — جدول وقتاً للمتابعة من التقويم.',
                    'action_url' => route('work.tasks.index'),
                    'action_label' => 'عرض المهام',
                ];
            }
        }

        if ($user->can('viewAny', \App\Models\Client::class)) {
            $stale = $this->countStaleClients();
            if ($stale > 0) {
                $out[] = [
                    'type' => 'crm_followup',
                    'title' => 'متابعة عملاء',
                    'message' => $stale.' عميل بدون نشاط مسجل خلال ٣٠ يوماً — خطط لمكالمة أو زيارة.',
                    'action_url' => route('clients.index'),
                    'action_label' => 'العملاء',
                ];
            }
        }

        $conflicts = count(array_filter($events, fn ($e) => ! empty($e['has_time_conflict'])));
        if ($conflicts >= 2) {
            $out[] = [
                'type' => 'overlap',
                'title' => 'تعارض في المواعيد',
                'message' => 'يوجد مواعيد متزامنة في نفس اليوم — راجع اليوم أو الأسبوع.',
                'action_url' => route('calendar.index', ['view' => 'day', 'cursor' => now()->format('Y-m-d')]),
                'action_label' => 'عرض اليوم',
            ];
        }

        return $out;
    }

    private function countOpenTasksForUser(User $user): int
    {
        $q = Task::query()
            ->whereNotIn('status', ['completed', 'cancelled']);

        if ($user->isSuperAdmin() || ! $user->hasRestrictedWorkDataScope()) {
            return (int) $q->count();
        }

        return (int) $q->where(function ($w) use ($user) {
            $w->where('assigned_to', $user->id)
                ->orWhereHas('subtasks', fn ($sq) => $sq->where('assigned_to', $user->id));
        })->count();
    }

    private function countStaleClients(): int
    {
        try {
            $cutoff = now()->subDays(30);

            return (int) Client::query()
                ->whereIn('status', [Client::STATUS_ACTIVE, Client::STATUS_PROSPECT])
                ->whereDoesntHave('activities', function ($q) use ($cutoff) {
                    $q->where('created_at', '>=', $cutoff);
                })
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
