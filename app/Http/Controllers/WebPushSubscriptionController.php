<?php

namespace App\Http\Controllers;

use App\Notifications\SystemNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebPushSubscriptionController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:500'],
            'keys.auth' => ['required', 'string', 'max:500'],
            'contentEncoding' => ['nullable', 'string', 'max:50'],
        ]);

        $user->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? 'aesgcm'
        );

        return response()->json(['ok' => true, 'message' => 'Push subscription saved']);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
        ]);

        $user->deletePushSubscription($data['endpoint']);

        return response()->json(['ok' => true, 'message' => 'Push subscription removed']);
    }

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['enabled' => false], 200);
        }

        return response()->json([
            'enabled' => $user->pushSubscriptions()->exists(),
            'vapid_public_key' => (string) config('webpush.vapid.public_key', ''),
        ]);
    }

    public function sendTest(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        if (! $user->pushSubscriptions()->exists()) {
            return response()->json(['ok' => false, 'message' => 'Push is not enabled yet'], 422);
        }

        $user->notify(new SystemNotification(
            type: 'info',
            title: 'إشعار تجريبي',
            message: 'تم إرسال هذا الإشعار للتأكد من وصول إشعارات المتصفح خارج الموقع.',
            actionUrl: '/notifications/history',
            actionLabel: 'فتح سجل الإشعارات',
            meta: ['event' => 'webpush_test', 'category' => 'notifications'],
        ));

        return response()->json(['ok' => true, 'message' => 'Test notification sent']);
    }
}
