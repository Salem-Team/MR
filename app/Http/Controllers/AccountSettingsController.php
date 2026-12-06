<?php

namespace App\Http\Controllers;

use App\Services\UserSecurityActivityService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AccountSettingsController extends Controller
{
    /**
     * عرض صفحة إعدادات الحساب: الأمان (معاينة السجل) + كلمة المرور.
     * تفضيلات الإشعارات تُدار من الملف الشخصي (تبويب الملف).
     */
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            if (! $user) {
                return redirect()->route('login');
            }

            $currentSessionId = $request->session()->getId();
            $previewLimit = 12;

            return Inertia::render('pages/account/Settings', [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'securityPreview' => [
                    'events' => UserSecurityActivityService::inertiaEventsForUser($user, $currentSessionId, $previewLimit)->values()->all(),
                    'currentSessionId' => $currentSessionId,
                    'geoEnabled' => (bool) config('user_security.geo_lookup_enabled', true),
                    'tips' => [
                        'يتم تقدير الموقع من عنوان IP (تقريبي) وقد لا يظهر خلف VPN.',
                        'إذا لاحظت نشاطاً غير مألوف، غيّر كلمة المرور فوراً.',
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Account settings index failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return \Inertia\Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ في تحميل الإعدادات.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('dashboard')->with('error', 'حدث خطأ في تحميل الإعدادات.');
        }
    }
}
