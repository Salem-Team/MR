# Phase 2 — Notifications System — Execution Report

**Status:** Complete (verified)  
**Date:** 2026-03-20  
**Scope:** In-app notification pipeline, user preferences (`notification_preferences` / `notify_project_chat`), `NotificationService`, HR permission-request notification property tests.

---

## 1) Analysis — Issues & Gaps

| ID | Finding | Severity |
|----|---------|----------|
| N1 | **No automated proof** that `NotificationService::notify()` actually **skips** sends when `User::acceptsInAppNotification($meta)` is false (only `User` unit tests covered prefs in isolation). | Medium (coverage gap) |
| N2 | `tests/Feature/HR/NotificationDeliveryPropertyTest.php` failed with **403**: users had **no pivot roles / permissions** (empty DB after `migrate:fresh` without seed; `hr_manager` not in seeder role map). | High (false red; blocked notification/HR regression signal) |
| N3 | Same HR tests expected **201/200 JSON** while `PermissionRequestController` returns **302 redirects** for web store/approve/reject/bulk. | Medium (assertions out of sync with app) |
| N4 | **Duplicate `employee_code`** in tight property loops (`rand`-based codes) caused **UNIQUE** violations on SQLite. | High (flaky / failing CI) |
| N5 | `start_time` / `end_time` used **`H:i:s`** in some cases while validation expects **`date_format:H:i`**. | Medium (422 risk) |
| N6 | `SmartAlertService` passes `category` in `meta`; users can mute by **category** key — overlaps with ERP Brain categories (documented risk, unchanged). | Low |

**Architecture (verified sound):**

- `NotificationService::notify` gates on meta via `acceptsInAppNotification` (```101:114:app/Services/NotificationService.php```).
- Roadmap controllers gate **before** direct `->notify()` (```90:106:app/Http/Controllers/Work/RoadmapTaskController.php```).
- Project chat uses **`notify_project_chat`** + `NotificationService::activity` with meta that does not include `event`/`category`/`preference_key`, so in-app mute list does not suppress chat (by design).
- Export jobs pass `event` => `export_complete` for success paths; errors use helpers with **null meta** (failures still notify).

---

## 2) Implementation / Fixes

### Tests

1. **`tests/Unit/NotificationServiceTest.php`**  
   - Added **`notify_skips_when_user_muted_matching_meta_event`**: user with `notification_preferences.mute` containing `login_success` + `notify(..., meta: ['event' => 'login_success'])` → `Notification::assertNothingSent()`.

2. **`tests/Feature/HR/NotificationDeliveryPropertyTest.php`**  
   - `setUp`: seed **`RolesAndPermissionsSeeder`**, clear **`app_permission_slugs`** cache.  
   - Helpers: **`syncEmployeeRole`**, **`syncApproverRole`** (admin pivot for `hr.permission_requests.approve`), **`uniqueEmployeeCode`**.  
   - All flows assign pivot roles so `can:` middleware matches production RBAC.  
   - Assertions updated to **302** for store/approve/reject/bulk.  
   - **`start_date`** used where DB expects dates; **`H:i`** times for early/late/meeting types.  
   - **Unique employee codes** per iteration to avoid SQLite unique violations.

**No production code changes** were required in Phase 2 beyond test hardening; runtime notification behavior was already consistent.

---

## 3) Validation

**Command:**

```bash
php -d max_execution_time=0 artisan test \
  tests/Feature/HR/NotificationDeliveryPropertyTest.php \
  tests/Unit/UserInAppNotificationPreferencesTest.php \
  tests/Unit/NotificationServiceTest.php \
  tests/Unit/SystemNotificationTest.php \
  tests/Feature/NotificationApiTest.php \
  tests/Feature/NotificationSystemTest.php \
  tests/Feature/NotificationStressTest.php \
  tests/Feature/NotificationCommandTest.php \
  tests/Feature/UserProfileNotificationPreferencesTest.php \
  tests/Feature/Auth/LoginSuccessNotificationTest.php \
  tests/Feature/ProjectChatNotificationPreferenceTest.php
```

**Result:** **51 passed** (1965 assertions), exit code **0** (~9.5 min on reference run).

---

## 4) Self-Review

- **N1** closed by bridging prefs → `NotificationService` in a dedicated unit test.  
- **N2–N4** closed by aligning HR property tests with seeded RBAC and realistic HTTP responses.  
- **Re-run:** HR file was re-run after fixing the remaining submission-loop `employee_code` block that still used `rand` (missed in first edit).

---

## 5) Remaining Risks

1. **`$user->notify(...)` outside `NotificationService`** must keep manual `acceptsInAppNotification` checks (roadmap already does); new features should prefer `NotificationService::notify` with meta.  
2. **ERP Brain / category meta** could suppress alerts if a user adds a matching string to `mute` (unlikely via UI but possible via API).  
3. Property tests still run **many iterations** (slow); acceptable for stress, optional to trim for default CI.

---

## 6) Phase 2 Gate — Ready for Phase 3?

| Criterion | Met |
|-----------|-----|
| Central notify path respects mute prefs | Yes (code + unit test) |
| Profile/API/login/export/roadmap/chat paths covered by tests | Yes |
| HR notification property tests green | Yes |

**Conclusion:** Phase 2 is **complete and verified**. Next: **Phase 3 — Audit Logs & Monitoring** (only when explicitly started).

---

## 7) Recommendations

- For JSON APIs, consider `expectsJson()` branches returning **201/200** in `PermissionRequestController` (optional product change; tests now match current web behavior).  
- Add `hr_manager` to seeder role map **or** standardize tests on `staff`/`manager` + explicit permission grants if HR introduces a first-class HR manager role.
