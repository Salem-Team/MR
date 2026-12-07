<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCalendarEventRequest;
use App\Http\Requests\UpdateCalendarEventRequest;
use App\Models\CalendarEvent;
use App\Models\Finance\Invoice as FinanceInvoice;
use App\Models\Finance\Payment as FinancePayment;
use App\Models\User;
use App\Services\Calendar\CalendarBroadcastService;
use App\Services\Calendar\CalendarSmartLayerService;
use App\Services\Calendar\IntegratedCalendarEventsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CalendarController extends Controller
{
    public function __construct(
        private IntegratedCalendarEventsService $integratedCalendarEvents,
        private CalendarSmartLayerService $calendarSmartLayer,
    ) {}

    /**
     * Display the calendar with events
     */
    public function index(Request $request): InertiaResponse
    {
        $user = $request->user();
        $userRole = $user->role;

        $year = max(1970, min(2100, (int) $request->input('year', now()->year)));
        $month = max(1, min(12, (int) $request->input('month', now()->month)));
        $viewRaw = $request->input('view', 'month');
        $view = in_array($viewRaw, ['day', 'week', 'month', 'year'], true) ? $viewRaw : 'month';

        // For clients and partners, show their timeline events (read-only)
        if ($userRole === 'client' || $userRole === 'partner') {
            return $this->clientCalendarView($request, $year, $month, $view);
        }

        [$rangeStart, $rangeEnd, $cursor] = $this->resolveViewRange($request, $year, $month, $view);

        $query = CalendarEvent::query()
            ->with('user:id,name')
            ->where(function ($q) use ($rangeStart, $rangeEnd) {
                $q->whereBetween('start_date', [$rangeStart, $rangeEnd])
                    ->orWhereBetween('end_date', [$rangeStart, $rangeEnd])
                    ->orWhere(function ($q2) use ($rangeStart, $rangeEnd) {
                        $q2->where('start_date', '<=', $rangeEnd)
                            ->where('end_date', '>=', $rangeStart);
                    });
            })
            ->orderBy('start_date', 'asc');

        if ($user->hasRestrictedWorkDataScope()) {
            $query->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereJsonContains('attendees', $user->id);
            });
        } elseif (! $user->isSuperAdmin()) {
            $query->where(function ($q) {
                $q->where('is_public', true)
                    ->orWhere('user_id', auth()->id())
                    ->orWhereJsonContains('attendees', auth()->id());
            });
        }

        $canEdit = $user->can('calendar.edit');
        $canDelete = $user->can('calendar.delete');

        $eventsCollection = $query->get();
        $allAttendeeIds = $eventsCollection->pluck('attendees')->filter()->flatten()->unique()->filter(fn ($id) => is_numeric($id))->values()->all();
        $attendeesMap = empty($allAttendeeIds) ? collect() : User::whereIn('id', $allAttendeeIds)->get(['id', 'name'])->keyBy('id');

        $nativeMapped = $eventsCollection->map(function ($event) use ($canEdit, $canDelete, $attendeesMap) {
            $attendeeNames = [];
            if ($event->attendees && is_array($event->attendees)) {
                foreach ($event->attendees as $id) {
                    if (isset($attendeesMap[$id])) {
                        $attendeeNames[] = $attendeesMap[$id]->name;
                    }
                }
            }

            $isOwner = $event->user_id === auth()->id();
            $linkedDocRenewal = (bool) $event->client_document_id;
            $editable = ! $linkedDocRenewal && $canEdit && ($isOwner || $event->is_public || in_array(auth()->id(), (array) $event->attendees));
            $deletable = ! $linkedDocRenewal && $canDelete && ($isOwner || auth()->user()->isSuperAdmin());

            $meetingPurple = '#7C3AED';
            $defaultCalendar = $event->color ?: '#997B1B';
            $color = $event->type === 'meeting' ? $meetingPurple : $defaultCalendar;

            $typeLabel = $linkedDocRenewal ? 'تجديد مستند' : $event->type_label;

            return [
                'id' => $event->id,
                'title' => $event->title,
                'description' => $event->description,
                'type' => $event->type,
                'meeting_type' => $event->meeting_type,
                'type_label' => $typeLabel,
                'start' => $event->start_date->format('Y-m-d\TH:i'),
                'end' => $event->end_date->format('Y-m-d\TH:i'),
                'color' => $color,
                'all_day' => $event->all_day,
                'location' => $event->location,
                'user' => $event->user ? [
                    'id' => $event->user->id,
                    'name' => $event->user->name,
                ] : null,
                'attendees' => $event->attendees,
                'attendee_names' => $attendeeNames,
                'attendees_count' => count($attendeeNames),
                'notes' => $event->notes,
                'is_recurring' => $event->is_recurring,
                'is_public' => $event->is_public,
                'is_past' => $event->is_past,
                'is_upcoming' => $event->is_upcoming,
                'is_today' => $event->is_today,
                'editable' => $editable,
                'deletable' => $deletable,
                'source_module' => 'calendar',
                'event_kind' => $event->type,
                'action_url' => null,
            ];
        })->all();

        $integrated = $this->integratedCalendarEvents->collect($user, $rangeStart, $rangeEnd);

        $merged = array_values(array_merge($nativeMapped, $integrated));
        $smart = $this->calendarSmartLayer->enrich($user, $merged, $rangeStart, $rangeEnd);
        $merged = $smart['events'];
        $calendarInsights = $smart['insights'];

        $users = User::where('status', 'active')
            ->whereIn('role', ['superadmin', 'admin', 'staff', 'employee'])
            ->select('id', 'name', 'email', 'role')
            ->orderBy('name')
            ->get();

        $clients = \App\Models\Client::where('status', 'active')
            ->select('id', 'name', 'email', 'company', 'sort_order')
            ->registryOrdered()
            ->get();

        return Inertia::render('Calendar', [
            'events' => $merged,
            'users' => $users,
            'clients' => $clients,
            'meetingTypes' => \App\Models\CrmOption::names('meeting_type'),
            'filters' => [
                'year' => $year,
                'month' => $month,
                'view' => $view,
                'cursor' => $cursor->format('Y-m-d'),
                'range_start' => $rangeStart->format('Y-m-d'),
                'range_end' => $rangeEnd->format('Y-m-d'),
            ],
            'moduleFilterOptions' => [
                ['value' => 'calendar', 'label' => 'التقويم', 'color' => '#7C3AED'],
                ['value' => 'hr', 'label' => 'الموارد البشرية', 'color' => '#2563EB'],
                ['value' => 'projects', 'label' => 'المشاريع والعقود', 'color' => '#0D9488'],
                ['value' => 'tasks', 'label' => 'المهام', 'color' => '#EA580C'],
                ['value' => 'finance', 'label' => 'المالية', 'color' => '#059669'],
                ['value' => 'crm', 'label' => 'العملاء / CRM', 'color' => '#7C3AED'],
            ],
            'isReadOnly' => ! $user->can('calendar.edit') && ! $user->can('calendar.create'),
            'canCreate' => $user->can('calendar.create'),
            'canEdit' => $user->can('calendar.edit'),
            'canDelete' => $user->can('calendar.delete'),
            'broadcastTenantKey' => (string) ($user->tenant_id ?? '0'),
            'calendarInsights' => $calendarInsights,
        ]);
    }

    /**
     * Track which calendar rows the user opens (frequency boosts rule-based ordering).
     */
    public function track(Request $request): JsonResponse
    {
        $data = $request->validateForm([
            'event_key' => ['required', 'string', 'max:160'],
        ]);
        $this->calendarSmartLayer->recordEventOpen($request->user(), $data['event_key']);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon}
     */
    private function resolveViewRange(Request $request, int $year, int $month, string $view): array
    {
        $cursorStr = $request->input('cursor');
        try {
            $cursor = $cursorStr ? Carbon::parse($cursorStr)->startOfDay() : Carbon::create($year, $month, 1)->startOfDay();
        } catch (\Throwable) {
            $cursor = Carbon::create($year, $month, 1)->startOfDay();
        }

        return match ($view) {
            'day' => [$cursor->copy()->startOfDay(), $cursor->copy()->endOfDay(), $cursor],
            'week' => [
                $cursor->copy()->startOfWeek(Carbon::SUNDAY)->startOfDay(),
                $cursor->copy()->endOfWeek(Carbon::SATURDAY)->endOfDay(),
                $cursor,
            ],
            'year' => [
                Carbon::create($year, 1, 1)->startOfDay(),
                Carbon::create($year, 12, 31)->endOfDay(),
                $cursor,
            ],
            default => $this->monthGridRange($year, $month, $cursor),
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon}
     */
    private function monthGridRange(int $year, int $month, Carbon $cursor): array
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();
        $gridStart = $first->copy()->subDays($first->dayOfWeek);
        $last = $first->copy()->endOfMonth();
        $gridEnd = $last->copy()->addDays(6 - $last->dayOfWeek)->endOfDay();

        return [$gridStart, $gridEnd, $cursor];
    }

    /**
     * Display client/partner calendar with their timeline events (read-only)
     */
    private function clientCalendarView(Request $request, int $year, int $month, string $view): InertiaResponse
    {
        $user = $request->user();
        [$rangeStart, $rangeEnd, $cursor] = $this->resolveViewRange($request, $year, $month, $view);

        // Find client record by email
        $client = $user->resolveLinkedClient();

        if (! $client) {
            // If no client record found, show empty calendar
            return Inertia::render('Calendar', [
                'events' => [],
                'users' => [],
                'clients' => [],
                'filters' => [
                    'year' => $year,
                    'month' => $month,
                    'view' => $view,
                    'cursor' => $cursor->format('Y-m-d'),
                    'range_start' => $rangeStart->format('Y-m-d'),
                    'range_end' => $rangeEnd->format('Y-m-d'),
                ],
                'isReadOnly' => true,
                'canCreate' => false,
                'canEdit' => false,
                'canDelete' => false,
                'message' => 'لم يتم العثور على سجل العميل. يرجى التواصل مع الدعم لربط حسابك.',
                'calendarInsights' => ['suggestions' => [], 'stats' => ['event_count' => 0, 'conflict_count' => 0]],
            ]);
        }

        // Generate timeline events for the client
        $events = $this->generateClientTimelineEvents($client, $year, $month, $view);
        $smart = $this->calendarSmartLayer->enrich($user, $events, $rangeStart, $rangeEnd);

        return Inertia::render('Calendar', [
            'events' => $smart['events'],
            'users' => [],
            'clients' => [],
            'filters' => [
                'year' => $year,
                'month' => $month,
                'view' => $view,
                'cursor' => $cursor->format('Y-m-d'),
                'range_start' => $rangeStart->format('Y-m-d'),
                'range_end' => $rangeEnd->format('Y-m-d'),
            ],
            'isReadOnly' => true,
            'canCreate' => false,
            'canEdit' => false,
            'canDelete' => false,
            'message' => 'عرض الجدول الزمني الخاص بك - للقراءة فقط',
            'calendarInsights' => $smart['insights'],
        ]);
    }

    /**
     * Generate timeline events for client/partner
     */
    private function generateClientTimelineEvents(\App\Models\Client $client, int $year, int $month, string $view): array
    {
        $events = [];

        // Date range for filtering
        if ($view === 'year') {
            $startDate = "{$year}-01-01";
            $endDate = "{$year}-12-31";
        } else {
            $startDate = "{$year}-{$month}-01";
            $endDate = date('Y-m-t', strtotime($startDate));
        }

        // 1. Project Timeline Events
        $projects = \App\Models\Project::where('client_id', $client->id)
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q2) use ($startDate, $endDate) {
                        $q2->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            })
            ->get();

        foreach ($projects as $project) {
            // Project start event
            if ($project->start_date) {
                $events[] = [
                    'id' => 'project_start_'.$project->id,
                    'title' => 'بداية المشروع: '.$project->name,
                    'description' => 'بداية تنفيذ المشروع: '.$project->name,
                    'type' => 'project_start',
                    'type_label' => 'بداية مشروع',
                    'start' => $project->start_date->format('Y-m-d\T09:00'),
                    'end' => $project->start_date->format('Y-m-d\T10:00'),
                    'color' => '#3B82F6',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'بداية تنفيذ المشروع',
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $project->start_date->isPast(),
                    'is_upcoming' => $project->start_date->isFuture(),
                    'is_today' => $project->start_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'projects',
                    'event_kind' => 'project_start',
                    'action_url' => null,
                ];
            }

            // Project end event
            if ($project->end_date) {
                $events[] = [
                    'id' => 'project_end_'.$project->id,
                    'title' => 'موعد انتهاء المشروع: '.$project->name,
                    'description' => 'الموعد المتوقع لانتهاء المشروع: '.$project->name,
                    'type' => 'project_deadline',
                    'type_label' => 'موعد انتهاء مشروع',
                    'start' => $project->end_date->format('Y-m-d\T17:00'),
                    'end' => $project->end_date->format('Y-m-d\T18:00'),
                    'color' => '#EF4444',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'الموعد المتوقع لانتهاء المشروع',
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $project->end_date->isPast(),
                    'is_upcoming' => $project->end_date->isFuture(),
                    'is_today' => $project->end_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'projects',
                    'event_kind' => 'project_deadline',
                    'action_url' => null,
                ];
            }
        }

        // 2. Contract Timeline Events
        $contracts = \App\Models\Contract::where('client_id', $client->id)
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($q2) use ($startDate, $endDate) {
                        $q2->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            })
            ->get();

        foreach ($contracts as $contract) {
            // Contract start event
            if ($contract->start_date) {
                $events[] = [
                    'id' => 'contract_start_'.$contract->id,
                    'title' => 'بداية العقد: '.$contract->subject,
                    'description' => 'بداية سريان العقد: '.$contract->subject,
                    'type' => 'contract_start',
                    'type_label' => 'بداية عقد',
                    'start' => $contract->start_date->format('Y-m-d\T09:00'),
                    'end' => $contract->start_date->format('Y-m-d\T10:00'),
                    'color' => '#10B981',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'بداية سريان العقد',
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $contract->start_date->isPast(),
                    'is_upcoming' => $contract->start_date->isFuture(),
                    'is_today' => $contract->start_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'projects',
                    'event_kind' => 'contract_start',
                    'action_url' => null,
                ];
            }

            // Contract end event
            if ($contract->end_date) {
                $events[] = [
                    'id' => 'contract_end_'.$contract->id,
                    'title' => 'انتهاء العقد: '.$contract->subject,
                    'description' => 'موعد انتهاء العقد: '.$contract->subject,
                    'type' => 'contract_end',
                    'type_label' => 'انتهاء عقد',
                    'start' => $contract->end_date->format('Y-m-d\T17:00'),
                    'end' => $contract->end_date->format('Y-m-d\T18:00'),
                    'color' => '#F59E0B',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'موعد انتهاء العقد',
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $contract->end_date->isPast(),
                    'is_upcoming' => $contract->end_date->isFuture(),
                    'is_today' => $contract->end_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'projects',
                    'event_kind' => 'contract_end',
                    'action_url' => null,
                ];
            }
        }

        // 3. Invoice Due Dates
        $invoices = FinanceInvoice::query()
            ->where('client_id', $client->id)
            ->whereIn('status', ['sent', 'overdue', 'partially_paid'])
            ->whereBetween('due_date', [$startDate, $endDate])
            ->get();

        foreach ($invoices as $invoice) {
            if ($invoice->due_date) {
                $events[] = [
                    'id' => 'invoice_due_'.$invoice->id,
                    'title' => 'موعد دفع الفاتورة: '.$invoice->invoice_number,
                    'description' => 'موعد استحقاق دفع الفاتورة رقم: '.$invoice->invoice_number.' - المبلغ: '.number_format((float) $invoice->total, 2).' '.$invoice->currency,
                    'type' => 'payment_due',
                    'type_label' => 'موعد دفع',
                    'start' => $invoice->due_date->format('Y-m-d\T12:00'),
                    'end' => $invoice->due_date->format('Y-m-d\T13:00'),
                    'color' => $invoice->is_overdue ? '#DC2626' : '#F59E0B',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'موعد استحقاق دفع الفاتورة - المبلغ: '.number_format((float) $invoice->total, 2).' '.$invoice->currency,
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $invoice->due_date->isPast(),
                    'is_upcoming' => $invoice->due_date->isFuture(),
                    'is_today' => $invoice->due_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'finance',
                    'event_kind' => 'invoice_due',
                    'action_url' => null,
                ];
            }
        }

        // 4. Payment Events
        $payments = FinancePayment::query()
            ->where('client_id', $client->id)
            ->where('status', 'completed')
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->get();

        foreach ($payments as $payment) {
            if ($payment->payment_date) {
                $method = $payment->payment_method ?? '';
                $events[] = [
                    'id' => 'payment_'.$payment->id,
                    'title' => 'دفعة: '.$payment->payment_number,
                    'description' => 'دفعة بمبلغ: '.number_format((float) $payment->amount, 2).' '.$payment->currency.($method ? ' - '.$method : ''),
                    'type' => 'payment',
                    'type_label' => 'دفعة',
                    'start' => $payment->payment_date->format('Y-m-d\T14:00'),
                    'end' => $payment->payment_date->format('Y-m-d\T15:00'),
                    'color' => '#059669',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => 'دفعة بمبلغ: '.number_format((float) $payment->amount, 2).' '.$payment->currency,
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $payment->payment_date->isPast(),
                    'is_upcoming' => $payment->payment_date->isFuture(),
                    'is_today' => $payment->payment_date->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'finance',
                    'event_kind' => 'payment',
                    'action_url' => null,
                ];
            }
        }

        if ($client->follow_up_at) {
            $fuDay = $client->follow_up_at->format('Y-m-d');
            if ($fuDay >= $startDate && $fuDay <= $endDate) {
                $start = $client->follow_up_at->copy();
                $end = $start->copy()->addHour();
                $events[] = [
                    'id' => 'crm_followup_'.$client->id,
                    'title' => 'متابعة مجدولة معكم',
                    'description' => 'موعد متابعة من فريقنا — يمكنكم التواصل عبر البريد أو الهاتف المسجل.',
                    'type' => 'meeting',
                    'type_label' => 'متابعة',
                    'start' => $start->format('Y-m-d\TH:i'),
                    'end' => $end->format('Y-m-d\TH:i'),
                    'color' => '#7C3AED',
                    'all_day' => false,
                    'location' => '',
                    'user' => null,
                    'attendees' => [],
                    'attendee_names' => [],
                    'attendees_count' => 0,
                    'notes' => null,
                    'is_recurring' => false,
                    'is_public' => false,
                    'is_past' => $end->isPast(),
                    'is_upcoming' => $start->isFuture(),
                    'is_today' => $start->isToday(),
                    'editable' => false,
                    'deletable' => false,
                    'source_module' => 'crm',
                    'event_kind' => 'client_follow_up',
                    'action_url' => null,
                ];
            }
        }

        // Sort events by start date
        usort($events, function ($a, $b) {
            return strcmp($a['start'], $b['start']);
        });

        return $events;
    }

    /**
     * Store a newly created calendar event
     */
    public function store(StoreCalendarEventRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['user_id'] = auth()->id();
        $data['type'] = $data['type'] ?? 'meeting';
        $data['color'] = $data['color'] ?? '#997B1B';

        // Get attendees (users and clients)
        $attendeeIds = $data['attendees'] ?? [];
        $attendeeUserIds = [];
        $attendeeClientIds = [];

        // Separate user IDs and client IDs
        foreach ($attendeeIds as $attendeeId) {
            if (is_numeric($attendeeId) && $attendeeId > 0) {
                // Check if it's a user ID
                if (User::where('id', $attendeeId)->exists()) {
                    $attendeeUserIds[] = $attendeeId;
                }
            } elseif (is_string($attendeeId) && str_starts_with($attendeeId, 'client_')) {
                // Client ID format: "client_123"
                $clientId = (int) str_replace('client_', '', $attendeeId);
                $attendeeClientIds[] = $clientId;
            }
        }

        // Update attendees to only include user IDs (for calendar event)
        $data['attendees'] = $attendeeUserIds;

        // Create calendar event
        $event = CalendarEvent::create($data);

        // Log activity for the creator
        if (class_exists(\App\Models\UserActivity::class)) {
            \App\Models\UserActivity::log(
                auth()->id(),
                'create',
                "تم إنشاء اجتماع: {$event->title} - {$event->start_date->format('Y-m-d H:i')}",
                CalendarEvent::class,
                $event->id
            );
        }

        // Send notifications to selected users
        foreach ($attendeeUserIds as $userId) {
            if ($userId !== auth()->id() && class_exists(\App\Models\UserActivity::class)) {
                \App\Models\UserActivity::log(
                    $userId,
                    'create',
                    "تم دعوتك لحضور اجتماع: {$event->title} - {$event->start_date->format('Y-m-d H:i')} من قبل ".auth()->user()->name,
                    CalendarEvent::class,
                    $event->id,
                    [
                        'invited_by' => auth()->id(),
                    ]
                );
            }
        }

        // Send notifications to selected clients
        foreach ($attendeeClientIds as $clientId) {
            $client = \App\Models\Client::find($clientId);
            if ($client && $client->email) {
                // Find user by email (if client has a user account)
                $clientUser = User::where('email', $client->email)->first();
                if ($clientUser && class_exists(\App\Models\UserActivity::class)) {
                    \App\Models\UserActivity::log(
                        $clientUser->id,
                        'create',
                        "تم دعوتك لحضور اجتماع: {$event->title} - {$event->start_date->format('Y-m-d H:i')} من قبل ".auth()->user()->name,
                        CalendarEvent::class,
                        $event->id,
                        [
                            'invited_by' => auth()->id(),
                        ]
                    );
                }
            }
        }

        $this->broadcastCalendarInvalidate($request->user());

        return redirect()->route('calendar.index', [
            'year' => Carbon::parse($data['start_date'])->year,
            'month' => Carbon::parse($data['start_date'])->month,
        ])->with('success', 'تم إنشاء الحدث بنجاح وتم إرسال الإشعارات للمشاركين.');
    }

    /**
     * Update the specified calendar event
     */
    public function update(UpdateCalendarEventRequest $request, CalendarEvent $calendarEvent): RedirectResponse
    {
        $user = auth()->user();
        $canEdit = $user->can('calendar.edit');
        $isOwner = $calendarEvent->user_id === $user->id;
        $isParticipant = in_array($user->id, (array) $calendarEvent->attendees);
        if (! $canEdit || (! $isOwner && ! $calendarEvent->is_public && ! $isParticipant)) {
            abort(403, 'ليس لديك صلاحية لتعديل هذا الحدث.');
        }

        $data = $request->validated();

        $calendarEvent->update($data);

        $this->broadcastCalendarInvalidate($request->user());

        return redirect()->route('calendar.index', [
            'year' => $calendarEvent->start_date->year,
            'month' => $calendarEvent->start_date->month,
        ])->with('success', 'تم تحديث الحدث بنجاح.');
    }

    /**
     * Remove the specified calendar event
     */
    public function destroy(CalendarEvent $calendarEvent): RedirectResponse
    {
        $user = auth()->user();
        if (! $user->can('calendar.delete')) {
            abort(403, 'ليس لديك صلاحية حذف أحداث التقويم.');
        }
        if ($calendarEvent->user_id !== $user->id && ! $user->isSuperAdmin()) {
            return back()->with('error', 'ليس لديك صلاحية لحذف هذا الحدث.');
        }

        $calendarEvent->delete();

        $this->broadcastCalendarInvalidate($user);

        return redirect()->route('calendar.index')->with('success', 'تم حذف الحدث بنجاح.');
    }

    /**
     * Get events for a specific date range (for AJAX requests)
     */
    public function getEvents(Request $request)
    {
        $start = $request->input('start');
        $end = $request->input('end');
        if (! $start || ! $end) {
            return response()->json([]);
        }

        $user = $request->user();
        $rangeStart = Carbon::parse($start)->startOfDay();
        $rangeEnd = Carbon::parse($end)->endOfDay();

        $q = CalendarEvent::query()
            ->where(function ($w) use ($rangeStart, $rangeEnd) {
                $w->whereBetween('start_date', [$rangeStart, $rangeEnd])
                    ->orWhereBetween('end_date', [$rangeStart, $rangeEnd])
                    ->orWhere(function ($w2) use ($rangeStart, $rangeEnd) {
                        $w2->where('start_date', '<=', $rangeEnd)
                            ->where('end_date', '>=', $rangeStart);
                    });
            });

        if ($user->hasRestrictedWorkDataScope()) {
            $q->where(function ($w) use ($user) {
                $w->where('user_id', $user->id)
                    ->orWhereJsonContains('attendees', $user->id);
            });
        } elseif (! $user->isSuperAdmin()) {
            $q->where(function ($w) {
                $w->where('is_public', true)
                    ->orWhere('user_id', auth()->id())
                    ->orWhereJsonContains('attendees', auth()->id());
            });
        }

        $native = $q->get()->map(function ($event) {
            return [
                'id' => $event->id,
                'title' => $event->title,
                'description' => $event->description,
                'type' => $event->type,
                'start' => $event->start_date->format('Y-m-d\TH:i'),
                'end' => $event->end_date->format('Y-m-d\TH:i'),
                'color' => $event->color,
                'all_day' => $event->all_day,
                'location' => $event->location,
                'source_module' => 'calendar',
            ];
        })->all();

        $integrated = $this->integratedCalendarEvents->collect($user, $rangeStart, $rangeEnd);
        $integratedApi = array_map(function (array $row) {
            return [
                'id' => $row['id'],
                'title' => $row['title'],
                'description' => $row['description'] ?? null,
                'type' => $row['type'],
                'start' => $row['start'],
                'end' => $row['end'],
                'color' => $row['color'],
                'all_day' => $row['all_day'],
                'location' => $row['location'] ?? '',
                'source_module' => $row['source_module'] ?? null,
            ];
        }, $integrated);

        $merged = array_values(array_merge($native, $integratedApi));
        usort($merged, fn ($a, $b) => strcmp((string) $a['start'], (string) $b['start']));

        return response()->json($merged);
    }

    private function broadcastCalendarInvalidate(User $user): void
    {
        CalendarBroadcastService::invalidateTenant($user->tenant_id !== null ? (int) $user->tenant_id : null);
    }
}
