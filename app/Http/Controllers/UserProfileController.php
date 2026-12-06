<?php

namespace App\Http\Controllers;

use App\Services\UserProfileConnectionsTabDataService;
use App\Services\UserProfileProjectsTabDataService;
use App\Services\UserProfileTeamsTabDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserProfileController extends Controller
{
    private static function profileCacheTtl(): int
    {
        return (int) config('cache.ttl.user_profile', 600);
    }

    public function show(Request $request, $tab)
    {
        $validTabs = ['profile', 'teams', 'projects', 'connections'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'profile';
        }

        try {
            $user = $request->user();
        } catch (\Throwable $e) {
            return redirect()->route('login');
        }

        if (! $user) {
            return redirect()->route('login');
        }

        try {
            $cacheKey = 'user_profile_'.$user->id.'_'.$tab;
            $payload = Cache::remember($cacheKey, self::profileCacheTtl(), function () use ($user, $tab) {
                $user->load('department');
                $userData = $user->getProfileData();

                $roleLabels = [
                    'superadmin' => 'مدير النظام',
                    'admin' => 'مدير',
                    'staff' => 'موظف إداري',
                    'hr' => 'موارد بشرية',
                    'employee' => 'موظف',
                    'client' => 'عميل',
                    'partner' => 'شريك',
                ];
                $userData['role_label'] = $roleLabels[$user->role ?? ''] ?? $user->role;
                $userData['department_name'] = $user->department?->name;

                $teamData = ['projects' => []];
                if ($tab === 'teams') {
                    $teamData = app(UserProfileTeamsTabDataService::class)->getDataForUser($user);
                }

                $profileData = null;
                if ($tab === 'profile') {
                    $profileData = [
                        'about' => [
                            ['property' => 'الاسم', 'value' => $user->name, 'icon' => 'tabler-user'],
                            ['property' => 'البريد الإلكتروني', 'value' => $user->email, 'icon' => 'tabler-mail'],
                            ['property' => 'الدور', 'value' => $userData['role_label'] ?? $user->role, 'icon' => 'tabler-badge'],
                            ['property' => 'الحالة', 'value' => $user->status === 'active' ? 'نشط' : ($user->status ?? '—'), 'icon' => 'tabler-circle-check'],
                        ],
                        'contacts' => [
                            ['property' => 'الهاتف', 'value' => $user->phone ?? '—', 'icon' => 'tabler-phone'],
                        ],
                        'teams' => [],
                        'overview' => [],
                    ];
                    if ($user->department) {
                        $profileData['about'][] = ['property' => 'القسم', 'value' => $user->department->name, 'icon' => 'tabler-building'];
                    }
                }

                $userPermissions = [];
                if ($tab === 'profile') {
                    $slugs = $user->getPermissionSlugs();
                    $userPermissions = \App\Models\Permission::active()
                        ->whereIn('slug', $slugs)
                        ->get(['slug', 'name_ar', 'name'])
                        ->map(fn ($p) => ['slug' => $p->slug, 'name_ar' => $p->name_ar ?: $p->name])
                        ->values()
                        ->toArray();
                }

                $projectsTabData = null;
                if ($tab === 'projects') {
                    $projectsTabData = app(UserProfileProjectsTabDataService::class)->getDataForUser($user);
                }

                $connectionsTabData = null;
                if ($tab === 'connections') {
                    $connectionsTabData = app(UserProfileConnectionsTabDataService::class)->getDataForUser($user);
                }

                return [
                    'user' => $userData,
                    'teamData' => $teamData,
                    'profileData' => $profileData,
                    'userPermissions' => $userPermissions,
                    'projectsTabData' => $projectsTabData,
                    'connectionsTabData' => $connectionsTabData,
                ];
            });

            return Inertia::render('pages/pages/user-profile/[tab]', [
                'tab' => $tab,
                'user' => $payload['user'],
                'teamData' => $payload['teamData'],
                'profileData' => $payload['profileData'],
                'userPermissions' => $payload['userPermissions'] ?? [],
                'projectsTabData' => $payload['projectsTabData'] ?? null,
                'connectionsTabData' => $payload['connectionsTabData'] ?? null,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('UserProfile show failed', ['tab' => $tab, 'error' => $e->getMessage()]);
            if ($request->header('X-Inertia')) {
                return Inertia::render('errors/UnifiedErrorPage', [
                    'type' => 'server_unavailable',
                    'message' => 'حدث خطأ في تحميل الملف الشخصي.',
                ])->toResponse($request)->setStatusCode(503);
            }

            return redirect()->route('login');
        }
    }

    /**
     * تحديث بيانات المستخدم الأساسية فقط (الاسم + الهاتف) — للمستخدم الحالي.
     */
    public function updateBasic(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validateForm([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'الاسم مطلوب.',
            'name.max' => 'الاسم يجب ألا يتجاوز 255 حرفاً.',
            'phone.max' => 'رقم الهاتف يجب ألا يتجاوز 50 حرفاً.',
        ]);

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
        ]);

        self::forgetProfileCache($user->id);
        \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($user->id);

        return redirect()->back()->with('success', 'تم تحديث البيانات الأساسية بنجاح.');
    }

    /**
     * تفضيلات الإشعارات: محادثات المشاريع، وقائمة كتم لمفاتيح in-app (مثل login_success في meta.event).
     */
    public function updateNotificationPreferences(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $validated = $request->validateForm([
            'notify_project_chat' => ['required', 'boolean'],
            'notification_preferences' => ['sometimes', 'nullable', 'array'],
            'notification_preferences.mute' => ['sometimes', 'array', 'max:40'],
            'notification_preferences.mute.*' => ['string', 'max:64', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'notification_preferences.sound' => ['sometimes', 'boolean'],
            'notification_preferences.sound_preset' => ['sometimes', 'string', 'max:24', Rule::in(['soft', 'chime', 'pulse', 'bright', 'minimal'])],
        ], [
            'notify_project_chat.required' => 'حقل تفضيل الإشعارات مطلوب.',
        ]);

        $data = [
            'notify_project_chat' => $validated['notify_project_chat'],
        ];

        if (array_key_exists('notification_preferences', $validated) && is_array($validated['notification_preferences'])) {
            $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
            $incoming = $validated['notification_preferences'];
            if (array_key_exists('mute', $incoming)) {
                $prefs['mute'] = array_values(array_unique($incoming['mute'] ?? []));
            }
            if (array_key_exists('sound', $incoming)) {
                $prefs['sound'] = (bool) $incoming['sound'];
                if ($prefs['sound'] && isset($prefs['mute']) && is_array($prefs['mute'])) {
                    $prefs['mute'] = array_values(array_filter(
                        $prefs['mute'],
                        static fn ($k) => $k !== 'in_app_sounds'
                    ));
                }
            }
            if (array_key_exists('sound_preset', $incoming) && is_string($incoming['sound_preset'])) {
                $prefs['sound_preset'] = $incoming['sound_preset'];
            }
            $data['notification_preferences'] = $prefs;
        }

        $user->update($data);

        self::forgetProfileCache($user->id);
        \App\Http\Middleware\HandleInertiaRequests::forgetAuthUserCache($user->id);

        return redirect()->back()->with('success', 'تم حفظ تفضيلات الإشعارات.');
    }

    /**
     * Forget profile cache for a user (call when user profile is updated).
     */
    public static function forgetProfileCache(int $userId): void
    {
        foreach (['profile', 'teams', 'projects', 'connections'] as $tab) {
            Cache::forget('user_profile_'.$userId.'_'.$tab);
        }
    }
}
