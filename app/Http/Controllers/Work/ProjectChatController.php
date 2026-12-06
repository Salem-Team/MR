<?php

namespace App\Http\Controllers\Work;

use App\Events\ProjectChatRoomUpdated;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectChatMessage;
use App\Models\ProjectChatParticipantState;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ProjectChatAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProjectChatController extends Controller
{
    private const MAX_BODY = 10000;

    private const MAX_UPLOAD_BYTES = 52428800; // 50 MB

    /** @var array<string, list<string>> */
    private const MIME_BY_TYPE = [
        ProjectChatMessage::TYPE_IMAGE => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        ProjectChatMessage::TYPE_VIDEO => ['video/mp4', 'video/webm', 'video/quicktime'],
        ProjectChatMessage::TYPE_AUDIO => ['audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/x-wav'],
        ProjectChatMessage::TYPE_FILE => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/plain',
        ],
    ];

    public function index(Request $request, Project $project): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);

        $perPage = min(max((int) $request->query('per_page', 40), 1), 100);
        $afterId = $request->query('after_id');
        $beforeId = $request->query('before_id');
        $deliveredUpTo = $request->query('delivered_up_to');

        if ($deliveredUpTo !== null && $deliveredUpTo !== '') {
            $this->updateDeliveredCursor($request->user(), $project, (int) $deliveredUpTo);
        }

        $query = ProjectChatMessage::query()
            ->where('project_id', $project->id)
            ->select([
                'id',
                'project_id',
                'user_id',
                'type',
                'body',
                'meta',
                'file_path',
                'original_filename',
                'mime_type',
                'file_size',
                'edited_at',
                'created_at',
                'deleted_at',
            ])
            ->with(['user:id,name,profile_picture']);

        if ($afterId !== null && $afterId !== '' && (int) $afterId > 0) {
            $rows = (clone $query)
                ->where('id', '>', (int) $afterId)
                ->orderBy('id')
                ->limit($perPage)
                ->get();
        } elseif ($beforeId !== null && $beforeId !== '' && (int) $beforeId > 0) {
            $rows = (clone $query)
                ->where('id', '<', (int) $beforeId)
                ->orderByDesc('id')
                ->limit($perPage)
                ->get()
                ->reverse()
                ->values();
        } else {
            $rows = (clone $query)
                ->orderByDesc('id')
                ->limit($perPage)
                ->get()
                ->reverse()
                ->values();
        }

        $viewerId = (int) $request->user()->id;
        $needsReceiptMeta = $rows->contains(fn (ProjectChatMessage $m) => (int) $m->user_id === $viewerId);
        $participantStates = $needsReceiptMeta
            ? ProjectChatParticipantState::query()
                ->where('project_id', $project->id)
                ->get(['user_id', 'last_read_message_id', 'last_delivered_message_id'])
                ->keyBy('user_id')
            : collect();

        $skipTyping = $request->boolean('skip_typing');
        $typing = $skipTyping ? [] : $this->readTyping($project->id, $viewerId);

        return response()->json([
            'messages' => $rows->map(fn (ProjectChatMessage $m) => $this->serializeMessage($m, $viewerId, $participantStates))->values(),
            'typing' => $typing,
        ]);
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);

        $validated = $request->validateForm([
            'type' => 'required|string|in:text,image,video,audio,file,location',
            'body' => 'nullable|string|max:'.self::MAX_BODY,
            'meta' => 'nullable|array',
            'meta.lat' => 'nullable|numeric',
            'meta.lng' => 'nullable|numeric',
            'meta.label' => 'nullable|string|max:500',
        ]);

        $type = $validated['type'];
        $body = $validated['body'] ?? null;
        $meta = $validated['meta'] ?? null;

        if ($type === ProjectChatMessage::TYPE_LOCATION) {
            if ($meta === null || ! isset($meta['lat'], $meta['lng'])) {
                return response()->json(['message' => 'الموقع يتطلب خط عرض وطول.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        } elseif ($type === ProjectChatMessage::TYPE_TEXT && ($body === null || trim($body) === '')) {
            return response()->json(['message' => 'نص الرسالة مطلوب.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $message = ProjectChatMessage::create([
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'type' => $type,
            'body' => $body !== null ? trim($body) : null,
            'meta' => $meta,
        ]);

        Log::channel('single')->info('project_chat.message_sent', [
            'project_id' => $project->id,
            'message_id' => $message->id,
            'user_id' => $request->user()->id,
            'type' => $type,
        ]);

        $message->load(['user:id,name,profile_picture']);
        $participantStates = ProjectChatParticipantState::query()
            ->where('project_id', $project->id)
            ->get(['user_id', 'last_read_message_id', 'last_delivered_message_id'])
            ->keyBy('user_id');

        $this->notifyParticipants($project, $message, $request->user());
        $this->broadcastChatSync($project);

        return response()->json([
            'message' => $this->serializeMessage($message, $request->user()->id, $participantStates),
        ], Response::HTTP_CREATED);
    }

    public function upload(Request $request, Project $project): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);

        $validated = $request->validateForm([
            'type' => 'required|string|in:image,video,audio,file',
            'file' => 'required|file|max:'.(self::MAX_UPLOAD_BYTES / 1024),
            'caption' => 'nullable|string|max:'.self::MAX_BODY,
        ]);

        $type = $validated['type'];
        $file = $request->file('file');
        if (! $file->isValid()) {
            Log::channel('single')->warning('project_chat.upload_invalid', ['project_id' => $project->id]);

            return response()->json(['message' => 'ملف غير صالح.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $mime = (string) $file->getMimeType();
        $allowed = self::MIME_BY_TYPE[$type] ?? [];
        if ($allowed !== [] && ! in_array($mime, $allowed, true)) {
            Log::channel('single')->warning('project_chat.upload_rejected_mime', [
                'project_id' => $project->id,
                'mime' => $mime,
                'declared_type' => $type,
            ]);

            return response()->json(['message' => 'نوع الملف غير مسموح.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $filename = Str::uuid().'.'.$ext;
        $path = $file->storeAs("project-chat/{$project->id}", $filename, 'public');

        $message = ProjectChatMessage::create([
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'type' => $type,
            'body' => isset($validated['caption']) ? trim((string) $validated['caption']) : null,
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'file_size' => $file->getSize(),
        ]);

        Log::channel('single')->info('project_chat.file_uploaded', [
            'project_id' => $project->id,
            'message_id' => $message->id,
            'user_id' => $request->user()->id,
            'type' => $type,
            'bytes' => $message->file_size,
        ]);

        $message->load(['user:id,name,profile_picture']);
        $participantStates = ProjectChatParticipantState::query()
            ->where('project_id', $project->id)
            ->get(['user_id', 'last_read_message_id', 'last_delivered_message_id'])
            ->keyBy('user_id');

        $this->notifyParticipants($project, $message, $request->user());
        $this->broadcastChatSync($project);

        return response()->json([
            'message' => $this->serializeMessage($message, $request->user()->id, $participantStates),
        ], Response::HTTP_CREATED);
    }

    public function update(Request $request, Project $project, ProjectChatMessage $chatMessage): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);
        $this->assertMessageInProject($project, $chatMessage);

        if ((int) $chatMessage->user_id !== (int) $request->user()->id) {
            abort(Response::HTTP_FORBIDDEN, 'لا يمكن تعديل رسالة مستخدم آخر.');
        }
        if ($chatMessage->type !== ProjectChatMessage::TYPE_TEXT) {
            return response()->json(['message' => 'يمكن تعديل الرسائل النصية فقط.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validateForm([
            'body' => 'required|string|max:'.self::MAX_BODY,
        ]);

        $chatMessage->body = trim($validated['body']);
        $chatMessage->edited_at = now();
        $chatMessage->save();

        Log::channel('single')->info('project_chat.message_edited', [
            'project_id' => $project->id,
            'message_id' => $chatMessage->id,
            'user_id' => $request->user()->id,
        ]);

        $chatMessage->load(['user:id,name,profile_picture']);
        $participantStates = ProjectChatParticipantState::query()
            ->where('project_id', $project->id)
            ->get(['user_id', 'last_read_message_id', 'last_delivered_message_id'])
            ->keyBy('user_id');

        $response = response()->json([
            'message' => $this->serializeMessage($chatMessage, $request->user()->id, $participantStates),
        ]);
        $this->broadcastChatSync($project);

        return $response;
    }

    public function destroy(Request $request, Project $project, ProjectChatMessage $chatMessage): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);
        $this->assertMessageInProject($project, $chatMessage);

        if ((int) $chatMessage->user_id !== (int) $request->user()->id) {
            abort(Response::HTTP_FORBIDDEN, 'لا يمكن حذف رسالة مستخدم آخر.');
        }

        if ($chatMessage->file_path) {
            try {
                Storage::disk('public')->delete($chatMessage->file_path);
            } catch (\Throwable $e) {
                Log::channel('single')->warning('project_chat.file_delete_failed', [
                    'message_id' => $chatMessage->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $deletedId = (int) $chatMessage->id;
        $chatMessage->delete();

        Log::channel('single')->info('project_chat.message_deleted', [
            'project_id' => $project->id,
            'message_id' => $deletedId,
            'user_id' => $request->user()->id,
        ]);

        $this->broadcastChatDeleted($project, $deletedId);

        return response()->json(['ok' => true]);
    }

    public function state(Request $request, Project $project): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);

        $validated = $request->validateForm([
            'last_read_message_id' => 'nullable|integer|min:0',
            'last_delivered_message_id' => 'nullable|integer|min:0',
        ]);

        $state = ProjectChatParticipantState::query()->firstOrNew([
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
        ]);

        if (array_key_exists('last_read_message_id', $validated) && $validated['last_read_message_id'] !== null) {
            $rid = (int) $validated['last_read_message_id'];
            $state->last_read_message_id = max((int) ($state->last_read_message_id ?? 0), $rid);
        }
        if (array_key_exists('last_delivered_message_id', $validated) && $validated['last_delivered_message_id'] !== null) {
            $did = (int) $validated['last_delivered_message_id'];
            $state->last_delivered_message_id = max((int) ($state->last_delivered_message_id ?? 0), $did);
        }

        $dirty = $state->isDirty(['last_read_message_id', 'last_delivered_message_id']);
        if ($dirty) {
            $state->save();
        }

        return response()->json(['ok' => true]);
    }

    public function typing(Request $request, Project $project): JsonResponse
    {
        $this->authorize('work.projects.view');
        ProjectChatAuthorizationService::ensureCanAccessProject($request->user(), $project);

        $user = $request->user();
        $key = 'project_chat_typing:'.$project->id;
        $map = Cache::get($key, []);
        if (! is_array($map)) {
            $map = [];
        }
        $map[(string) $user->id] = [
            'name' => $user->name,
            'exp' => now()->addSeconds(6)->getTimestamp(),
        ];
        Cache::put($key, $map, 12);

        return response()->json(['ok' => true]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ProjectChatParticipantState>  $participantStates
     * @return array<string, mixed>
     */
    private function serializeMessage(ProjectChatMessage $m, int $viewerId, $participantStates): array
    {
        $url = null;
        if ($m->file_path) {
            $url = '/storage/'.ltrim(str_replace('\\', '/', $m->file_path), '/');
        }

        $others = $participantStates->keys()->filter(fn ($id) => (int) $id !== (int) $m->user_id);
        $seenByAll = true;
        $deliveredToAll = true;
        foreach ($others as $uid) {
            $st = $participantStates->get($uid);
            $lr = (int) ($st?->last_read_message_id ?? 0);
            $ld = (int) ($st?->last_delivered_message_id ?? 0);
            if ($lr < (int) $m->id) {
                $seenByAll = false;
            }
            if ($ld < (int) $m->id) {
                $deliveredToAll = false;
            }
        }

        $isMine = (int) $m->user_id === $viewerId;

        return [
            'id' => $m->id,
            'project_id' => $m->project_id,
            'user_id' => $m->user_id,
            'user' => $m->user ? ['id' => $m->user->id, 'name' => $m->user->name, 'profile_picture' => $m->user->profile_picture] : null,
            'type' => $m->type,
            'body' => $m->body,
            'meta' => $m->meta,
            'file' => $m->file_path ? [
                'url' => $url,
                'original_filename' => $m->original_filename,
                'mime_type' => $m->mime_type,
                'size' => $m->file_size,
            ] : null,
            'edited_at' => $m->edited_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
            'receipts' => $isMine ? [
                'delivered_to_all' => $others->isEmpty() ? true : $deliveredToAll,
                'seen_by_all' => $others->isEmpty() ? true : $seenByAll,
            ] : null,
        ];
    }

    private function assertMessageInProject(Project $project, ProjectChatMessage $chatMessage): void
    {
        if ((int) $chatMessage->project_id !== (int) $project->id) {
            abort(Response::HTTP_NOT_FOUND);
        }
    }

    private function updateDeliveredCursor(User $user, Project $project, int $upToId): void
    {
        if ($upToId <= 0) {
            return;
        }
        $state = ProjectChatParticipantState::query()->firstOrNew([
            'project_id' => $project->id,
            'user_id' => $user->id,
        ]);
        $prev = (int) ($state->last_delivered_message_id ?? 0);
        $next = max($prev, $upToId);
        if ($next === $prev && $state->exists) {
            return;
        }
        $state->last_delivered_message_id = $next;
        $state->save();
    }

    /**
     * @return list<array{name: string, user_id: int}>
     */
    private function readTyping(int $projectId, int $exceptUserId): array
    {
        $key = 'project_chat_typing:'.$projectId;
        $map = Cache::get($key, []);
        if (! is_array($map)) {
            return [];
        }
        $now = now()->getTimestamp();
        $out = [];
        $clean = [];
        foreach ($map as $uid => $row) {
            if (! is_array($row) || ! isset($row['exp'], $row['name'])) {
                continue;
            }
            if ((int) $row['exp'] < $now) {
                continue;
            }
            $clean[$uid] = $row;
            if ((int) $uid === $exceptUserId) {
                continue;
            }
            $out[] = ['user_id' => (int) $uid, 'name' => (string) $row['name']];
        }
        if (count($clean) !== count($map)) {
            Cache::put($key, $clean, 12);
        }

        return $out;
    }

    /**
     * @return list<int>
     */
    private function participantUserIds(Project $project): array
    {
        $project->loadMissing(['teamMembers:id']);
        $ids = collect();
        if ($project->project_manager_id) {
            $ids->push((int) $project->project_manager_id);
        }
        $ids = $ids->merge($project->teamMembers->pluck('id')->map(fn ($id) => (int) $id));
        if ($project->client_id) {
            $email = Client::where('id', $project->client_id)->value('email');
            if ($email) {
                $uid = User::query()->where('role', 'client')->where('email', $email)->value('id');
                if ($uid) {
                    $ids->push((int) $uid);
                }
            }
        }

        return $ids->unique()->values()->all();
    }

    private function broadcastChatSync(Project $project): void
    {
        try {
            if (config('broadcasting.default') === 'null') {
                return;
            }
            broadcast(new ProjectChatRoomUpdated($project->id, 'sync'));
        } catch (\Throwable $e) {
            Log::channel('single')->warning('project_chat.broadcast_sync_failed', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function broadcastChatDeleted(Project $project, int $messageId): void
    {
        try {
            if (config('broadcasting.default') === 'null') {
                return;
            }
            broadcast(new ProjectChatRoomUpdated($project->id, 'deleted', $messageId));
        } catch (\Throwable $e) {
            Log::channel('single')->warning('project_chat.broadcast_delete_failed', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyParticipants(Project $project, ProjectChatMessage $message, User $sender): void
    {
        $ids = collect($this->participantUserIds($project))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter(fn (int $uid) => $uid !== (int) $sender->id)
            ->values()
            ->all();

        if ($ids === []) {
            return;
        }

        $preview = match ($message->type) {
            ProjectChatMessage::TYPE_TEXT => Str::limit((string) $message->body, 120),
            ProjectChatMessage::TYPE_IMAGE => 'صورة',
            ProjectChatMessage::TYPE_VIDEO => 'فيديو',
            ProjectChatMessage::TYPE_AUDIO => 'رسالة صوتية',
            ProjectChatMessage::TYPE_FILE => 'مرفق: '.($message->original_filename ?? 'ملف'),
            ProjectChatMessage::TYPE_LOCATION => 'موقع',
            default => 'رسالة',
        };

        $actionUrl = route('work.projects.show', $project);

        $recipients = User::query()
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'email', 'notify_project_chat']);

        foreach ($recipients as $user) {
            $dedupeKey = 'project_chat_notify:'.$message->id.':'.$user->id;
            if (! Cache::add($dedupeKey, 1, 3600)) {
                continue;
            }
            $notifyFlag = $user->notify_project_chat;
            if ($notifyFlag !== null && ! filter_var($notifyFlag, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            NotificationService::activity(
                $user,
                'محادثة المشروع: '.$project->name,
                $sender->name.': '.$preview,
                $actionUrl,
                'فتح المحادثة',
                ['source' => 'project_chat', 'project_id' => $project->id, 'message_id' => $message->id],
            );
        }
    }
}
