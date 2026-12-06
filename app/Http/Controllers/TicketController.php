<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplyTicketRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Http\Traits\AuthorizesCrud;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Exports\CsvFormulaSafe;
use App\Support\Exports\ExportUserFeedback;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TicketController extends Controller
{
    use AuthorizesCrud;

    /**
     * Display a listing of tickets.
     */
    public function index(Request $request): InertiaResponse
    {
        $user = auth()->user();
        $canViewAllTickets = $this->canViewAllTickets($user);
        $query = Ticket::with(['requester', 'assignedAgent', 'client'])
            ->withCount('messages')
            ->latest();

        $this->restrictTicketQueryForClientUser($query, $user);

        // Ticket scope control: without `tickets.view_all`, show only own/requested tickets.
        if ($user->role !== 'client' && ! $canViewAllTickets) {
            $query->where(function ($q) use ($user) {
                $q->where('requester_id', $user->id)
                    ->orWhere('assigned_to', $user->id);
            });
        }

        // Search
        if ($request->has('search') && $request->search !== '') {
            $query->search($request->search);
        }

        // Filter by status
        if ($request->has('status') && $request->status !== '' && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter by priority
        if ($request->has('priority') && $request->priority !== '' && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        // Filter by type
        if ($request->has('type') && $request->type !== '' && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        // Filter by assigned agent
        if ($request->has('assigned_to') && $request->assigned_to !== '') {
            $query->where('assigned_to', $request->assigned_to);
        }

        // Date range filter
        if ($request->has('date_from') && $request->date_from !== '') {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->has('date_to') && $request->date_to !== '') {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $tickets = $query->paginate($this->perPage($request, 15))->withQueryString();

        // Statistics: for restricted roles count only their tickets
        if ($user->role === 'client') {
            $statsQuery = Ticket::query();
            $this->restrictTicketQueryForClientUser($statsQuery, $user);
            $statsRow = (clone $statsQuery)->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed
            ")->first();
            $stats = [
                'total' => (int) ($statsRow->total ?? 0),
                'open' => (int) ($statsRow->open ?? 0),
                'pending' => (int) ($statsRow->pending ?? 0),
                'resolved' => (int) ($statsRow->resolved ?? 0),
                'closed' => (int) ($statsRow->closed ?? 0),
            ];
        } elseif (! $canViewAllTickets) {
            $statsQuery = Ticket::where(function ($q) use ($user) {
                $q->where('requester_id', $user->id)
                    ->orWhere('assigned_to', $user->id);
            });
            $statsRow = (clone $statsQuery)->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed
            ")->first();
            $stats = [
                'total' => (int) ($statsRow->total ?? 0),
                'open' => (int) ($statsRow->open ?? 0),
                'pending' => (int) ($statsRow->pending ?? 0),
                'resolved' => (int) ($statsRow->resolved ?? 0),
                'closed' => (int) ($statsRow->closed ?? 0),
            ];
        } else {
            $statsRow = Ticket::selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed
            ")->first();
            $stats = [
                'total' => (int) ($statsRow->total ?? 0),
                'open' => (int) ($statsRow->open ?? 0),
                'pending' => (int) ($statsRow->pending ?? 0),
                'resolved' => (int) ($statsRow->resolved ?? 0),
                'closed' => (int) ($statsRow->closed ?? 0),
            ];
        }

        // Transform for frontend
        $tickets->getCollection()->transform(function ($ticket) {
            return [
                'id' => $ticket->id,
                'ticketNumber' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'requester' => [
                    'id' => $ticket->requester->id,
                    'name' => $ticket->requester->name,
                    'email' => $ticket->requester->email,
                    'company' => $ticket->client?->company ?? $ticket->requester->company ?? '',
                ],
                'agent' => $ticket->assignedAgent ? $ticket->assignedAgent->name : 'غير معين',
                'agentId' => $ticket->assigned_to,
                'status' => $ticket->status,
                'statusLabel' => $ticket->status_label,
                'statusColor' => $ticket->status_color,
                'priority' => $ticket->priority,
                'priorityLabel' => $ticket->priority_label,
                'priorityColor' => $ticket->priority_color,
                'type' => $ticket->type,
                'typeLabel' => $ticket->type_label,
                'category' => $ticket->category,
                'requestedOn' => $ticket->created_at?->toISOString() ?? null,
                'lastResponse' => $ticket->last_response_at?->toISOString(),
                'hasNewResponse' => $ticket->has_new_response,
                'messagesCount' => $ticket->messages_count ?? 0,
            ];
        });

        // Get agents for filter dropdown (admin, HR, and employees)
        $agents = User::whereIn('role', ['superadmin', 'admin', 'staff', 'hr', 'employee', 'partner'])
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $can = $this->crudCan($request, [
            'create' => 'tickets.create',
            'edit' => 'tickets.edit',
            'delete' => 'tickets.delete',
        ]);
        $can['export'] = $request->user()->can('tickets.export');
        $can['view_all'] = $canViewAllTickets;

        return Inertia::render('Tickets/Index', [
            'tickets' => $tickets,
            'stats' => $stats,
            'agents' => $agents,
            'filters' => $request->only(['search', 'status', 'priority', 'type', 'assigned_to', 'date_from', 'date_to']),
            'can' => $can,
        ]);
    }

    /**
     * Show the form for creating a new ticket.
     */
    public function create(): InertiaResponse
    {
        $agents = User::whereIn('role', ['superadmin', 'admin', 'staff', 'hr'])
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $types = [
            ['value' => 'support', 'label' => 'دعم فني'],
            ['value' => 'bug', 'label' => 'خلل تقني'],
            ['value' => 'feature', 'label' => 'طلب ميزة'],
            ['value' => 'inquiry', 'label' => 'استفسار'],
            ['value' => 'complaint', 'label' => 'شكوى'],
            ['value' => 'general', 'label' => 'عام'],
        ];

        $priorities = [
            ['value' => 'low', 'label' => 'منخفضة'],
            ['value' => 'medium', 'label' => 'متوسطة'],
            ['value' => 'high', 'label' => 'عالية'],
            ['value' => 'urgent', 'label' => 'عاجلة'],
        ];

        return Inertia::render('Tickets/Create', [
            'agents' => $agents,
            'types' => $types,
            'priorities' => $priorities,
        ]);
    }

    /**
     * Store a newly created ticket.
     */
    public function store(StoreTicketRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['ticket_number'] = Ticket::generateTicketNumber();
        $data['requester_id'] = auth()->id();

        $user = auth()->user();
        if ($user->role === 'client') {
            $clientId = $user->resolveLinkedClientId();
            if ($clientId !== null) {
                $data['client_id'] = $clientId;
            }
        }

        $ticket = Ticket::create($data);

        if (! empty($data['client_id'])) {
            \App\Models\ClientActivity::log(
                $data['client_id'],
                auth()->id(),
                'ticket_created',
                'تم إنشاء تذكرة شكوى: '.$ticket->ticket_number.' - '.$ticket->subject,
                'Ticket',
                $ticket->id,
                null,
                $ticket->ticket_number
            );
        }

        // Create initial message if description is provided
        if (! empty($data['description'])) {
            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => auth()->id(),
                'message' => $data['description'],
                'is_internal' => false,
            ]);
        }

        return redirect()->route('tickets.show', $ticket)
            ->with('success', 'تم إنشاء التذكرة بنجاح');
    }

    /**
     * Display the specified ticket.
     */
    public function show(Ticket $ticket): InertiaResponse
    {
        $user = auth()->user();

        $this->assertClientUserCanAccessTicket($user, $ticket);
        $this->assertTicketOwnScopeAccess($user, $ticket);

        $ticket->load(['requester', 'assignedAgent', 'client', 'messages.user']);

        $messages = $ticket->messages->map(function ($message) {
            return [
                'id' => $message->id,
                'message' => $message->message,
                'isInternal' => $message->is_internal,
                'attachments' => $message->attachments,
                'createdAt' => $message->created_at->toISOString(),
                'user' => [
                    'id' => $message->user->id,
                    'name' => $message->user->name,
                    'email' => $message->user->email,
                    'role' => $message->user->role,
                ],
            ];
        });

        // Only show agents dropdown for admins/HR
        $agents = null;
        if ($user->isSuperAdmin() || in_array($user->role, ['admin', 'staff', 'hr', 'employee', 'partner'], true)) {
            $agents = User::whereIn('role', ['superadmin', 'admin', 'staff', 'hr', 'employee', 'partner'])
                ->select('id', 'name')
                ->orderBy('name')
                ->get();
        }

        return Inertia::render('Tickets/Show', [
            'replyMessageMaxChars' => (int) config('tickets.reply_message_max_chars', 65535),
            'ticket' => [
                'id' => $ticket->id,
                'ticketNumber' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'requester' => [
                    'id' => $ticket->requester->id,
                    'name' => $ticket->requester->name,
                    'email' => $ticket->requester->email,
                    'company' => $ticket->client?->company ?? $ticket->requester->company ?? '',
                ],
                'agent' => $ticket->assignedAgent ? [
                    'id' => $ticket->assignedAgent->id,
                    'name' => $ticket->assignedAgent->name,
                ] : null,
                'client' => $ticket->client ? [
                    'id' => $ticket->client->id,
                    'name' => $ticket->client->name,
                    'company' => $ticket->client->company,
                ] : null,
                'status' => $ticket->status,
                'statusLabel' => $ticket->status_label,
                'statusColor' => $ticket->status_color,
                'priority' => $ticket->priority,
                'priorityLabel' => $ticket->priority_label,
                'priorityColor' => $ticket->priority_color,
                'type' => $ticket->type,
                'typeLabel' => $ticket->type_label,
                'category' => $ticket->category,
                'requestedOn' => $ticket->created_at?->toISOString() ?? null,
                'lastResponse' => $ticket->last_response_at?->toISOString(),
                'resolvedAt' => $ticket->resolved_at?->toISOString(),
                'closedAt' => $ticket->closed_at?->toISOString(),
                'resolutionNotes' => $ticket->resolution_notes,
            ],
            'messages' => $messages,
            'agents' => $agents,
        ]);
    }

    /**
     * Show the form for editing the specified ticket.
     */
    public function edit(Ticket $ticket): InertiaResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot edit tickets.');
        }
        $ticket->load(['requester', 'assignedAgent', 'client']);

        $agents = User::whereIn('role', ['superadmin', 'admin', 'staff', 'hr'])
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $types = [
            ['value' => 'support', 'label' => 'دعم فني'],
            ['value' => 'bug', 'label' => 'خلل تقني'],
            ['value' => 'feature', 'label' => 'طلب ميزة'],
            ['value' => 'inquiry', 'label' => 'استفسار'],
            ['value' => 'complaint', 'label' => 'شكوى'],
            ['value' => 'general', 'label' => 'عام'],
        ];

        $priorities = [
            ['value' => 'low', 'label' => 'منخفضة'],
            ['value' => 'medium', 'label' => 'متوسطة'],
            ['value' => 'high', 'label' => 'عالية'],
            ['value' => 'urgent', 'label' => 'عاجلة'],
        ];

        return Inertia::render('Tickets/Edit', [
            'ticket' => [
                'id' => $ticket->id,
                'ticketNumber' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'description' => $ticket->description,
                'status' => $ticket->status,
                'priority' => $ticket->priority,
                'type' => $ticket->type,
                'category' => $ticket->category,
                'assigned_to' => $ticket->assigned_to,
                'client_id' => $ticket->client_id,
            ],
            'agents' => $agents,
            'types' => $types,
            'priorities' => $priorities,
        ]);
    }

    /**
     * Update the specified ticket.
     */
    public function update(UpdateTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot update tickets.');
        }
        $ticket->update($request->validated());

        return redirect()->route('tickets.show', $ticket)
            ->with('success', 'تم تحديث التذكرة بنجاح');
    }

    /**
     * Remove the specified ticket.
     */
    public function destroy(Ticket $ticket): RedirectResponse
    {
        if (auth()->user()->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot delete tickets.');
        }
        $ticket->delete();

        return redirect()->route('tickets.index')
            ->with('success', 'تم حذف التذكرة بنجاح');
    }

    /**
     * Add a reply/message to the ticket.
     */
    public function reply(ReplyTicketRequest $request, Ticket $ticket): RedirectResponse
    {
        $user = auth()->user();

        $this->assertClientUserCanAccessTicket($user, $ticket);

        // Clients cannot create internal messages
        $isInternal = $user->role === 'client' ? false : $request->boolean('is_internal');

        TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'message' => $request->validated('message'),
            'is_internal' => $isInternal,
        ]);

        // Update last response time
        $ticket->updateLastResponse();

        // Update ticket status if it was closed/resolved and requester replies
        if (in_array($ticket->status, ['closed', 'resolved']) && $ticket->requester_id === $user->id) {
            $ticket->reopen();
        }

        return back()->with('success', 'تم إضافة الرد بنجاح');
    }

    /**
     * Update ticket status.
     */
    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->denyClientTicketStaffMutation($request->user());

        $textMax = (int) config('tickets.text_max_chars', 65535);

        $request->validateForm([
            'status' => 'required|in:open,pending,resolved,closed',
            'resolution_notes' => ['nullable', 'string', 'max:'.$textMax],
        ]);

        $status = $request->status;

        if ($status === 'resolved') {
            $ticket->markAsResolved($request->resolution_notes);
        } elseif ($status === 'closed') {
            $ticket->markAsClosed();
        } elseif ($status === 'open' && in_array($ticket->status, ['closed', 'resolved'])) {
            $ticket->reopen();
        } else {
            $ticket->update(['status' => $status]);
        }

        return back()->with('success', 'تم تحديث حالة التذكرة');
    }

    /**
     * Assign ticket to an agent.
     */
    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->denyClientTicketStaffMutation($request->user());

        $request->validateForm([
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        // Allow assigning to admin, HR, or employees (staff)
        if ($request->assigned_to) {
            $user = User::findOrFail($request->assigned_to);
            if (! $user->isSuperAdmin() && ! in_array($user->role, ['admin', 'staff', 'hr', 'employee', 'partner'], true)) {
                return back()->withErrors(['assigned_to' => 'يمكن تعيين التذكرة فقط للموظفين أو فريق الموارد البشرية']);
            }
            $ticket->assignTo($request->assigned_to);
        } else {
            $ticket->update(['assigned_to' => null]);
        }

        return back()->with('success', 'تم تعيين الوكيل بنجاح');
    }

    /**
     * Export tickets to Excel/CSV.
     */
    public function export(Request $request): Response|RedirectResponse
    {
        $this->authorize('tickets.export');
        $user = auth()->user();
        $canViewAllTickets = $this->canViewAllTickets($user);
        $query = Ticket::with(['requester', 'assignedAgent', 'client'])
            ->latest();

        $this->restrictTicketQueryForClientUser($query, $user);

        if ($user->role !== 'client' && ! $canViewAllTickets) {
            $query->where(function ($q) use ($user) {
                $q->where('requester_id', $user->id)
                    ->orWhere('assigned_to', $user->id);
            });
        }

        if ($request->has('search') && $request->search !== '') {
            $query->search($request->search);
        }

        if ($request->has('status') && $request->status !== '' && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('priority') && $request->priority !== '' && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        if ($request->has('type') && $request->type !== '' && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        if ($request->has('assigned_to') && $request->assigned_to !== '') {
            $query->where('assigned_to', $request->assigned_to);
        }

        if ($request->has('date_from') && $request->date_from !== '') {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->has('date_to') && $request->date_to !== '') {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $tickets = $query->get();

        if ($tickets->isEmpty()) {
            return ExportUserFeedback::redirectBackWithExportFailure($request, __('exports.no_data'), 'لا توجد بيانات');
        }

        // Build CSV content
        $csvContent = "\xEF\xBB\xBF"; // UTF-8 BOM for Arabic support
        $csvContent .= "رقم التذكرة,الموضوع,الطالب,البريد الإلكتروني,الحالة,الأولوية,النوع,الوكيل,تاريخ الإنشاء\n";

        foreach ($tickets as $ticket) {
            $status = match ($ticket->status) {
                'open' => 'مفتوحة',
                'pending' => 'معلقة',
                'resolved' => 'محلولة',
                'closed' => 'مغلقة',
                default => $ticket->status,
            };

            $priority = match ($ticket->priority) {
                'low' => 'منخفضة',
                'medium' => 'متوسطة',
                'high' => 'عالية',
                'urgent' => 'عاجلة',
                default => $ticket->priority,
            };

            $type = match ($ticket->type) {
                'support' => 'دعم فني',
                'bug' => 'خلل تقني',
                'feature' => 'طلب ميزة',
                'inquiry' => 'استفسار',
                'complaint' => 'شكوى',
                'general' => 'عام',
                default => $ticket->type ?? 'عام',
            };

            $csvContent .= implode(',', [
                CsvFormulaSafe::quotedCell((string) $ticket->ticket_number),
                CsvFormulaSafe::quotedCell((string) $ticket->subject),
                CsvFormulaSafe::quotedCell((string) ($ticket->requester?->name ?? '')),
                CsvFormulaSafe::quotedCell((string) ($ticket->requester?->email ?? '')),
                CsvFormulaSafe::quotedCell((string) $status),
                CsvFormulaSafe::quotedCell((string) $priority),
                CsvFormulaSafe::quotedCell((string) $type),
                CsvFormulaSafe::quotedCell((string) ($ticket->assignedAgent?->name ?? 'غير معين')),
                CsvFormulaSafe::quotedCell((string) ($ticket->created_at?->format('Y-m-d H:i:s') ?? '')),
            ])."\n";
        }

        $filename = branding()->exportFilename(
            'tickets_'.now()->format('Y-m-d_H-i-s'),
            'csv'
        );

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Portal clients: scope to CRM client tickets, or tickets they opened without a linked client row.
     */
    private function restrictTicketQueryForClientUser(Builder $query, User $user): void
    {
        if ($user->role !== 'client') {
            return;
        }
        $client = $user->resolveLinkedClient();
        if ($client) {
            $query->where('client_id', $client->id);
        } else {
            $query->where('requester_id', $user->id);
        }
    }

    private function assertClientUserCanAccessTicket(User $user, Ticket $ticket): void
    {
        if ($user->role !== 'client') {
            return;
        }
        $client = $user->resolveLinkedClient();
        if ($client === null || (int) $ticket->client_id !== (int) $client->id) {
            abort(403, 'Unauthorized: You can only view your own client tickets.');
        }
    }

    private function canViewAllTickets(User $user): bool
    {
        return $user->isSuperAdmin() || $user->hasPermission('tickets.view_all');
    }

    private function assertTicketOwnScopeAccess(User $user, Ticket $ticket): void
    {
        if ($user->role === 'client' || $this->canViewAllTickets($user)) {
            return;
        }

        if ((int) $ticket->requester_id !== (int) $user->id && (int) $ticket->assigned_to !== (int) $user->id) {
            abort(403, 'Unauthorized: You can only view your own or assigned tickets.');
        }
    }

    /**
     * Defense in depth: same route middleware may use tickets.edit; clients must never change workflow fields.
     */
    private function denyClientTicketStaffMutation(?User $user): void
    {
        if ($user !== null && $user->role === 'client') {
            abort(403, 'Unauthorized: Clients cannot change ticket status or assignment.');
        }
    }
}
