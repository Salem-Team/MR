<?php

namespace App\Http\Controllers;

use App\Services\UserSecurityActivityService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AccountSecurityController extends Controller
{
    /**
     * سجل نشاط الأمان للمستخدم الحالي فقط (دخول، خروج، جهاز، موقع تقريبي، كلمة المرور، فشل دخول مرتبط بالحساب).
     */
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        try {
            $user = $request->user();
            if (! $user) {
                return redirect()->route('login');
            }

            $limit = max(10, min(200, (int) config('user_security.activity_page_limit', 80)));
            $currentSessionId = $request->session()->getId();

            $rows = UserSecurityActivityService::inertiaEventsForUser($user, $currentSessionId, $limit);

            return Inertia::render('pages/account/Security', [
                'events' => $rows,
                'currentSessionId' => $currentSessionId,
                'geoEnabled' => (bool) config('user_security.geo_lookup_enabled', true),
                'tips' => [
                    'يتم تقدير الموقع من عنوان IP (دقة مدينة تقريبية) وقد لا يظهر خلف جدار ناري أو VPN.',
                    'إذا رأيت نشاطاً غير مألوف، غيّر كلمة المرور فوراً وأبلغ المسؤول.',
                ],
            ]);
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Account security index failed', ['error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'تعذر تحميل صفحة الأمان.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('account.settings')->with('error', 'تعذر تحميل صفحة الأمان.');
        }
    }
}
