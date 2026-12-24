<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\CacheKeyRegistry;
use App\Support\NotificationPayloadSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;

class NotificationController extends Controller
{
    /**
     * List notifications for the current user (real data from DB) — JSON for panel/API.
     * حل جذري: أي فشل (جدول غير موجود، بيانات تالفة، أي استثناء) يُرجع 200 مع مصفوفة فارغة — لا 500 أبداً.
     * الأداء: كاش لكل مستخدم + per_page (يُبطّل عند إشعار/قراءة)، وحدّ طلبات throttle على المسار.
     */
    public function index(Request $request)
    {
        // استطلاع في الخلفية: لا يستهلك رسالة خطأ/نجاح تنتظر الصفحة التالية
        $request->session()->reflash();

        $safeEmpty = function () use ($request) {
            $perPage = 20;
            try {
                $perPage = max(1, min(100, (int) ($request ? $request->query('per_page', 20) : 20)));
            } catch (\Throwable $e) {
                // ignore
            }

            return response()->json([
                'notifications' => [],
                'unread_count' => 0,
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
            ], 200);
        };

        try {
            $user = null;
            try {
                $user = Auth::user();
            } catch (\Throwable $e) {
                return $safeEmpty();
            }
            if (! $user) {
                return $safeEmpty();
            }
            try {
                if (! $user->can('notifications.view')) {
                    return $safeEmpty();
                }
            } catch (\Throwable $e) {
                Log::debug('Notifications index permission check failed', ['error' => $e->getMessage()]);

                return $safeEmpty();
            }
            try {
                if (! Schema::hasTable('notifications')) {
                    return $safeEmpty();
                }
            } catch (\Throwable $e) {
                return $safeEmpty();
            }

            if (! $user instanceof User) {
                return $safeEmpty();
            }

            $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
            $ttl = max(5, (int) config('cache.ttl.notifications_panel_poll', 25));
            $cacheKey = CacheKeyRegistry::notificationsPanelJson((int) $user->id, $perPage);

            $payload = null;
            try {
                $payload = Cache::remember($cacheKey, $ttl, fn () => $this->buildNotificationsPanelPollPayload($user, $perPage));
            } catch (\Throwable $e) {
                Log::warning('Notifications panel cache unavailable; using live query', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
                $payload = $this->buildNotificationsPanelPollPayload($user, $perPage);
            }

            return response()->json($payload, 200);
        } catch (\Throwable $e) {
            Log::warning('Notifications index failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            try {
                return $safeEmpty();
            } catch (\Throwable $e2) {
                return response()->json(['notifications' => [], 'unread_count' => 0, 'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0]], 200);
            }
        }
    }

    /**
     * Notification history page (Inertia). أي فشل (جدول غير موجود، صلاحية، استثناء) → صفحة فارغة أو توجيه لوجين، لا 500.
     */
    public function history(Request $request)
    {
        $emptyPage = [
            'items' => [],
            'unreadCount' => 0,
            'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0],
        ];

        $renderEmpty = function () use ($emptyPage) {
            try {
                return Inertia::render('Notifications/Index', $emptyPage);
            } catch (\Throwable $e) {
                Log::warning('Notifications history Inertia render failed', ['error' => $e->getMessage()]);

                return redirect()->route('login');
            }
        };

        try {
            $user = null;
            try {
                $user = Auth::user();
            } catch (\Throwable $e) {
                Log::debug('Notifications history Auth::user failed', ['error' => $e->getMessage()]);

                return redirect()->route('login');
            }
            if (! $user) {
                return redirect()->route('login');
            }
            try {
                if (! Schema::hasTable('notifications')) {
                    return $renderEmpty();
                }
            } catch (\Throwable $e) {
                Log::debug('Notifications history Schema::hasTable failed', ['error' => $e->getMessage()]);

                return $renderEmpty();
            }
            try {
                if (! $user->can('notifications.view')) {
                    return $renderEmpty();
                }
            } catch (\Throwable $e) {
                Log::debug('Notifications history permission check failed', ['error' => $e->getMessage()]);

                return $renderEmpty();
            }

            $perPage = max(1, min(100, (int) $request->get('per_page', 20)));
            try {
                $query = $user->notifications()->orderByDesc('created_at');
            } catch (\Throwable $e) {
                Log::warning('Notifications history notifications() failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

                return $renderEmpty();
            }

            $type = $request->string('type')->trim();
            if ($type->isNotEmpty()) {
                try {
                    $query->where('data->type', $type->toString());
                } catch (\Throwable $e) {
                    // استعلام JSON قد يفشل على بعض قواعد البيانات
                    Log::debug('Notifications history type filter failed', ['error' => $e->getMessage()]);
                }
            }
            $dateFrom = $request->string('date_from')->trim();
            if ($dateFrom->isNotEmpty()) {
                try {
                    $query->whereDate('created_at', '>=', $dateFrom->toString());
                } catch (\Throwable $e) {
                    Log::debug('Notifications history date_from filter failed', ['error' => $e->getMessage()]);
                }
            }
            $dateTo = $request->string('date_to')->trim();
            if ($dateTo->isNotEmpty()) {
                try {
                    $query->whereDate('created_at', '<=', $dateTo->toString());
                } catch (\Throwable $e) {
                    Log::debug('Notifications history date_to filter failed', ['error' => $e->getMessage()]);
                }
            }

            try {
                $notifications = $query->paginate($perPage)->withQueryString();
            } catch (\Throwable $e) {
                Log::warning('Notifications history paginate failed', ['error' => $e->getMessage()]);

                return $renderEmpty();
            }

            $items = $this->mapNotificationsToArray($notifications->getCollection());
            $unreadCount = 0;
            try {
                $unreadCount = $user->unreadNotifications()->count();
            } catch (\Throwable $e) {
                Log::debug('Notifications history unread_count failed', ['user_id' => $user->id]);
            }

            try {
                return Inertia::render('Notifications/Index', [
                    'items' => $items,
                    'unreadCount' => $unreadCount,
                    'pagination' => [
                        'current_page' => $notifications->currentPage(),
                        'last_page' => $notifications->lastPage(),
                        'per_page' => $notifications->perPage(),
                        'total' => $notifications->total(),
                    ],
                ]);
            } catch (\Throwable $e) {
                Log::warning('Notifications history final Inertia render failed', ['error' => $e->getMessage()]);

                return $renderEmpty();
            }
        } catch (\Throwable $e) {
            Log::warning('Notifications history failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return $renderEmpty();
        }
    }

    /**
     * @return array{notifications: array, unread_count: int, pagination: array<string, mixed>}
     */
    private function buildNotificationsPanelPollPayload(User $user, int $perPage): array
    {
        $notifications = $user->notifications()
            ->select(['id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at', 'created_at'])
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $items = $this->mapNotificationsToArray($notifications->getCollection());

        $unreadCount = 0;
        try {
            $unreadCount = (int) $user->notifications()->whereNull('read_at')->count();
        } catch (\Throwable $e) {
            Log::debug('Notifications unread_count failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        return [
            'notifications' => $items,
            'unread_count' => $unreadCount,
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ];
    }

    /**
     * تحويل مجموعة الإشعارات لمصفوفة آمنة — لا يرمي أبداً (created_at أو data قد تكون null/تالفة).
     */
    private function mapNotificationsToArray($collection): array
    {
        if (! $collection || ! method_exists($collection, 'map')) {
            return [];
        }

        $items = [];
        foreach ($collection as $n) {
            try {
                $data = $n->data ?? null;
                if (is_string($data)) {
                    $data = json_decode($data, true) ?: [];
                }
                if (! is_array($data)) {
                    $data = [];
                }
                $createdAt = $n->created_at ?? null;
                $safe = NotificationPayloadSanitizer::fromStoredArray($data);
                $items[] = [
                    'id' => $n->id ?? null,
                    'type' => $safe['type'],
                    'title' => $safe['title'],
                    'message' => $safe['message'],
                    'action_url' => $safe['action_url'],
                    'action_label' => $safe['action_label'],
                    'meta' => $safe['meta'],
                    'priority' => $safe['priority'],
                    'icon' => $safe['icon'],
                    'read' => isset($n->read_at) && $n->read_at !== null,
                    'read_at' => isset($n->read_at) && $n->read_at ? $n->read_at->toIso8601String() : null,
                    'created_at' => $createdAt ? $createdAt->toIso8601String() : null,
                    'time_ago' => $createdAt ? $createdAt->diffForHumans() : '',
                ];
            } catch (\Throwable $e) {
                Log::debug('Notification item map skip', ['id' => $n->id ?? null, 'error' => $e->getMessage()]);
            }
        }

        return $items;
    }

    /**
     * Mark a single notification as read.
     */
    public function markRead(Request $request, string $id)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['ok' => false], 401);
        }

        if (! Str::isUuid($id)) {
            return response()->json(['ok' => false, 'message' => 'Invalid notification id'], 422);
        }

        $n = $user->notifications()->where('id', $id)->first();
        if ($n && ! $n->read_at) {
            $n->markAsRead();
            HandleInertiaRequests::forgetNotificationsCache($user->id);
        }

        return response()->json([
            'ok' => true,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllRead(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['ok' => false], 401);
        }

        try {
            $now = now();
            $user->notifications()->whereNull('read_at')->update(['read_at' => $now]);
        } catch (\Throwable $e) {
            Log::warning('Notifications markAllRead bulk update failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            foreach ($user->unreadNotifications as $notification) {
                $notification->markAsRead();
            }
        }
        HandleInertiaRequests::forgetNotificationsCache($user->id);

        return response()->json([
            'ok' => true,
            'unread_count' => 0,
        ]);
    }

    /**
     * Delete a single notification (only own).
     */
    public function destroy(Request $request, string $id)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['ok' => false], 401);
        }

        if (! Str::isUuid($id)) {
            return response()->json(['ok' => false, 'message' => 'Invalid notification id'], 422);
        }

        $n = $user->notifications()->where('id', $id)->first();
        if ($n) {
            $n->delete();
            HandleInertiaRequests::forgetNotificationsCache($user->id);
        }

        if ($request->expectsJson() || $request->header('X-Inertia')) {
            return response()->json([
                'ok' => true,
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        }

        return redirect()->route('notifications.history')->with('success', 'تم حذف الإشعار.');
    }
}
