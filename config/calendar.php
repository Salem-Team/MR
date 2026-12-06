<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Calendar event reminders (native CalendarEvent rows only)
    |--------------------------------------------------------------------------
    | Command calendar:send-reminders runs on the schedule. It notifies the
    | organizer and attendee users shortly before start_date. Deduped via cache.
    */
    'reminder_minutes_before' => max(5, min(120, (int) env('CALENDAR_REMINDER_MINUTES_BEFORE', 15))),

    /** Match window around the target time so cron every N minutes still catches the event once */
    'reminder_window_minutes' => max(2, min(30, (int) env('CALENDAR_REMINDER_WINDOW_MINUTES', 8))),

    /*
    |--------------------------------------------------------------------------
    | Rule-based ranking (no AI) — used by CalendarSmartLayerService
    |--------------------------------------------------------------------------
    */
    'smart_weights' => [
        'base' => 50,
        'missed_task_or_deadline' => 45,
        'due_today' => 38,
        'within_hours' => 48,
        'within_hours_boost' => 22,
        'frequency_multiplier' => 6,
        'frequency_cap' => 28,
        'meeting_today' => 25,
        'finance_overdue' => 40,
        'tier_critical' => 115,
        'tier_high' => 90,
        'tier_normal' => 65,
    ],

];
