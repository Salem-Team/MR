<?php

namespace App\Http\Controllers\Auth;

use App\Enums\NotificationPriority;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StoreForgotPasswordAdminRequest;
use App\Models\ForgotPasswordRequest;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class ForgotPasswordAdminRequestController extends Controller
{
    public function store(StoreForgotPasswordAdminRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $email = mb_strtolower(trim((string) ($validated['email'] ?? '')));
        $fullName = trim((string) ($validated['full_name'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));
        $preferred = (string) ($validated['preferred_contact_method'] ?? 'either');

        $duplicateRecentPending = ForgotPasswordRequest::query()
            ->where('email', $email)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(15))
            ->exists();

        if (! $duplicateRecentPending) {
            ForgotPasswordRequest::query()->create([
                'email' => $email,
                'full_name' => $fullName !== '' ? $fullName : null,
                'phone' => $phone !== '' ? $phone : null,
                'preferred_contact_method' => in_array($preferred, ['either', 'phone', 'email'], true) ? $preferred : 'either',
                'notes' => $notes !== '' ? $notes : null,
                'status' => 'pending',
                'ip_address' => (string) $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 1024),
            ]);

            NotificationService::notifyUsersWithPermission(
                permissionSlug: 'users.view',
                type: 'warning',
                title: 'طلب استعادة كلمة المرور',
                message: "تم إنشاء طلب استعادة كلمة المرور للحساب: {$email}",
                actionUrl: '/notifications/history',
                actionLabel: 'عرض الإشعارات',
                meta: ['category' => 'security', 'source' => 'forgot_password_request'],
                priority: NotificationPriority::HIGH->value,
                icon: 'tabler-key',
            );
        }

        Log::info('Forgot password admin request submitted', [
            'email_hash' => sha1($email),
            'ip' => (string) $request->ip(),
            'duplicate_recent_pending' => $duplicateRecentPending,
        ]);

        return back()->with('success', 'تم استلام طلبك بنجاح. سيقوم فريق الإدارة بمراجعة الطلب والتواصل معك قريباً.');
    }
}
