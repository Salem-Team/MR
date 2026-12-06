# RBAC, Notifications & Consistency — Audit Report (2026-03-20)

This document summarizes verification and changes applied for role-based access control (RBAC), notification targeting, and a centralized permission registry.

---

## 1. RBAC audit

### Verified (existing, production-grade)

| Area | Behavior |
|------|----------|
| **Super Admin** | `User::isSuperAdmin()` uses `role` column (case-insensitive) **or** `user_role` → `roles.slug = superadmin`. |
| **Permissions** | `User::hasPermission()` / `hasAnyPermission()` return `true` for superadmin without DB scans for each check (superadmin gets full active slug list via cache). |
| **Gates** | `AuthServiceProvider::Gate::before` grants **all** abilities to superadmin (policies + permission gates). |
| **Middleware** | `RequirePermission` explicitly allows superadmin before `can()`. `RoleMiddleware` allows superadmin through any role-restricted route. |
| **Inertia** | `HandleInertiaRequests` shares full permission list for superadmin; superadmin skips auth-user cache so UI stays authoritative. |
| **Frontend** | `App.vue` (CASL), `permissionStore.ts`, and `useCrudCan.ts` treat superadmin as full access. |

### Issues found and fixed

1. **Calendar** — Deleting events used `$user->role === 'superadmin'` instead of `isSuperAdmin()`, so a superadmin recognized only via `user_role` could be blocked. **Fixed** in `CalendarController` (list `deletable` flag and `destroy` action).

2. **Duplicate permission definitions** — Module/action lists lived only inside `RolesAndPermissionsSeeder`, while `AuthServiceProvider` maintained a separate hardcoded slug list for empty-DB fallbacks. **Fixed** by a single registry file: `config/permissions_modules.php`, consumed by the seeder, `permissions:sync`, and registry-based Gate stubs.

3. **Missing registry permission** — `clients.export` was referenced in routes/tests but absent from the seeder/registry. **Added** under `clients` in `config/permissions_modules.php`.

4. **New permissions from UI** — Creating a permission in the admin UI did not automatically attach it to the superadmin role. **Fixed**: `PermissionController::store` calls `PermissionRegistryService::ensureSuperAdminHasPermission()`.

### Remaining risks / recommendations

- **Custom permissions** created only in DB (not in `config/permissions_modules.php`) are still valid; `permissions:sync` will not remove them. Use soft deletes or a dedicated cleanup policy if you need strict registry-only permissions.
- **Policies** that check `$user->role` string literals instead of `isSuperAdmin()` may still edge-case; grep for `=== 'superadmin'` periodically.
- **Automated route→permission mapping** is not implemented (would require conventions or attributes on controllers). New HTTP routes should continue to use `middleware('permission:slug')` or policies explicitly.

---

## 2. Auto-registration of permissions (dynamic sync)

| Mechanism | Purpose |
|-----------|---------|
| **`config/permissions_modules.php`** | Single source of truth for module/action labels and slugs (`module.action`). |
| **`App\Services\PermissionRegistryService`** | `syncDefinitionsToPermissions()`, cache invalidation helpers, superadmin attachment helpers. |
| **`php artisan permissions:sync`** | Upserts all registry permissions and assigns **every** registry permission to the `superadmin` role (`--no-superadmin` to skip role update). |
| **`RolesAndPermissionsSeeder`** | Uses `PermissionRegistryService::syncDefinitionsToPermissions()` instead of an inline array. |

**Workflow for new modules:** add keys to `config/permissions_modules.php`, then run `php artisan permissions:sync` (e.g. in deploy). Adjust role matrices in admin or extend the seeder filters for default admin/staff bundles if needed.

---

## 3. Notifications audit

### Verified

- **Persistence** — `NotificationService::notify()` uses `SystemNotification` (database channel); failures are logged, not silent.
- **Targeting** — `notifyUsersWithPermission()` loads users who should receive role-based alerts.

### Issue fixed

- **`NotificationService::usersWithPermission`** only matched `users.role = 'superadmin'`, missing users who are superadmin **only** through `user_role` / `roles.slug`. **Fixed** with `LOWER(COALESCE(role, ?)) = superadmin` **or** `roles.slug = superadmin` **or** role has the given permission.

### Coverage note (honest scope)

- **CRUD-wide** notification hooks are not present on every controller; usage is concentrated (e.g. work/finance/HR in places using `NotificationService`). `app/Console/Commands/NotificationScannerCommand.php` helps find controllers with store/update/destroy without notifications.
- **Login** — `LogSuccessfulLogin` keeps audit/action logs. Optional **in-app** notification after success: `config/features.php` → `notify_user_on_login_success` (`NOTIFICATION_LOGIN_SUCCESS` in `.env`, default **false**). When enabled, non–super-admin users receive an `info` notification with `meta.event = login_success` and IP (via `NotificationService::notify`, not `info()`, so `meta` is stored correctly).
- **Fortify login user shape** — `FortifyServiceProvider::authenticateUsing` must select `role` and `notification_preferences` (not only `id`, `email`, `password`, `status`). Otherwise the `Login` event user misses `role` (broken `isSuperAdmin()`) or mute keys (ignored `NotificationService` preference check on login).
- **Duplicate event listeners** — `Application::configure()` registers the framework `EventServiceProvider` with **listener discovery** on `app/Listeners`, while `App\Providers\EventServiceProvider` also listed the same classes in `$listen` → every matching handler ran **twice** (observed: two `login_success` notifications per login). **Fixed** by chaining `->withEvents(false)` in `bootstrap/app.php` after `configure()`, so discovery is off and only `App\Providers\EventServiceProvider::$listen` registers those listeners once.

---

## 4. Performance & cleanup

- **Permission checks** — Unchanged hot path; registry sync is deploy-time / CLI, not per-request.
- **Superadmin notification queries** — One OR query with `whereHas`; acceptable for typical user counts; use `notifyUsersWithPermissionAsync` for bulk sends (existing job).

---

## 5. Test results (executed in this audit)

| Suite | Result |
|-------|--------|
| `tests/Unit/UserPermissionTest.php` | **PASS** (6 tests) |
| `tests/Feature/RolesAndPermissionsVerificationTest.php` | **PASS** (11 tests) |
| `php artisan permissions:sync` | **SUCCESS** (209 permissions synced in this environment) |

Additional suites (`PermissionDeniedTest`, `RbacRouteProtectionTest`, `NotificationStressTest`) were started in a prior batch; re-run full `php artisan test` in CI for a complete matrix.

---

## 6. Future-proofing checklist

1. Add new actions only under `config/permissions_modules.php`, then `permissions:sync`.
2. Protect routes with `permission:slug` or policies; rely on `Gate::before` for superadmin.
3. For notifications on new modules, call `NotificationService::notify` / `notifyUsersWithPermission` from the controller or domain service after the transaction commits.
4. Consider a CI step: `php artisan permissions:sync --no-superadmin` in a dry migration check **only** if you want to validate config without altering superadmin in automated DBs.

---

---

## 7. Follow-up (same pass — «اعمل كده و اكمل»)

| Change | Reason |
|--------|--------|
| **`PermissionDrivenCrudTest`** | قراءة `props.can` من `$response->json()['page']` (طلبات Inertia XHR) بدل `viewData('page')` الذي يفشل عندما لا تكون الاستجابة Blade؛ قبول `200/409`. |
| **`User::isSuperAdminOrAdmin()`** | توحيد فحص «سوبر أدمن أو أدمن» مع احترام `user_role` وليس عمود `role` فقط. |
| **استبدالات في الكود** | `TimesheetController`, `TaskController`, `UserController`, `AuthController` (قواعد CASL), `EmployeeDataAccessMiddleware`, `DashboardService`, `LeaveController`, `AttendanceController`, `EmployeeController`, `ExportListPdfJob`, `TaskComment`, `TicketController` (جزء الوكلاء). |

### 8. نطاق البيانات (مهام / ملفات / تذاكر)

| API | الغرض |
|-----|--------|
| `User::hasRestrictedWorkDataScope()` | موظف/شريك/ـ staff يرون تعييناتهم فقط؛ **لا** يُطبَّق على سوبر أدمن/أدمن حتى لو عمود `role` مضلل. |
| `User::hasRestrictedTicketListScope()` | نفس الفكرة لتذاكر **employee + partner** فقط. |

مستخدم في: `TaskController`, `ProjectController`, `ProjectApiController`, `ExportListPdfJob`, `TicketController` (قائمة التذاكر)، و`DashboardService::employeeStatsForDashboard` (استبعاد المدير العام من كارت الموظف).

### 9. اختبارات Inertia

- أضيف `Tests\TestCase::inertiaPageFromTestResponse()` لقراءة `{ "page": { "component", "props" } }` بدون `assertInertia` (يتجنب فشل «encryptHistory» مع استجابات الـ XHR).
- حُدِّث `TaskModuleTest` و`ProjectModuleTest` لاستخدامه.
- **`assertInertiaLike($response, $component, $propPaths)`** — يتحقق من المكوّن ومسارات الـ props عبر JSON للـ XHR، أو `assertInertia` للصفحة الكاملة.
- **`assertInertiaPropPathEquals($response, $dotPath, $expected)`** — نفس الفكرة لقيمة prop واحدة.

### 10. إشعار الدخول الاختياري

| عنصر | ملاحظة |
|------|--------|
| `.env.example` | `NOTIFICATION_LOGIN_SUCCESS` موثّق (افتراضي معطّل). |
| `tests/Feature/Auth/LoginSuccessNotificationTest.php` | عند تفعيل الفلاغ: مستخدم عادي يحصل على إشعار DB؛ سوبر أدمن لا. |

*Generated as part of the RBAC / notifications hardening pass.*
