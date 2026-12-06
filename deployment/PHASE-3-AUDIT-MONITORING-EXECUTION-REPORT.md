# Phase 3 — Audit Logs & Monitoring — Execution Report

**Status:** Complete (verified)  
**Date:** 2026-03-20  
**Scope:** DB audit trail (`AuditService` / `AuditLog`), structured file logs (`ActionLogService`), UI access to audit logs, RBAC alignment with observability routes, seeder hardening.

---

## 1) Analysis — Issues & Gaps

| ID | Finding | Severity |
|----|---------|----------|
| A1 | **Permission leak:** `RolesAndPermissionsSeeder` granted **staff/manager/partner** any key matching `.view` / `.edit` / `.create`, and **employee** any `.view` (with exclusions). That included **`audit_logs.view`**, so non-admin users could open `/audit-logs`, `/system-log`, and **`/observability`** (all gated by `can:audit_logs.view`). | **Critical** (cross-cutting confidentiality) |
| A2 | **No dedicated tests** for `AuditService` persistence or for audit log route access control. | Medium |
| A3 | `AuditLog` model exposes `AuditLog::log()` with a **different parameter order** than `AuditService::log()` — easy to misuse when calling the model directly; documented as maintainability risk (no behavior change in this phase). | Low |
| A4 | `ActionLogService` writes to `action` / `security` log channels (```config/logging.php```); no automated test in this phase (optional follow-up with `Log::fake()`). | Low |

**Verified sound:**

- `AuditService::log` catches failures, `report($e)`, returns `null` (no throw) — avoids breaking primary flows.
- `AuditLogController` uses `Gate::authorize('audit_logs.view')` plus route middleware `can:audit_logs.view`.
- `ObservabilityService` records metrics/errors when enabled; respects missing tables.

---

## 2) Implementation / Fixes

### Seeder — remove `audit_logs.*` from broad role grants

**File:** `database/seeders/RolesAndPermissionsSeeder.php`

- **Staff** (and therefore **manager** / **partner**, which reuse `$staffPermissions`): exclude keys starting with `audit_logs.`.
- **Employee:** exclude keys starting with `audit_logs.`.

**Effect:** `audit_logs.view` remains on **superadmin** (all permissions) and **admin** (nearly all), matching intended “settings / compliance” access.

### Tests

| File | Purpose |
|------|---------|
| `tests/Unit/AuditServiceTest.php` | `AuditService::log` persists expected row; `logFailedLoginAttempt` persists `auth` / `login_failed` with `user_id` null and email in `new_values`. |
| `tests/Feature/AuditLogsAccessTest.php` | Seeded employee & staff roles **do not** attach `audit_logs.view`; user without permission gets **403** on `/audit-logs`; admin with pivot gets **200**. |

---

## 3) Validation

**Command:**

```bash
php -d max_execution_time=0 artisan test \
  tests/Unit/AuditServiceTest.php \
  tests/Feature/AuditLogsAccessTest.php \
  tests/Feature/RolesAndPermissionsVerificationTest.php \
  tests/Feature/RbacRouteProtectionTest.php \
  tests/Feature/PermissionDeniedTest.php
```

**Result:** **25 passed** (73 assertions), exit code **0** (~10.5 min on reference run).

---

## 4) Self-Review

- **A1** closed at the source (seeder) rather than only in UI — fixes new environments and re-seeded DBs.
- **Regression:** Existing deployments that already synced old role permissions may still have `audit_logs.view` on staff/employee until **`php artisan db:seed --class=RolesAndPermissionsSeeder`** (or permissions matrix re-sync). Documented as **operational follow-up**.
- **A2** closed with focused unit + feature coverage.

---

## 5) Remaining Risks

1. **Production DBs** seeded before this change: manual re-sync or role edit may be needed to revoke stray `audit_logs.view` from non-admin roles.  
2. **Staff** who legitimately needed audit read access must be granted `audit_logs.view` explicitly via the permissions matrix.  
3. **`AuditLog` is not immutable at DB layer** (no trigger / read-only user); “append-only” is convention — optional future migration to block `UPDATE`/`DELETE`.

---

## 6) Phase 3 Gate — Ready for Phase 4?

| Criterion | Met |
|-----------|-----|
| Audit persistence covered by tests | Yes |
| Audit log UI not leaked to employee/staff by default | Yes |
| RBAC regression suites green | Yes |

**Conclusion:** Phase 3 is **complete and verified**. Next: **Phase 4 — Performance Optimization** (when explicitly started).

---

## 7) Recommendations

- Add a one-time **artisan command** or deployment note: “Re-run `RolesAndPermissionsSeeder` after upgrade to revoke legacy audit access.”  
- Consider `Log::fake()`-based test for `ActionLogService::security` (small, fast).  
- Document `AuditLog::log` vs `AuditService::log` parameter order in a single internal doc or deprecate one entry point.
