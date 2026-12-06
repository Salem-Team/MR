# Performance & Scalability Enhancement Report (RBAC · Notifications · Audit)

**Date:** 2026-03-20  
**Role:** Principal performance / reliability pass on top of existing **~80K RPS** edge path (`/api/health` per `FINAL-PERFORMANCE-CERTIFICATION.md`).  
**Program context:** [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) (Phases 2–3, 5–6, 14–15).  
**Performance-first governance:** [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md)  
**Resilience (DB circuit, health, degradation):** [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)  
**Self-healing (rules only, opt-in):** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md)

---

## 1) Executive summary

| Area | Before | After |
|------|--------|--------|
| **Edge `/api/health`** | NGINX static / PHP cache | **Unchanged** — no middleware added on that path. |
| **RBAC hot path** | `Cache::remember` + `in_array` per `hasPermission` | **Same distributed cache** + **per-request memo** + **hash lookup (O(1) per check)** after slugs load. |
| **Permission fan-out notifications** | `usersWithPermission()` + loop **in HTTP request** | **Dispatches `NotifyUsersWithPermissionJob`** by default; worker runs `notifyUsersWithPermissionSynchronously()`. With **`QUEUE_CONNECTION=redis`**, request thread avoids DB fan-out + N notifications. |
| **Audit `AuditService::log`** | Synchronous `INSERT` on request thread | Optional **`AUDIT_LOG_ASYNC=true`** → `PersistAuditLogJob` (configurable queue). Default **false** preserves legacy behavior. |

**Regression policy:** Default configs preserve test semantics (`phpunit.xml` sets `AUDIT_LOG_ASYNC=false`). Production opts into async audit via env.

---

## 2) Benchmarks — before vs after

**Verification (2026-03-20, local):**  
`UserPermissionTest` + `NotificationServiceTest` + `NotificationFanoutQueueTest` + `PersistAuditLogJobTest` + `AuditServiceTest` + `NotificationSystemTest` — **30 tests passed** in one process (`php -d max_execution_time=0 artisan test` on the listed paths). This does not replace production `wrk`; it guards regressions on RBAC / notifications / audit wiring.

**Not run in-repo for 80K RPS** (that certification is on the **production VPS + wrk** against HTTPS). This change set is designed to:

- **Not touch** the certified static health route.
- **Reduce** PHP request work for **fan-out notifications** when Redis queue is used.
- **Reduce** permission-check CPU (hash vs repeated linear scan) and **cache chatter** (instance memo).

**Recommended re-benchmark (ops):**

1. Baseline: existing `wrk` on `https://…/api/health` (should match prior doc).
2. App path sample: follow **[`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md)** — Tier B (`/api/health/detailed`), Tier C (`/api/v1/auth/user` + Bearer token), Tier D (CRM API — mind throttle). Script: [`wrk-app-layer-benchmark.sh`](./wrk-app-layer-benchmark.sh). Log runs in [`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md).
3. Queue depth: monitor Redis `LLEN` on `notifications` / `default` under synthetic fan-out.

---

## 3) Bottlenecks addressed

1. **Inline permission notification fan-out** — scales O(users with permission) inside the controller request.
2. **Repeated `getPermissionSlugs()` / `hasPermission`** on the same user instance — extra cache reads and `in_array` cost.
3. **Audit INSERT latency** on sensitive paths — optional offload to workers.

---

## 4) Fixes / features applied

### 4.1 RBAC (`app/Models/User.php`)

- `permissionSlugsMemo`: request-local cache of slug list after first resolution.
- `permissionSlugLookup`: `array_fill_keys` for **`isset` O(1)** permission checks.
- `clearPermissionSlugsCache()` clears both memos + existing version bump.

### 4.2 Notifications (`config/notifications.php`, `NotificationService`, `NotifyUsersWithPermissionJob`)

- `notifications.permission_fanout_use_queue` (default **true**).
- `notifyUsersWithPermission` → **dispatch job** (unless config false).
- `notifyUsersWithPermissionSynchronously` — used **only** from the job (no recursion).
- `notifyUsersWithPermissionAsync` — unchanged signature; same job.

### 4.3 Audit (`config/audit.php`, `PersistAuditLogJob`, `AuditService`)

- `audit.async` (default **false**).
- When true: `PersistAuditLogJob` with `tries = 3`, queue from `audit.queue`.

### 4.4 Tests

- `tests/Unit/NotificationFanoutQueueTest.php`
- `tests/Unit/PersistAuditLogJobTest.php`
- `phpunit.xml`: `AUDIT_LOG_ASYNC=false`, explicit fan-out queue flag for CI clarity.

---

## 5) Improvements achieved (expected)

- **Lower request latency** for endpoints that called `notifyUsersWithPermission` when **async queue** is enabled and workers keep up.
- **Lower CPU** on RBAC-heavy pages (many `can` / `hasPermission` calls).
- **Optional** audit decoupling from user-facing latency.

---

## 6) Risks at extreme scale

| Risk | Mitigation |
|------|------------|
| Queue backlog if workers < producers | Autoscale workers; monitor queue latency; DLQ / alerts. |
| Async audit **loses row** if job fails after retries | Critical compliance paths may keep `AUDIT_LOG_ASYNC=false` or use dual-write policy. |
| **`sync` queue** still runs job **before** response returns | **No RPS win** until `QUEUE_CONNECTION=redis` + workers. |
| Superadmin slug list large | `array_fill_keys` memory — acceptable vs typical permission count; superadmin is rare fraction of traffic. |

---

## 7) Recommendations beyond current limits

- Run **dedicated `notifications` queue workers** (already used by `NotifyUsersWithPermissionJob`).
- Consider **afterCommit** dispatch for audit if logs must align with committed transactions.
- **Batch audit inserts** (multiple rows per job) if write QPS to `audit_logs` becomes the bottleneck.
- **Read replicas** for reporting queries; keep primary for writes.

---

## 8) Configuration reference

| Env / config | Purpose |
|--------------|---------|
| `NOTIFICATIONS_PERMISSION_FANOUT_USE_QUEUE` | `true` = dispatch fan-out job (default true). |
| `AUDIT_LOG_ASYNC` | `true` = queue audit rows. |
| `AUDIT_LOG_QUEUE` | Queue name for audit jobs. |
| `RBAC_PERMISSION_SLUGS_TTL` | Existing Redis-backed slug cache TTL. |
| `QUEUE_CONNECTION` | Use **`redis`** in production for non-blocking jobs. |

---

**Conclusion:** The **certified high-RPS path remains untouched**. Application-layer changes **reduce work per business request** when queues are Redis-backed, and **tighten RBAC CPU** without new per-request DB queries.
