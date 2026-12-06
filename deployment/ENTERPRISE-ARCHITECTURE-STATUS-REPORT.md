# Enterprise Architecture — Status & Roadmap

**Scope:** Honest assessment of the Dar El-Khebra CRM codebase against production-grade SaaS expectations (RBAC, notifications, audit, monitoring, performance, security, testing).  
**Date:** 2026-03-20  
**Note:** Full “rewrite entire codebase” or “test every endpoint in one pass” is not a single deliverable; this document separates **what exists**, **what was tightened recently**, and **recommended phased work**.

**مرجع مقابل لبرنامج المنتج الكامل (15 مرحلة + تقرير نهائي CTO/SRE 8 بنود، بما فيها طبقة الحوكمة):** [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) — يجمع نفس المحاور مع حالة «منفَّذ / جزئي / مُتبقٍّ» دون تكرار تفاصيل كل جزء هنا.

**ميثاق الأداء أولاً (SRE — صفر تراجع، نطاق 80K، طوابير، كاش):** [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md)  
**المرونة ومنع الانهيار (قواطع، صحة، تدهور أنيق):** [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)  
**شفاء ذاتي بالقواعد (اختياري، افتراضي معطّل):** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md)  
**تدقيق نظام شامل (CTO/QA/أداء/UX/أمان):** [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md)  
**سوق مصر وجاهزية استثمارية (PMF، نقاط 0–100):** [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md)  
**شهادة حمل الحافة (`wrk` + `/api/health`):** [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) · **قياس طبقة التطبيق (PHP/API):** [`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md) · [`wrk-app-layer-benchmark.sh`](./wrk-app-layer-benchmark.sh)

---

## Executive summary

| Area | Maturity | Summary |
|------|----------|---------|
| RBAC | **Strong** | Registry + DB permissions, `Gate::before` superadmin, versioned permission cache, route-level `can:*` middleware |
| Notifications | **Partial** | `NotificationService`, DB channel, queued `SystemNotification`, broadcast hook; not all CRUD paths emit events |
| Audit | **Partial** | `AuditLog` model, `AuditService`, admin Inertia index with filters; not universal model-level auditing |
| Monitoring | **Partial** | Observability config, slow-request logging, health endpoints; no full APM bundled |
| Performance | **Mixed** | Indexes/migrations exist; N+1 must be audited per module; RBAC: versioned cache + per-request slug memo + O(1) `hasPermission` after load (`config/rbac.php` TTL); queue fan-out for permission notifications + optional async audit per env |
| Security | **Strong baseline** | CSRF, Fortify auth, throttles, security headers middleware; continuous hardening required |
| Clean architecture | **Evolving** | Large controllers remain; services used in finance/HR/notifications; full DTO/repository split is a multi-sprint effort |

---

## PART 1 — Advanced RBAC

### Implemented (verified in code)

1. **Single source of definitions:** `config/permissions_modules.php` + `PermissionRegistryService` + `php artisan permissions:sync`.
2. **Runtime permissions:** `permissions` table; gates registered in `AuthServiceProvider` from cached slug list.
3. **Super admin:** `Gate::before` returns `true` for `isSuperAdmin()`; `User::hasPermission` / `hasAnyPermission` short-circuit superadmin; `RequirePermission` middleware aligns.
4. **Caching:** `User::getPermissionSlugs()` uses `Cache::remember` with **versioned keys** via `RbacCacheService::bumpVersion()` (invalidates all users without scanning). TTL now **configurable** in `config/rbac.php` (`RBAC_PERMISSION_SLUGS_TTL`, `RBAC_GATES_REGISTRY_TTL`). With `CACHE_STORE=redis`, this scales horizontally.
5. **Route enforcement:** Widespread `middleware('can:permission.slug')` on `routes/web.php` (and API where applied). This is the correct Laravel pattern (central ability names = permission slugs).

### Issues found & fixes (historical + recent)

| Issue | Fix |
|-------|-----|
| Duplicate listeners (framework discovery + `App\EventServiceProvider`) | `bootstrap/app.php` → `->withEvents(false)`; single registration |
| Fortify login user missing `role` → wrong `isSuperAdmin()` on `Login` | `FortifyServiceProvider` selects `role` |
| `NotificationService::info(..., $meta)` wrong arity | `LogSuccessfulLogin` uses `notify()` with meta |
| Cash account code mismatch (1000% vs seeder 1100) | `JournalEntryService::resolveDefaultCashAccount()` |

### “No hardcoded permissions anywhere” — realistic policy

- **Slugs will appear** in routes, policies, and UI capability checks; that is normal. Governance means: every slug **exists in DB** (synced from registry), **documented in** `permissions_modules.php`, and **removed** when features retire.
- **Anti-pattern to eliminate over time:** ad-hoc slug strings not in registry/DB (grep reviews + `permissions:sync` in CI).

### Gaps / roadmap

- **Auto-discovery of API routes → permissions:** Not implemented. Options: PHP attributes on controllers, route:list scanner command, or OpenAPI-driven sync (phase 2).
- **Single middleware alias:** `permission:*` exists alongside `can:*`; standardize on one style per new code to reduce cognitive load.

---

## PART 2 — Enterprise notifications

### Implemented

- **Database notifications:** `SystemNotification` (queued), `NotificationService`.
- **Broadcasting:** `BroadcastNotificationSent` on `NotificationSent` (optional queue).
- **Reliability:** try/catch in `NotificationService::notify` with logging; queue retries on `SystemNotification`.
- **Duplicate send:** fixed at event layer (see duplicate listener fix).
- **Auth-related:** failed login logging; optional in-app login success behind `NOTIFICATION_LOGIN_SUCCESS` / `config/features.php`.
- **Project chat:** real-time channel + REST API + UI panel — architecture **`deployment/PROJECT-CHAT-SYSTEM-REPORT.md`**; notification/preference behaviour vs in-app mute **`deployment/PHASE-2-NOTIFICATIONS-EXECUTION-REPORT.md`**.

### Partial / gaps

- **CRUD-wide hooks:** Not uniform; `NotificationScannerCommand` exists to find gaps.
- **Multi-channel:** Email/SMS not fully abstracted as a unified channel matrix; add `NotificationChannel` strategy if product requires.
- **Per-user in-app mute keys:** `users.notification_preferences` JSON (`mute` string array). `User::acceptsInAppNotification($meta)` skips DB notifications when `meta.preference_key`, `meta.event`, or `meta.category` is listed. Wired in `NotificationService::notify`. Profile PATCH accepts `notification_preferences.mute` (see `UserProfileController::updateNotificationPreferences`). `notify_project_chat` remains separate for project chat delivery. **UI:** toggles في `Settings.vue` و`user-profile/profile/index.vue` لـ `login_success`، `export_complete`، ومفاتيح خارطة المشروع الثلاثة (`roadmap_task_completed`, `roadmap_deadline_missed`, `roadmap_phase_completed`) عبر `nextMuteListForKey` / `patchInAppMuteKey`. **Jobs:** `ExportListPdfJob` / `ExportReportJob` يستخدمان `NotificationService`؛ نجاح التصدير يرسل `meta.event = export_complete` (قابل للكتم)، أخطاء التصدير بدون meta قابل للكتم حتى لا يُخفى الفشل. **Roadmap:** `RoadmapTaskController` / `RoadmapPhaseController` يستدعيان `acceptsInAppNotification` قبل `Roadmap*Notification` (`roadmap_task_completed`, `roadmap_deadline_missed`, `roadmap_phase_completed`).

---

## PART 3 — Logging & audit trail

### Implemented

- **AuditService** (login, RBAC-sensitive actions), **ActionLogService** (security channel).
- **AuditLog** model + **AuditLogController** Inertia UI: pagination, filters (`action`, `model_type`, `user_id`).
- **Security:** failed login listener, observability thresholds in config.

### Gaps

- **Universal before/after JSON** on every model: not globally wired (would need observers or activitylog package + retention policy).
- **Timeline UX:** enhance with export, diff viewer, and immutable storage guarantees for compliance.

---

## PART 4 — Monitoring & alerts

### Implemented

- **Health / API** tests and routes; `LogSlowRequests`, `ObservabilityRequestMetrics` middleware; config under `config/observability.php` (and related).
- **Queue:** failed jobs table (Laravel default); Horizon if enabled in env.

### Gaps

- **Central alert routing** (PagerDuty/Opsgenie): wire to `LOG_STACK` + external monitoring.
- **SLO dashboards:** export metrics to Prometheus/Datadog (deployment-specific).

---

## PART 5 — Performance

### Implemented

- Permission caching (versioned); gate registry cache; various DB indexes (see migrations under `database/migrations`).
- **PHPUnit / CLI:** use `php -d max_execution_time=0 artisan test` on slow Windows hosts (`deployment/VERIFY-UNTIL-TARGET.md`).

### Gaps

- Systematic **N+1 audit** per module (Laravel Debugbar/telescope in staging, or `lazy()` / `with()` passes).
- **Pagination:** enforce on all list endpoints (audit any raw `get()` in controllers).

---

## PART 6 — Clean code & architecture

### Current state

- **Strengths:** Domain services (`JournalEntryService`, `NotificationService`, `PermissionRegistryService`), policies for key models.
- **Debt:** Some large controllers; incremental extraction into actions/services recommended per feature touch.

### Recommended pattern (new code only)

- Thin controllers → FormRequests + single-purpose action classes → repositories only where query complexity warrants.

---

## PART 7 — Security hardening

### Implemented

- CSRF (web), Fortify authentication, `ThrottleWeb`, `SecurityHeaders`, `EnsureUserIsActive`, Sanctum for API, permission gates.
- Input validation via FormRequests in many flows (not universal).

### Ongoing

- Dependency audits (`composer audit`), CSP refinement, secrets in env only, rate limits on sensitive APIs.

---

## PART 8 — Testing

### Status

- Broad Feature + Unit suites exist; **full suite** is long-running — use unlimited PHP time locally (documented).
- **Smoke tests** (fixed file list: health, API envelope, `/ping`, core unit checks) used in `verify-and-meet-target` scripts with `max_execution_time=0`. The old PHPUnit `Critical` testsuite was removed because it duplicated `Unit`/`Feature` and ran every test twice.

### Gaps

- Contract tests for **public API**; load tests in `deployment/` (wrk scripts) for production targets.
- RBAC matrix test generated from `permissions_modules.php` (future).

---

## PART 9 — Recommendations (scaling strategy)

1. **Production cache/session/queue:** Redis everywhere; `php artisan production:verify --strict-drivers` on deploy.
2. **RBAC:** Keep registry as SoT; add CI step `permissions:sync --no-superadmin` on ephemeral DBs if you want config-only validation.
3. **Notifications:** Introduce preference table + channel drivers; keep queue workers ≥ 1 per notification queue.
4. **Audit:** Model observers for financial/HR entities first (highest compliance value).
5. **Observability:** One external APM + log aggregation; alert on 5xx rate and queue backlog.

---

## Change log (this pass)

| Item | Location |
|------|----------|
| Configurable RBAC cache TTL | `config/rbac.php`, `User::getPermissionSlugs`, `AuthServiceProvider` |
| Env documentation | `.env.example` (`RBAC_*`) |

---

*This report is the canonical “enterprise gap” document until superseded. Update it when major modules are migrated.*
