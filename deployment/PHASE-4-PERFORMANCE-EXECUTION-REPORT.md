# Phase 4 — Performance Optimization — Execution Report

**Status:** Complete (verified)  
**Date:** 2026-03-20  
**Scope:** Hot-path caching, DB index for audit listing, leaner queries for permission-based notification fan-out, documentation alignment.

---

## 1) Analysis — Issues & Gaps

| ID | Finding | Severity |
|----|---------|----------|
| P1 | `config('performance.health_response_cache_ttl')` was **defined but unused** — no runtime benefit from `HEALTH_RESPONSE_CACHE_TTL` / docs in `config/performance.php`. | Medium |
| P2 | `audit_logs` listing (`AuditLogController`, observability) orders by **`created_at` DESC**; table had indexes on `(model_type, model_id)`, `(user_id, created_at)`, and `action`, but **no dedicated `created_at` index** for full-table recent scans. | Low–Medium (grows with log volume) |
| P3 | `NotificationService::usersWithPermission()` loaded **all columns** for every matching user before fan-out notify — unnecessary memory and I/O at scale. | Low–Medium |
| P4 | Production certification (`FINAL-PERFORMANCE-CERTIFICATION.md`) already notes **`/ping`** under load vs static NGINX — **not changed in code** this phase (ops/config follow-up). | Info |

---

## 2) Implementation / Fixes

### 2.1 Wire health JSON cache (PHP fallback path)

**File:** `app/Http/Controllers/Api/HealthController.php`

- After OPcache preload globals check, when `health_response_cache_ttl > 0`, response is served via `Cache::remember('api:health:index:v1', $ttl, ...)`.
- When TTL is **0**, behavior matches previous “fresh timestamp every request” semantics.
- **Note:** High-throughput certification on production used **NGINX static** `/api/health`; this improves **PHP** deployments and reduces repeated serialization when preload is absent.

### 2.2 Audit log index

**File:** `database/migrations/2026_03_20_200000_add_created_at_index_to_audit_logs_table.php`

- Adds index **`audit_logs_created_at_index`** on `audit_logs.created_at`.

### 2.3 Narrow `usersWithPermission` select list

**File:** `app/Services/NotificationService.php`

- `usersWithPermission` now selects only: `id`, `email`, `role`, `notification_preferences` (sufficient for `acceptsInAppNotification` + database notifications).

### 2.4 Documentation

**File:** `.env.example`

- Documented **`HEALTH_RESPONSE_CACHE_TTL`** next to other performance TTLs.

### 2.5 Tests

**File:** `tests/Feature/Api/HealthControllerTest.php`

- **`test_health_index_populates_cache_when_ttl_positive`**: asserts cache key `api:health:index:v1` is populated when TTL > 0.

---

## 3) Validation

**Command:**

```bash
php -d max_execution_time=0 artisan test \
  tests/Feature/Api/HealthControllerTest.php \
  tests/Unit/NotificationServiceTest.php \
  tests/Feature/NotificationSystemTest.php \
  tests/Feature/NotificationStressTest.php
```

**Result:** **19 passed** (62 assertions), exit code **0**.

**Migrations:** exercised via test suite `RefreshDatabase` / `migrate:fresh` (new migration applied without error).

---

## 4) Self-Review

- **P1** closed: config is now authoritative for PHP-served `/api/health` caching when preload is not used.
- **P2** closed with additive index; safe for deploy (single `up()` on existing tables).
- **P3** closed: selected columns cover current notify path; if future code reads extra attributes on `User` in this flow, extend the select list explicitly.
- **Cached health payload** uses a **fixed timestamp** until TTL expires — acceptable for LB “OK” probes; use **`HEALTH_RESPONSE_CACHE_TTL=0`** or detailed endpoints if fresh timestamps are required every hit on PHP.

---

## 5) Remaining Risks / Ops

1. **`/ping` at high concurrency:** still per certification — align vhost with static `location = /ping` and re-run `wrk` if that path must match `/api/health` SLO.  
2. **Large permission fan-out:** `usersWithPermission` still loads all matching users into memory; for very large directories, consider chunking + job batching (future work).  
3. **MySQL DDL:** index creation on huge `audit_logs` may lock briefly — plan maintenance window if table is enormous.

---

## 6) Phase 4 Gate — Ready for Phase 5?

| Criterion | Met |
|-----------|-----|
| Config wired to behavior | Yes |
| DB index for hot audit ordering | Yes |
| Regression tests green (health + notifications) | Yes |

**Conclusion:** Phase 4 is **complete and verified**. Next: **Phase 5 — Security Hardening** (when explicitly started).

---

## 7) Recommendations

- Set **`HEALTH_RESPONSE_CACHE_TTL`** in production `.env` explicitly (e.g. `60` or `0` if timestamps must always be live).  
- Re-certify **`/ping`** after NGINX change and append results to `FINAL-PERFORMANCE-CERTIFICATION.md`.  
- Optional: add `Schema::hasIndex` guard if duplicate migrations are a concern in brownfield DBs (not required for greenfield).
