<?php

namespace App\Services\Calendar;

use App\Models\Attendance;
use App\Models\Client;
use App\Models\Contract;
use App\Models\EmployeeShift;
use App\Models\Finance\Invoice;
use App\Models\Finance\Payment;
use App\Models\Finance\PriceQuote;
use App\Models\Leave;
use App\Models\Project;
use App\Models\RoadmapMilestone;
use App\Models\RoadmapTask;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

/**
 * Aggregates permission-aware calendar rows from HR, work, and finance modules.
 */
class IntegratedCalendarEventsService
{
    private const MAX_EVENTS = 350;

    private const COLOR_HR = '#2563EB';

    private const COLOR_FINANCE = '#059669';

    private const COLOR_TASKS = '#EA580C';

    private const COLOR_PROJECTS = '#0D9488';

    private const COLOR_CONTRACTS = '#0891B2';

    /** CRM — متابعات العملاء (اجتماع/مكالمة مجدولة) */
    private const COLOR_CRM = '#7C3AED';

    /**
     * @return list<array<string, mixed>>
     */
    public function collect(User $user, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        if ($user->role === 'client' || $user->role === 'partner') {
            return [];
        }

        $out = [];
        $rs = $rangeStart->copy()->startOfDay();
        $re = $rangeEnd->copy()->endOfDay();

        $projectIds = $this->visibleProjectIds($user);

        if ($projectIds === []) {
            // No project visibility — still allow HR/finance that do not depend on projects
        }

        $this->appendLeaves($user, $rs, $re, $out);
        $this->appendAttendance($user, $rs, $re, $out);
        $this->appendEmployeeShifts($user, $rs, $re, $out);
        $this->appendProjects($user, $projectIds, $rs, $re, $out);
        $this->appendTasks($user, $projectIds, $rs, $re, $out);
        $this->appendRoadmapMilestones($user, $projectIds, $rs, $re, $out);
        $this->appendRoadmapTasks($user, $projectIds, $rs, $re, $out);
        $this->appendContracts($user, $projectIds, $rs, $re, $out);
        $this->appendFinanceInvoices($user, $projectIds, $rs, $re, $out);
        $this->appendFinancePayments($user, $rs, $re, $out);
        $this->appendFinancePriceQuotes($user, $projectIds, $rs, $re, $out);
        $this->appendCrmClientFollowUps($user, $projectIds, $rs, $re, $out);
        $this->appendProjectRenewalReminders($user, $projectIds, $rs, $re, $out);

        usort($out, fn (array $a, array $b) => strcmp((string) $a['start'], (string) $b['start']));

        if (count($out) > self::MAX_EVENTS) {
            $out = array_slice($out, 0, self::MAX_EVENTS);
        }

        return $out;
    }

    /**
     * @return list<int>|null null = all projects in tenant; [] = none visible
     */
    private function visibleProjectIds(User $user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        if ($user->hasPermission('work.projects.view')) {
            if (! $user->hasRestrictedWorkDataScope()) {
                return null;
            }

            return Project::query()
                ->where(function ($q) use ($user) {
                    $q->where('project_manager_id', $user->id)
                        ->orWhereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id));
                })
                ->pluck('id')
                ->all();
        }

        return Project::query()
            ->where(function ($q) use ($user) {
                $q->where('project_manager_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($tm) => $tm->where('user_id', $user->id));
            })
            ->pluck('id')
            ->all();
    }

    private function projectScope(Builder $q, ?array $projectIds): void
    {
        if ($projectIds === null) {
            return;
        }
        if ($projectIds === []) {
            $q->whereRaw('1 = 0');

            return;
        }
        $q->whereIn('project_id', $projectIds);
    }

    private function safeRoute(string $name, array $parameters = []): ?string
    {
        if (! Route::has($name)) {
            return null;
        }

        try {
            return route($name, $parameters);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $out
     */
    private function appendLeaves(User $user, Carbon $rs, Carbon $re, array &$out): void
    {
        $q = Leave::query()
            ->with(['user:id,name', 'leaveType:id,name'])
            ->inDateRange($rs->toDateString(), $re->toDateString());

        if ($user->isSuperAdmin() || $user->can('hr.leaves.view_all')) {
            // all in range
        } elseif ($user->can('hr.leaves.view')) {
            $q->where('user_id', $user->id);
        } else {
            $q->where('user_id', $user->id)->whereIn('status', ['pending', 'approved']);
        }

        foreach ($q->limit(200)->get() as $leave) {
            $start = $leave->start_date?->copy()->setTime(8, 0);
            $end = $leave->end_date?->copy()->setTime(17, 0);
            if (! $start || ! $end) {
                continue;
            }
            $typeName = $leave->leaveType?->name_ar ?? $leave->leaveType?->name ?? 'إجازة';
            $out[] = $this->row(
                id: 'leave_'.$leave->id,
                title: 'إجازة: '.$leave->user?->name.' — '.$typeName,
                description: ($leave->reason ?? '').' — '.$leave->status_label,
                type: 'leave',
                typeLabel: 'إجازة',
                start: $start,
                end: $end,
                color: self::COLOR_HR,
                allDay: true,
                module: 'hr',
                eventKind: 'leave',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('hr.leaves.show', ['leave' => $leave->id]),
                notes: $leave->status_label,
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $out
     */
    private function appendAttendance(User $user, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('hr.attendance.view')) {
            return;
        }

        $q = Attendance::query()
            ->with('user:id,name')
            ->whereBetween('date', [$rs->toDateString(), $re->toDateString()]);

        if (! $user->isSuperAdmin() && ! $user->can('hr.attendance.view_all')) {
            $q->where('user_id', $user->id);
        }

        foreach ($q->limit(200)->get() as $row) {
            $day = $row->date;
            if (! $day) {
                continue;
            }
            $start = Carbon::parse($day->format('Y-m-d').' '.($row->check_in ? $row->check_in->format('H:i:s') : '09:00:00'));
            $end = Carbon::parse($day->format('Y-m-d').' '.($row->check_out ? $row->check_out->format('H:i:s') : '10:00:00'));
            if ($end->lte($start)) {
                $end = $start->copy()->addHour();
            }
            $out[] = $this->row(
                id: 'attendance_'.$row->id,
                title: 'حضور: '.($row->user?->name ?? 'موظف').' — '.$row->status,
                description: 'سجل حضور يوم '.$day->format('Y-m-d'),
                type: 'attendance',
                typeLabel: 'حضور',
                start: $start,
                end: $end,
                color: self::COLOR_HR,
                allDay: false,
                module: 'hr',
                eventKind: 'attendance',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('hr.attendance.show', ['attendance' => $row->id]),
                user: $row->user ? ['id' => $row->user->id, 'name' => $row->user->name] : null,
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $out
     */
    private function appendEmployeeShifts(User $user, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('hr.shifts.view')) {
            return;
        }

        $q = EmployeeShift::query()
            ->with(['shift', 'user:id,name'])
            ->where('is_active', true)
            ->where(function ($w) use ($rs, $re) {
                $w->whereBetween('effective_from', [$rs->toDateString(), $re->toDateString()])
                    ->orWhereBetween('effective_to', [$rs->toDateString(), $re->toDateString()])
                    ->orWhere(function ($w2) use ($rs, $re) {
                        $w2->where('effective_from', '<=', $rs->toDateString())
                            ->where(function ($w3) use ($re) {
                                $w3->whereNull('effective_to')
                                    ->orWhere('effective_to', '>=', $re->toDateString());
                            });
                    });
            });

        if (! $user->isSuperAdmin() && ! $user->can('hr.employees.view')) {
            $q->where('user_id', $user->id);
        }

        foreach ($q->limit(80)->get() as $es) {
            if (! $es->shift) {
                continue;
            }
            $from = $es->effective_from?->max($rs) ?? $rs;
            $to = $es->effective_to ? Carbon::parse($es->effective_to)->min($re) : $re;
            $out[] = $this->row(
                id: 'emp_shift_'.$es->id,
                title: 'وردية: '.($es->shift->display_name ?? $es->shift->name),
                description: ($es->user?->name ?? '').' — '.$es->shift->formatted_time,
                type: 'shift',
                typeLabel: 'وردية',
                start: $from->copy()->setTime(8, 0),
                end: $to->copy()->setTime(17, 0),
                color: self::COLOR_HR,
                allDay: true,
                module: 'hr',
                eventKind: 'shift',
                editable: false,
                deletable: false,
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendProjects(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if ($projectIds === []) {
            return;
        }
        if (! $user->hasPermission('work.projects.view') && $projectIds === null) {
            return;
        }

        $q = Project::query()
            ->with(['client:id,name', 'projectManager:id,name'])
            ->where(function ($w) use ($rs, $re) {
                $w->whereBetween('start_date', [$rs->toDateString(), $re->toDateString()])
                    ->orWhereBetween('end_date', [$rs->toDateString(), $re->toDateString()])
                    ->orWhere(function ($w2) use ($rs, $re) {
                        $w2->where('start_date', '<=', $rs->toDateString())
                            ->where('end_date', '>=', $re->toDateString());
                    });
            });

        if ($projectIds !== null) {
            $q->whereIn('id', $projectIds);
        }

        foreach ($q->limit(120)->get() as $p) {
            if ($p->start_date) {
                $d = $p->start_date;
                $out[] = $this->row(
                    id: 'project_start_'.$p->id,
                    title: 'بداية المشروع: '.$p->name,
                    description: $p->client?->name ? 'العميل: '.$p->client->name : null,
                    type: 'project',
                    typeLabel: 'بداية مشروع',
                    start: $d->copy()->setTime(9, 0),
                    end: $d->copy()->setTime(10, 0),
                    color: self::COLOR_PROJECTS,
                    allDay: false,
                    module: 'projects',
                    eventKind: 'project_start',
                    editable: false,
                    deletable: false,
                    actionUrl: $this->safeRoute('work.projects.show', ['project' => $p->id]),
                );
            }
            if ($p->end_date) {
                $d = $p->end_date;
                $out[] = $this->row(
                    id: 'project_end_'.$p->id,
                    title: 'موعد انتهاء المشروع: '.$p->name,
                    description: $p->client?->name ? 'العميل: '.$p->client->name : null,
                    type: 'project_deadline',
                    typeLabel: 'انتهاء مشروع',
                    start: $d->copy()->setTime(16, 0),
                    end: $d->copy()->setTime(17, 0),
                    color: self::COLOR_PROJECTS,
                    allDay: false,
                    module: 'projects',
                    eventKind: 'project_deadline',
                    editable: false,
                    deletable: false,
                    actionUrl: $this->safeRoute('work.projects.show', ['project' => $p->id]),
                );
            }
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendProjectRenewalReminders(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if ($projectIds === []) {
            return;
        }
        if (! $user->hasPermission('work.projects.view') && $projectIds === null) {
            return;
        }

        $q = Project::query()
            ->whereNotNull('renewal_reminder_date')
            ->whereBetween('renewal_reminder_date', [$rs->toDateString(), $re->toDateString()]);

        if ($projectIds !== null) {
            $q->whereIn('id', $projectIds);
        }

        foreach ($q->limit(200)->get() as $p) {
            $d = $p->renewal_reminder_date;
            if (! $d) {
                continue;
            }
            $desc = $p->renewal_note ? (string) $p->renewal_note : 'مراجعة أو تجديد المشروع';
            $out[] = $this->row(
                id: 'project_renewal_'.$p->id,
                title: 'تذكير تجديد المشروع: '.$p->name,
                description: $desc,
                type: 'project_renewal',
                typeLabel: 'تجديد مشروع',
                start: $d->copy()->setTime(8, 0),
                end: $d->copy()->setTime(9, 0),
                color: '#D97706',
                allDay: false,
                module: 'projects',
                eventKind: 'project_renewal',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('work.projects.show', ['project' => $p->id]),
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendTasks(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('work.tasks.view')) {
            return;
        }

        $q = Task::query()
            ->with(['project:id,name', 'assignedUser:id,name'])
            ->where(function ($w) use ($rs, $re) {
                $w->whereBetween('due_date', [$rs->toDateString(), $re->toDateString()])
                    ->orWhereBetween('start_date', [$rs->toDateString(), $re->toDateString()]);
            })
            ->whereNotIn('status', ['completed', 'cancelled']);

        if ($user->isSuperAdmin()) {
            // all
        } elseif ($user->hasRestrictedWorkDataScope()) {
            $q->where(function ($w) use ($user) {
                $w->where('assigned_to', $user->id)
                    ->orWhereHas('subtasks', fn ($sq) => $sq->where('assigned_to', $user->id));
            });
        }

        $this->projectScope($q, $projectIds);

        foreach ($q->limit(200)->get() as $t) {
            $date = $t->due_date ?? $t->start_date;
            if (! $date) {
                continue;
            }
            $start = $date->copy()->setTime(10, 0);
            $end = $date->copy()->setTime(11, 0);
            $out[] = $this->row(
                id: 'task_'.$t->id,
                title: 'مهمة: '.$t->name,
                description: $t->project?->name ? 'مشروع: '.$t->project->name : null,
                type: 'task',
                typeLabel: 'مهمة',
                start: $start,
                end: $end,
                color: self::COLOR_TASKS,
                allDay: false,
                module: 'tasks',
                eventKind: 'task_due',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('work.tasks.show', ['task' => $t->id]),
                user: $t->assignedUser ? ['id' => $t->assignedUser->id, 'name' => $t->assignedUser->name] : null,
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendRoadmapMilestones(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('work.projects.view')) {
            return;
        }

        $q = RoadmapMilestone::query()
            ->with(['roadmap.project:id,name'])
            ->whereNotNull('target_date')
            ->whereBetween('target_date', [$rs->toDateString(), $re->toDateString()])
            ->whereHas('roadmap', function ($rq) use ($projectIds) {
                if ($projectIds === []) {
                    $rq->whereRaw('1 = 0');

                    return;
                }
                if ($projectIds !== null) {
                    $rq->whereIn('project_id', $projectIds);
                }
            });

        if ($user->hasRestrictedWorkDataScope() && ! $user->isSuperAdmin()) {
            $allowedRoadmapIds = $user->assignedRoadmapIds();
            if ($allowedRoadmapIds === []) {
                return;
            }
            $q->whereIn('roadmap_id', $allowedRoadmapIds);
        }

        foreach ($q->limit(120)->get() as $m) {
            $d = $m->target_date;
            $out[] = $this->row(
                id: 'milestone_'.$m->id,
                title: 'معلم خارطة: '.$m->name,
                description: $m->roadmap?->project?->name,
                type: 'milestone',
                typeLabel: 'معلم',
                start: $d->copy()->setTime(11, 0),
                end: $d->copy()->setTime(12, 0),
                color: self::COLOR_PROJECTS,
                allDay: false,
                module: 'projects',
                eventKind: 'roadmap_milestone',
                editable: false,
                deletable: false,
                actionUrl: $m->roadmap ? $this->safeRoute('work.roadmap.show', ['roadmap' => $m->roadmap_id]) : null,
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendRoadmapTasks(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('work.projects.view')) {
            return;
        }

        $q = RoadmapTask::query()
            ->with(['roadmap.project:id,name'])
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$rs->toDateString(), $re->toDateString()])
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereHas('roadmap', function ($rq) use ($projectIds) {
                if ($projectIds === []) {
                    $rq->whereRaw('1 = 0');

                    return;
                }
                if ($projectIds !== null) {
                    $rq->whereIn('project_id', $projectIds);
                }
            });

        if ($user->hasRestrictedWorkDataScope() && ! $user->isSuperAdmin()) {
            $q->where(function ($w) use ($user) {
                $w->where('created_by', $user->id)
                    ->orWhereHas('assignees', fn ($aq) => $aq->where('user_id', $user->id));
            });
        }

        foreach ($q->limit(150)->get() as $rt) {
            $d = $rt->due_date;
            $out[] = $this->row(
                id: 'rtask_'.$rt->id,
                title: 'مهمة خارطة: '.$rt->name,
                description: $rt->roadmap?->project?->name,
                type: 'task',
                typeLabel: 'مهمة خارطة',
                start: $d->copy()->setTime(14, 0),
                end: $d->copy()->setTime(15, 0),
                color: self::COLOR_TASKS,
                allDay: false,
                module: 'tasks',
                eventKind: 'roadmap_task_due',
                editable: false,
                deletable: false,
                actionUrl: $rt->roadmap ? $this->safeRoute('work.roadmap.show', ['roadmap' => $rt->roadmap_id]) : null,
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendContracts(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('work.contracts.view')) {
            return;
        }

        $q = Contract::query()
            ->with('client:id,name')
            ->where(function ($w) use ($rs, $re) {
                $w->whereBetween('start_date', [$rs->toDateString(), $re->toDateString()])
                    ->orWhereBetween('end_date', [$rs->toDateString(), $re->toDateString()])
                    ->orWhere(function ($w2) use ($rs, $re) {
                        $w2->where('start_date', '<=', $rs->toDateString())
                            ->where('end_date', '>=', $re->toDateString());
                    });
            });

        if ($user->hasRestrictedWorkDataScope() && ! $user->isSuperAdmin() && $projectIds !== null) {
            if ($projectIds === []) {
                return;
            }
            $clientIds = Project::query()->whereIn('id', $projectIds)->pluck('client_id')->filter()->unique()->all();
            if ($clientIds === []) {
                return;
            }
            $q->whereIn('client_id', $clientIds);
        }

        foreach ($q->limit(100)->get() as $c) {
            if ($c->start_date) {
                $d = $c->start_date;
                $out[] = $this->row(
                    id: 'contract_start_'.$c->id,
                    title: 'بداية عقد: '.($c->subject ?? $c->title ?? '#'.$c->id),
                    description: $c->client?->name,
                    type: 'contract',
                    typeLabel: 'عقد',
                    start: $d->copy()->setTime(9, 0),
                    end: $d->copy()->setTime(10, 0),
                    color: self::COLOR_CONTRACTS,
                    allDay: false,
                    module: 'projects',
                    eventKind: 'contract_start',
                    editable: false,
                    deletable: false,
                    actionUrl: $this->safeRoute('work.contracts.show', ['contract' => $c->id]),
                );
            }
            if ($c->end_date) {
                $d = $c->end_date;
                $out[] = $this->row(
                    id: 'contract_end_'.$c->id,
                    title: 'انتهاء عقد: '.($c->subject ?? $c->title ?? '#'.$c->id),
                    description: $c->client?->name,
                    type: 'contract_end',
                    typeLabel: 'انتهاء عقد',
                    start: $d->copy()->setTime(15, 0),
                    end: $d->copy()->setTime(16, 0),
                    color: self::COLOR_CONTRACTS,
                    allDay: false,
                    module: 'projects',
                    eventKind: 'contract_end',
                    editable: false,
                    deletable: false,
                    actionUrl: $this->safeRoute('work.contracts.show', ['contract' => $c->id]),
                );
            }
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendFinanceInvoices(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('finance.invoices.view')) {
            return;
        }

        $q = Invoice::query()
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$rs->toDateString(), $re->toDateString()])
            ->whereIn('status', ['sent', 'overdue', 'partially_paid']);

        if ($user->hasRestrictedWorkDataScope() && ! $user->isSuperAdmin() && $projectIds !== null) {
            if ($projectIds === []) {
                return;
            }
            $q->whereIn('project_id', $projectIds);
        }

        foreach ($q->limit(120)->get() as $inv) {
            $d = $inv->due_date;
            $isOverdue = $inv->is_overdue;
            $out[] = $this->row(
                id: 'fin_invoice_'.$inv->id,
                title: 'استحقاق فاتورة: '.$inv->invoice_number,
                description: number_format((float) $inv->total, 2).' '.$inv->currency,
                type: 'payment_due',
                typeLabel: 'استحقاق مالي',
                start: $d->copy()->setTime(12, 0),
                end: $d->copy()->setTime(13, 0),
                color: $isOverdue ? '#DC2626' : self::COLOR_FINANCE,
                allDay: false,
                module: 'finance',
                eventKind: 'invoice_due',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('finance.invoices.show', ['invoice' => $inv->id]),
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $out
     */
    private function appendFinancePayments(User $user, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('finance.payments.view')) {
            return;
        }

        $q = Payment::query()
            ->where('status', 'completed')
            ->whereBetween('payment_date', [$rs->toDateString(), $re->toDateString()]);

        foreach ($q->limit(120)->get() as $pay) {
            $d = $pay->payment_date;
            $out[] = $this->row(
                id: 'fin_payment_'.$pay->id,
                title: 'دفعة: '.$pay->payment_number,
                description: number_format((float) $pay->amount, 2).' '.$pay->currency,
                type: 'payment',
                typeLabel: 'دفعة',
                start: $d->copy()->setTime(13, 0),
                end: $d->copy()->setTime(14, 0),
                color: self::COLOR_FINANCE,
                allDay: false,
                module: 'finance',
                eventKind: 'payment',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('finance.payments.show', ['payment' => $pay->id]),
            );
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    /**
     * @param  list<int>|null  $projectIds
     * @param  list<array<string, mixed>>  $out
     */
    private function appendCrmClientFollowUps(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('viewAny', \App\Models\Client::class)) {
            return;
        }

        if (! $user->isSuperAdmin() && $user->hasRestrictedWorkDataScope()) {
            if ($projectIds === []) {
                return;
            }
        }

        $q = Client::query()
            ->whereNotNull('follow_up_at')
            ->whereBetween('follow_up_at', [$rs, $re]);

        if (! $user->isSuperAdmin() && $user->hasRestrictedWorkDataScope() && $projectIds !== null) {
            $clientIds = Project::query()->whereIn('id', $projectIds)->pluck('client_id')->filter()->unique()->values()->all();
            if ($clientIds === []) {
                return;
            }
            $q->whereIn('id', $clientIds);
        }

        foreach ($q->orderBy('follow_up_at')->limit(150)->get() as $c) {
            $at = $c->follow_up_at;
            if (! $at) {
                continue;
            }
            $start = $at->copy();
            $end = $start->copy()->addHour();
            $company = $c->company ? ' — '.$c->company : '';
            $out[] = $this->row(
                id: 'crm_followup_'.$c->id,
                title: 'متابعة عميل: '.$c->name.$company,
                description: $c->phone ? 'هاتف: '.$c->phone : null,
                type: 'meeting',
                typeLabel: 'متابعة CRM',
                start: $start,
                end: $end,
                color: self::COLOR_CRM,
                allDay: false,
                module: 'crm',
                eventKind: 'client_follow_up',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('clients.show', ['client' => $c->id]),
            );
        }
    }

    private function appendFinancePriceQuotes(User $user, ?array $projectIds, Carbon $rs, Carbon $re, array &$out): void
    {
        if (! $user->can('finance.price_quotes.view')) {
            return;
        }

        $q = PriceQuote::query()
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [$rs->toDateString(), $re->toDateString()])
            ->whereIn('status', ['draft', 'sent', 'accepted', 'rejected']);

        if ($user->hasRestrictedWorkDataScope() && ! $user->isSuperAdmin() && $projectIds !== null) {
            if ($projectIds === []) {
                return;
            }
            $clientIds = Project::query()->whereIn('id', $projectIds)->pluck('client_id')->filter()->unique()->all();
            if ($clientIds === []) {
                return;
            }
            $q->whereIn('client_id', $clientIds);
        }

        foreach ($q->limit(80)->get() as $pq) {
            $d = $pq->expiry_date;
            $out[] = $this->row(
                id: 'fin_price_quote_'.$pq->id,
                title: 'انتهاء عرض سعر: '.$pq->quote_number,
                description: $pq->client_name,
                type: 'reminder',
                typeLabel: 'عرض سعر',
                start: $d->copy()->setTime(10, 0),
                end: $d->copy()->setTime(11, 0),
                color: self::COLOR_FINANCE,
                allDay: false,
                module: 'finance',
                eventKind: 'price_quote_expiry',
                editable: false,
                deletable: false,
                actionUrl: $this->safeRoute('finance.price-quotes.show', ['price_quote' => $pq->id]),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        string $id,
        string $title,
        ?string $description,
        string $type,
        string $typeLabel,
        Carbon $start,
        Carbon $end,
        string $color,
        bool $allDay,
        string $module,
        string $eventKind,
        bool $editable,
        bool $deletable,
        ?string $actionUrl = null,
        ?string $notes = null,
        ?array $user = null,
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'type' => $type,
            'type_label' => $typeLabel,
            'start' => $start->format('Y-m-d\TH:i'),
            'end' => $end->format('Y-m-d\TH:i'),
            'color' => $color,
            'all_day' => $allDay,
            'location' => '',
            'user' => $user,
            'attendees' => [],
            'attendee_names' => [],
            'attendees_count' => 0,
            'notes' => $notes,
            'is_recurring' => false,
            'is_public' => false,
            'is_past' => $end->isPast(),
            'is_upcoming' => $start->isFuture(),
            'is_today' => $start->isToday(),
            'editable' => $editable,
            'deletable' => $deletable,
            'source_module' => $module,
            'event_kind' => $eventKind,
            'action_url' => $actionUrl,
        ];
    }
}
