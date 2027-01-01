<?php

namespace App\Providers;

use App\Models\Client;
use App\Models\Permission;
use App\Models\Project;
use App\Models\User;
use App\Policies\ClientPolicy;
use App\Services\PermissionRegistryService;
use App\Services\ProjectChatAuthorizationService;
use App\Support\Platform\Tenancy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Client::class => ClientPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // واجهة كاملة: نفس User::hasFullUiAccess() (سوبر أدمن + أدمن من pivot + owner/root/superuser).
        // يمنع 403 على الإنتاج لحساب «مدير عام» بدون كل صلاحيات HR في role_permission بينما المحلي يبدو سليماً.
        Gate::before(function ($user, $ability) {
            if (is_string($ability) && Tenancy::deniesPermission($ability)) {
                return false;
            }
            if ($user instanceof User && is_string($ability) && $this->openedByHrSettings($user, $ability)) {
                return true;
            }
            if ($user instanceof User && $user->hasFullUiAccess()) {
                // السوبر أدمن الحقيقي (superadmin/super_admin email/role) → تجاوز كل القيود بلا استثناء.
                if ($user->isSuperAdmin()) {
                    return true;
                }

                /** لا تُفترض مع «واجهة كاملة» لغير السوبر أدمن — تُحدد من pivot فقط */
                if (is_string($ability) && User::permissionRequiresExplicitGrantForFullUiAccess($ability)) {
                    return null;
                }

                return true;
            }
            // صفحة الحضور وسجل اليوم: من لديه تسجيل ذاتي أو إنشاء سجل دون صلاحية عرض كل السجلات.
            if ($user && $ability === 'hr.attendance.view' && (
                $user->hasPermission('hr.attendance.checkin')
                || $user->hasPermission('hr.attendance.create')
            )) {
                return true;
            }
            // عرض ملف عمل مُعيَّن كمدير/عضو فريق دون امتلاك صلاحية work.projects.view العامة
            if ($user && $ability === 'work.projects.view' && ! $user->hasPermission('work.projects.view')) {
                $project = request()->route('project');
                if ($project instanceof Project && ProjectChatAuthorizationService::isDirectProjectMember($user, $project)) {
                    return true;
                }
            }
            // Registry slugs: resolve live via RBAC (tests seed after app boot; avoids stale Gate::define closures).
            if ($user && is_string($ability) && PermissionRegistryService::isRegistryPermissionSlug($ability)) {
                return $user->hasPermission($ability);
            }

            return null;
        });

        $this->registerPermissionGates();

        // مركز محتوى الموقع: أي صلاحية عرض/تعديل مرتبطة باللاندينغ أو محتوى الموقع تفتح الخريطة.
        Gate::define('landing.content.hub', function (?User $user): bool {
            if (! $user instanceof User) {
                return false;
            }
            // السوبر أدمن يملك دائماً صلاحية الدخول لمركز المحتوى.
            if ($user->isSuperAdmin()) {
                return true;
            }
            $slugs = config('landing_content_hub.access_slugs', []);
            if (! is_array($slugs)) {
                return false;
            }
            foreach ($slugs as $slug) {
                if (! is_string($slug) || $slug === '') {
                    continue;
                }
                if ($user->can($slug)) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * hr.settings.manage: طريق إضافي لشاشات إعدادات الموارد البشرية فقط.
     * الصلاحية الأخرى تُمنح داخل هذه المسارات بعينها ولا تنتقل لغيرها (الموظفين، الرواتب، تعيين الورديات…).
     */
    private function openedByHrSettings(User $user, string $ability): bool
    {
        $route = request()->route();
        $name = (string) $route?->getName();
        $area = Str::beforeLast($name, '.');
        $action = Str::afterLast($name, '.');

        if ($area === 'system.settings' || in_array($name, ['system.settings.module.update', 'hr.settings'], true)) {
            // قسم الموارد البشرية وحده من إعدادات الموديولات
            [$actions, $abilities] = [['module', 'update', 'settings'], [
                'settings.system.view', 'settings.system.edit',
                // لروابط البطاقات أعلى الشاشة
                'hr.departments.view', 'hr.designations.view', 'hr.shifts.view', 'hr.appreciations.view', 'hr.employees.edit', 'hr.salaries.view_all',
            ]];
            if ($name !== 'hr.settings' && $route?->parameter('module') !== 'hr') {
                return false;
            }
        } else {
            // الحذف مفتوح فقط حيث تغطيه صلاحية التعديل أصلاً
            $resource = ['index', 'show', 'create', 'store', 'edit', 'update'];
            [$actions, $abilities] = match ($area) {
                'hr.departments' => [$resource, ['hr.departments.view', 'hr.departments.create', 'hr.departments.edit']],
                'hr.designations' => [$resource, ['hr.designations.view', 'hr.designations.create', 'hr.designations.edit']],
                'hr.shifts' => [$resource, ['hr.shifts.view', 'hr.shifts.create', 'hr.shifts.edit']],
                'hr.leave-types' => [['index', 'store', 'update'], ['settings.system.view', 'settings.system.edit']],
                'hr.insurance-plans' => [['index', 'store', 'update', 'destroy'], ['settings.system.view', 'settings.system.edit']],
                'hr.work-sites' => [['index', 'store', 'update', 'destroy'], ['hr.employees.edit']],
                'hr.award-types' => [['index', 'store', 'update', 'destroy'], ['hr.appreciations.view', 'hr.appreciations.create', 'hr.appreciations.edit']],
                'hr.payroll-schema' => [['index', 'store', 'update', 'destroy', 'set-default'], ['hr.salaries.view_all']],
                default => [[], []],
            };
        }

        return in_array($action, $actions, true)
            && in_array($ability, $abilities, true)
            && $user->hasPermission('hr.settings.manage');
    }

    /**
     * Register dynamic Gates for all permissions (مع تخزين مؤقت لتسريع التحميل)
     */
    protected function registerPermissionGates(): void
    {
        // Must resolve via hasPermission (not `false`) so tests that seed after boot
        // (RefreshDatabase + RolesAndPermissionsSeeder in setUp) still authorize correctly.
        $defineRegistryGates = function (): void {
            $knownSlugs = PermissionRegistryService::allRegistrySlugs();
            foreach ($knownSlugs as $slug) {
                if (! Gate::has($slug)) {
                    Gate::define($slug, function ($user) use ($slug) {
                        if ($user === null) {
                            return false;
                        }

                        return $user->hasPermission($slug);
                    });
                }
            }
        };

        try {
            $gateTtl = (int) config('rbac.gates_registry_cache_ttl_seconds', 3600);
            $permissions = Cache::remember('app_permission_slugs', max(60, $gateTtl), function () {
                return Permission::where('is_active', true)->orderBy('slug')->get(['id', 'slug']);
            });

            if ($permissions->isEmpty()) {
                $defineRegistryGates();

                return;
            }

            foreach ($permissions as $permission) {
                Gate::define($permission->slug, function ($user) use ($permission) {
                    // Avoid 500 when user is null (e.g. Inertia prefetch / session edge case)
                    if ($user === null) {
                        return false;
                    }

                    return $user->hasPermission($permission->slug);
                });
            }
        } catch (\Throwable $e) {
            $defineRegistryGates();
        }
    }
}
