# Performance-First SRE Charter & Consolidated Report

**Role:** Principal performance engineer + SRE + high-scale architect — **defend throughput and latency**, not ship features blindly.  
**Non-negotiable:** **Zero performance regression** on certified paths and agreed SLOs. Any change that **increases latency**, **adds avoidable DB load**, or **blocks the request thread** for heavy work must be **redesigned** (async/queue/cache/edge) or **rejected**.

---

## NON-NEGOTIABLE LAW

| Outcome | Required action |
|---------|-----------------|
| Change **degrades** baseline on a certified path or agreed SLO | **REJECT** the approach → **ROLLBACK** deploy → **REBUILD** (async / cache / edge / query fix) |

**Priority order:** performance & stability **>** feature count **>** cosmetic UI on hot paths.

---

## SRE operating model — Phases 0–9 (mandatory discipline)

| Phase | Focus | Do this before / during every risky change |
|-------|--------|---------------------------------------------|
| **0** | System understanding | Trace **request lifecycle** end-to-end: routing, middleware, authz (cached?), DB queries, cache, sync I/O. Identify **critical paths** and **failure modes**. **No code** until this is clear. |
| **1** | Performance baseline | Record **BASELINE PERFORMANCE METRICS** in a runbook row: **RPS**, latency percentiles, **error rate**, date, commit SHA, host, `wrk`/tool flags. **Note:** `wrk` prints **p50 / p75 / p90 / p99** only — **not p95** ([`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) methodology). Use **APM** (e.g. Datadog/NewRelic) if **p95** is an SLO. |
| **2** | Change impact analysis | Ask: **DB load?** **Latency?** **New sync work?** If **yes** → redesign (queue, cache, index, batch, move to edge). |
| **3** | Event-driven enforcement | Notifications, heavy audit, media processing → **jobs/events**; nothing heavy in the default request lifecycle. |
| **4** | Database defense | Audit queries on touched routes: **N+1**, missing **indexes**, full scans → fix before merge. **Pagination** + caps everywhere lists grow. |
| **5** | Caching strategy | RBAC and hot reads **cached**; **invalidation** explicit on mutation (version bump / `Cache::forget` patterns already used in app). |
| **6** | Validation loop | **Measure BEFORE → implement → measure AFTER**. Compare latency, throughput, errors. **Worse = immediate rollback** (no “we’ll optimize later” on certified paths). |
| **7** | Load testing | **Edge:** same harness as certification. **App:** authenticated **k6**/wrk with realistic payloads; burst + soak. Watch PHP-FPM, Redis, DB. |
| **8** | Continuous audit | Monitor slow endpoints, DB CPU, **queue lag**; alert on regressions — see observability notes in [`ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md`](./ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md). |
| **9** | Self-check | Before merge: *Did I add latency, DB pressure, or sync heavy work?* **Yes** → **rework**. |

**Request thread:** same **ALLOWED / FORBIDDEN** rules as §2 below.

---

## 1) Scope of “~80K RPS” (do not confuse layers)

| Layer | What is certified | Document |
|-------|-------------------|----------|
| **Edge / static health** | **~76K–82K req/s** on `GET /api/health` (HTTPS, NGINX path as measured) | [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) |
| **Full Laravel / Inertia / business APIs** | **Not** covered by that number — must be measured per route | Same doc + ops `wrk`/k6 with auth strategy |

**Rule:** Never market “the whole CRM does 80K RPS” — only the **certified endpoint** under the **documented** stack.

---

## 2) Request lifecycle — allowed vs forbidden

### ALLOWED on the hot path

- Lightweight branching, validation, authorization checks (prefer cached RBAC after first resolution).
- **Cached** reads (permissions, config, aggregates with TTL — e.g. adaptive UX payload).
- Small bounded queries with indexes + pagination.

### FORBIDDEN on the request thread (must move out)

- Heavy CPU (reports, big aggregations without cache).
- File/media processing at scale.
- **Notification fan-out** to many users (use **queue** — see `NotifyUsersWithPermissionJob`).
- **Audit** at volume (optional `AUDIT_LOG_ASYNC=true` — see `PersistAuditLogJob`).
- Synchronous “analytics” pipelines; batch UX events are already throttled — keep it that way.

---

## 3) Async + event-driven enforcement (reference implementation)

Documented app-layer improvements (must not touch certified `/api/health` behavior):

- [`PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md)

**Production requirement:** `QUEUE_CONNECTION=redis` (or equivalent) **and** workers — otherwise async paths may fall back to **sync** and **hide** latency under load.

---

## 4) Database protection

- Avoid **N+1** — review `with()` / `load()` on hot Inertia/API actions.
- Ensure **indexes** exist for filter/sort columns used in list endpoints (migrations are the lever).
- **Pagination** always for large sets; cap `per_page` (patterns exist in project chat API).

---

## 5) Caching strategy (critical)

- **RBAC:** versioned permission slug cache + per-request memo — see `User::getPermissionSlugs`, `config/rbac.php`, scalability report.
- **Frequent read models:** use Redis in production (`CACHE_STORE=redis`) per `.env.example` guidance.
- **Do not** add per-request uncached permission table scans.

---

## 6) Performance validation loop (each change)

1. **Benchmark BEFORE** — for the **affected** route(s) or worker throughput; for edge health, re-run the **same** `wrk` line from the certification doc if the edge config changes.  
2. **Apply** the minimal change.  
3. **Benchmark AFTER** — same harness, same host, comparable concurrency.  
4. **Compare:** p50/p99 (or wrk’s printed percentiles), throughput, error rate.  
5. **If worse → rollback** unless explicit capacity trade-off is approved.

CI (`php artisan test`, `npm run build`) **does not** replace load tests.

---

## 7) Load testing

- **Edge:** `wrk` on production HTTPS as in certification (burst + 5 min sustained).  
- **App routes:** design a **separate** profile (authenticated cookies/tokens, realistic payloads).  
- **Goal:** no crash loops, no timeout storms; watch **PHP-FPM** pool saturation and **Redis** memory.

---

## 8) Continuous performance audit

- **Slow requests:** middleware such as `LogSlowRequests` (where enabled) + observability hooks — see [`ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md`](./ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md).  
- **Slow queries:** optional DB logging / APM in production (recommended gap).  
- **Memory:** watch worker and PHP-FPM after deploys.

---

## FINAL PERFORMANCE REPORT — template (per change / per release)

Use this table for **every** performance-sensitive PR or deploy. Attach raw `wrk`/k6 output or APM screenshots.

| Field | Baseline (BEFORE) | After change (AFTER) | Δ acceptable? |
|-------|-------------------|----------------------|---------------|
| **Route / scenario** | e.g. `GET /api/health` or named API | same | — |
| **Tool + command** | exact `wrk` line or k6 script | same | — |
| **Throughput (RPS)** | | | Must not regress on certified path |
| **Latency** | p50/p99 from wrk **or** p95 from APM | | Per SLO |
| **Error rate** | | | Must not increase |
| **DB queries (optional)** | count or EXPLAIN | | No N+1 regression |

### 6) Final verdict (mandatory)

| Verdict | When to use |
|---------|-------------|
| **SAFE for production** | AFTER **≤** BEFORE on agreed metrics **or** within documented error budget; no new sync heavy path on hot routes; queues/workers verified if feature depends on async. |
| **NOT SAFE for production** | Any regression vs baseline without signed capacity trade-off; missing workers for new queue workload; new N+1 or unindexed hot query. |

**Default stance:** If you did **not** measure → treat as **NOT SAFE** until proven.

---

## FINAL PERFORMANCE REPORT (historical consolidated snapshot — repo)

### 1) Baseline vs after (documented program)

| Area | Before (baseline) | After (documented) |
|------|-------------------|-------------------|
| **`/api/health` (edge)** | High throughput static/edge path | **Unchanged policy** — scalability work explicitly **avoided** altering this path ([`PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md)) |
| **RBAC hot path** | Cache + linear scans on repeated checks | **Lower CPU** on repeated `hasPermission` via memo + hash lookup |
| **Permission notification fan-out** | Inline loop in request | **Queue job** by default when workers available |
| **Audit** | Sync insert | **Optional async** job |

**Numbers:** See **§1 Executive Summary** in [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) for measured **req/s** on `/api/health`.

### 2) Bottlenecks found

| Bottleneck | Where documented |
|------------|------------------|
| **`/ping` under wrk** | `FINAL-PERFORMANCE-CERTIFICATION.md` — timeouts until NGINX static `location = /ping` |
| **PHP app routes** | Not certified to 80K; N+1 and heavy controllers possible per module — enterprise report |
| **Sync queue in prod** | Hides latency; workers required for fan-out/audit async benefits |

### 3) Fixes applied (examples)

- RBAC memoization + O(1) permission checks (post-load).  
- `NotifyUsersWithPermissionJob` for fan-out.  
- Optional `PersistAuditLogJob` for audit.  
- NGINX templates include edge `/ping` recommendation (see certification §6/§14).

### 4) Risk analysis (scale)

| Risk | Mitigation |
|------|------------|
| **Mis-stating capacity** | Separate edge vs PHP marketing |
| **Queue backlog** | Monitor Redis depth, scale workers |
| **DB as bottleneck** | Indexes, read replicas later, query budgets |
| **Session/file cache on disk** | Prefer Redis + shared storage for multi-node |

### 5) Recommendations

1. Keep **`/api/health`** on the **certified** edge path — no Laravel middleware on that URI without NGINX parity.  
2. **Redis** for cache + queue (+ session if multi-node).  
3. Re-**wrk** after any **vhost** or **PHP-FPM** pool change.  
4. Add **k6**/authenticated load tests for top 5 business APIs.  
5. External **APM** + slow-query log for continuous audit.

### Historical verdict (this codebase + documented ops)

| Verdict | Rationale |
|---------|-----------|
| **SAFE** | For **certified** `GET /api/health` under documented NGINX/`wrk` conditions — see [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md). |
| **NOT SAFE to claim globally** | For **all** Laravel/Inertia/business APIs at **80K RPS** — **not measured** as a single class; requires per-route SLOs and load profiles. |

---

## Governance cross-links

- Full product program (includes Phase 6 performance + Phase 15 governance): [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md)  
- Enterprise maturity (performance row + monitoring): [`ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md`](./ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md)  
- **Resilience & failure prevention (circuit breaker, health, degradation):** [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)  
- **Safe chaos / stability runbook (staging-first, RCA template):** [`SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md`](./SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md)
- **Rule-based self-healing (opt-in, `SELF_HEALING_ENABLED`, cooldowns):** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md)  
- **Consolidated CTO/QA/performance/UX/security audit:** [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md)  
- **Egypt market & investment scoring (business / PMF layer):** [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md)  
- **App-layer wrk (PHP/API — not edge `/api/health`):** [`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md) · results template: [`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md)  
- Verify scripts: [`VERIFY-UNTIL-TARGET.md`](./VERIFY-UNTIL-TARGET.md)

**Principle:** **Performance > features** until SLOs are met; **stability > cosmetic UI** on hot paths.
