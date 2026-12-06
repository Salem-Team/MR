# Safe Chaos & Stability Testing Runbook — SRE (Controlled, No Surprise Downtime)

**Role:** Principal SRE, failure analysis, production stability architect.  
**Context:** High **edge** RPS on certified health paths (~80K class on `/api/health` — see [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md)). **Application** routes need separate SLOs and tests.

**CORE RULE:** **Do not** break production aggressively. **All** resilience/chaos exercises must be **safe**, **controlled**, **approved**, and preferably run on **staging / canary** first. This file is a **runbook + report template**, not an automated attack on live traffic.

**Prerequisites:** Read [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md), [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md), (if using in-app automation) [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md), and (for executive synthesis) [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md); for **Egypt market / investment** context see [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md).

**Reality check:** No system is literally **“unbreakable.”** The goal is **measurable resilience**, **RCA discipline**, and **controls** so failures **don’t repeat** without detection.

---

## Phase 0 — System understanding (mandatory)

Before any test:

| Task | Output |
|------|--------|
| Map **critical paths** | Edge health, auth, DB-backed APIs, queues, Reverb (if used) |
| List **dependencies** | MySQL/PostgreSQL, Redis, storage, SMTP, external webhooks |
| Mark **sensitive** surfaces | Payment flows, auth, migrations, admin RBAC |
| Identify **blast radius** | Monolith vs edge-isolated endpoints |

**Do not test blindly** — each scenario needs owner, rollback, and **off-hours** or **staging** window if touching prod.

---

## Phase 1 — Safe chaos testing (light & controlled)

**Allowed patterns (examples):**

| Scenario | Safe approach | Never do on live without approval |
|----------|----------------|-------------------------------------|
| **Slight traffic spike** | `wrk`/k6 on **staging** with capped `-c` and duration; mirror prod TLS/stack | Unbounded load on prod business APIs |
| **Small service delay** | `tc qdisc` or proxy delay in **staging** only | Artificial latency injected into prod DB |
| **Non-critical module** | Feature-flag off **analytics** / optional UX batch in **canary** | Kill Redis on prod to “see what happens” |

**Production-safe probes (read-only / low risk):**

- `GET /health`, `/health/db`, `/health/cache` — validate JSON and status codes.  
- `GET /api/health` — use **low** concurrency if hitting app path; prefer **edge** certification methodology for throughput tests.  
- Smoke scripts: [`VERIFY-UNTIL-TARGET.md`](./VERIFY-UNTIL-TARGET.md).

---

## Phase 2 — Failure detection

Monitor during tests:

| Signal | Tooling |
|--------|---------|
| Slow responses | APM, `wrk`/`k6` latency lines, `LogSlowRequests` (if enabled) |
| Error spikes | 5xx rate, observability dashboards, `ObservabilityService` / logs |
| Broken flows | Synthetic checks (login → dashboard), Playwright smoke (recommended) |
| Queue delays | Redis `LLEN`, failed job table, worker logs |
| Memory | `LoadAwareness` path if threshold set; PHP-FPM `status`, `ps` on workers |

**Log clearly:** timestamp, scenario, environment, metrics snapshot, **decision** (pass/fail/abort).

---

## Phase 3 — Root cause analysis (RCA)

For each issue:

1. **Symptom** (what users/monitors saw).  
2. **Evidence** (logs, traces, query plan, `EXPLAIN`).  
3. **Root cause** (e.g. missing index, N+1, sync fan-out, open circuit, pool exhaustion) — **not** “server slow.”  
4. **Contributing factors** (config, missing workers, wrong `QUEUE_CONNECTION`).

Document in ticket/postmortem; link to code path or config key.

---

## Phase 4 — Permanent fixes (not duct tape)

| Class of root cause | Fix pattern |
|---------------------|-------------|
| Slow query | Index, rewrite, pagination, cache with TTL + invalidation |
| Missing cache | Add cache layer; avoid stampede |
| Blocking request work | Move to **queue** / job (see scalability report) |
| Weak error handling | Timeouts, structured errors, user-safe fallbacks (e.g. dashboard minimal) |

Avoid “just restart” as the only fix unless the root cause is **process** lifecycle (then fix **systemd**/Supervisor config).

---

## Phase 5 — Prevention system

After fix:

| Layer | Examples in this codebase |
|-------|---------------------------|
| **Safeguards** | `DatabaseCircuitBreakerMiddleware`, web throttle (`config/resilience.php`) |
| **Fallbacks** | Minimal dashboard, Inertia empty guard, 503 + `Retry-After` when DB circuit open |
| **Retries** | `RetryService`, Laravel job `tries`, `resilience:reset-circuit` after recovery |

Add **monitoring/alert** on the specific metric that failed (queue depth, p99, error rate).

---

## Phase 6 — Performance validation

- Re-run **same** harness as baseline (see [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md) — BEFORE/AFTER table).  
- **Certified edge path:** must not regress vs [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) without ops sign-off.  
- If fix touched hot path → **mandatory** comparison.

---

## Phase 7 — Re-test

- Repeat **Phase 1** scenario at same intensity.  
- Confirm issue **gone** and **no new** errors (regression suite: `php artisan test` + targeted smoke).  
- If flaky, extend soak time on staging.

---

## Phase 8 — Stability report (template)

Copy below per exercise or per release.

### 1) Issues detected

| ID | Symptom | Severity | Environment |
|----|---------|----------|---------------|
| … | … | SEV … | staging / prod canary |

### 2) Root causes

| ID | Root cause (evidence) | Symptom link |
|----|----------------------|--------------|
| … | … | … |

### 3) Fixes applied

| ID | Change (PR/commit) | Type (query/cache/async/config) |
|----|-------------------|----------------------------------|
| … | … | … |

### 4) Prevention mechanisms added

| Mechanism | Where (file/config/alert) |
|-----------|---------------------------|
| … | … |

### 5) System stability level after fixes

| Dimension | Before | After | Notes |
|-----------|--------|-------|-------|
| Edge health SLO | … | … | … |
| App route X | … | … | … |
| Queue health | … | … | … |

**Verdict:** **IMPROVED** / **UNCHANGED** / **NEEDS FOLLOW-UP** (with dated next action).

---

## Governance cross-links

- Resilience defenses: [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)  
- Performance gates: [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md)  
- Full program: [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md)  
- Local verify: [`VERIFY-UNTIL-TARGET.md`](./VERIFY-UNTIL-TARGET.md)

**Bottom line:** You are **not** breaking the system — you are **proving** behavior under **controlled** stress, **fixing root causes**, and **locking in** detection so failures **rarely repeat unnoticed**.
