# Self-healing system — engineering report (rule-based, production-safe)

**Audience:** SRE, platform owner, security.  
**Honest scope:** This stack **cannot** replace human on-call or infrastructure orchestrators (Kubernetes, systemd, Supervisor). It **augments** Laravel with **detect → classify → bounded auto-actions → audit trail**, default **off**.

---

## Phase 0 — System awareness (in-repo)

| Layer | Mechanism |
|-------|-----------|
| HTTP path | `ObservabilityRequestMetrics` → `ObservabilityService::recordRequestMetrics` (latency buckets per route/minute). |
| Errors | `ObservabilityService::recordError` + minute buckets in cache (`observability:error_counts`). |
| Alerts | `observability_system_alerts` + optional email for `critical`. |
| DB stress | File-backed `DatabaseCircuitBreaker` (`storage/app/resilience/db_circuit_state.json`). |
| Autonomous UI | `AutonomousSystemAgent` + `AutoRepairEngine` (legacy alert-driven fixes — now **gated**). |
| Scheduler | `routes/console.php` — `self-healing:run` every **5 minutes** **only if** `SELF_HEALING_ENABLED=true`. **Cron:** one-minute `php artisan schedule:run` on the server — see [`PERFORMANCE-DEPLOYMENT-MASTER.md`](./PERFORMANCE-DEPLOYMENT-MASTER.md) (Phase 5). **Distributed:** one node only — [`distributed/README-DISTRIBUTED.md`](./distributed/README-DISTRIBUTED.md). |

**High-risk areas (not auto-touched):** business data, migrations, `php-fpm` restart, arbitrary SQL, full production cache flush without explicit opt-in.

---

## Phase 1 — Real-time detection

| Signal | Source |
|--------|--------|
| Error rate | Cached observability error buckets (rolling minutes). |
| Slow routes | Request metrics snapshot: count of requests whose per-minute `max_ms` ≥ threshold. |
| Queue backlog | Redis `llen(queues:{name})` or `jobs` table count when `QUEUE_CONNECTION` matches. |
| DB circuit | `DatabaseCircuitBreaker::status()` **open** state. |

Early anomaly = rule fires when threshold exceeded **and** master `SELF_HEALING_ENABLED=true`.

---

## Phase 2 — Root cause analysis (rule-based, not ML)

The orchestrator classifies **which rule matched** and attaches structured `detail` (counts, thresholds, driver). It does **not** infer code-level RCA; operators use [`SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md`](./SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md) and APM for deep RCA.

**Recurring pattern:** cache key `self_heal:repeat:{rule}`; after `SELF_HEALING_ESCALATE_AFTER_REPEATS` (default 4) within `SELF_HEALING_REPEAT_WINDOW_HOURS`, a **`critical`** observability alert `self_healing_recurring` is emitted for human review.

---

## Phase 3 — Auto-recovery actions (safe, reversible)

| Action | When | Safety |
|--------|------|--------|
| Observability alert | Default for fired rules | No mutation; creates `observability_system_alerts` row. |
| `queue:restart` | Opt-in `SELF_HEALING_ACTION_QUEUE_RESTART=true` | Workers exit gracefully after current job; **no data loss** by itself. |
| `view:clear` | Opt-in `SELF_HEALING_ACTION_VIEW_CLEAR=true` on slow-route rule | Mild; recompiles views. |
| Legacy `Cache::flush` / route+cache clear | **Only if** `SELF_HEALING_ALLOW_LEGACY_CACHE_FLUSH=true` | Otherwise **skipped** with `autonomous_system_repair_logs` entry `skipped`. |

**Explicitly out of scope (by design):** restarting OS services, killing workers mid-job, automatic DB failover, toggling maintenance mode.

---

## Phase 4 — Safety controls

- **Master switch:** `SELF_HEALING_ENABLED` default `false`.
- **Cooldown:** per-rule `Cache` lock `self_heal:cooldown:{rule}` for `SELF_HEALING_COOLDOWN_MINUTES`.
- **Cap:** `SELF_HEALING_MAX_ACTIONS_PER_RUN` limits destructive-style actions per scheduler tick.
- **Observability dependency:** if `OBSERVABILITY_ENABLED=false`, orchestrator returns early (no silent “fixes”).
- **No circuit reset:** DB circuit **open** only raises alerts — no automatic `reset()` in production path.

---

## Phase 5 — Prevention

- **Throttle / degrade:** existing `resilience.php`, `ThrottleWeb`, `RequestTimeoutGuard`, circuit breaker (see [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)).
- **Legacy repair hardening:** aggressive cache flush no longer runs unless explicitly allowed.

---

## Phase 6 — Learning (logic-only)

Repeat counting + escalation alert (see Phase 2). **No** model training; thresholds are env/config driven.

---

## Phase 7 — Performance protection

Scheduler runs `self-healing:run` in **background** (`runInBackground()`), **not** on the request path. Rules use cache/DB reads bounded by existing observability structures.

---

## Phase 8 — Self-testing

- **Manual:** `php artisan self-healing:run` or `php artisan self-healing:run --json`.
- **Automated:** `tests/Feature/SelfHealingOrchestratorTest.php`.
- **Staged drills:** use the safe chaos runbook; do **not** enable aggressive actions on production without change control.

---

## Final system report (summary)

1. **Detection added:** rule engine in `App\Services\Resilience\SelfHealingOrchestrator` + `ObservabilityService::sumErrorsInLastMinutes` / `countSlowRequestsInLastMinutes`.
2. **Auto-recovery:** alerts (default); optional `queue:restart` / `view:clear`; legacy flush **gated**.
3. **Prevention:** cooldowns, caps, repeat escalation, resilience stack unchanged but referenced.
4. **Stability level:** **controlled** — safe defaults; production impact **minimal** until explicit env opt-in.
5. **Remaining risks:** false positives on error-bucket noise; Redis key name must match queue deployment; **80K RPS edge path** remains outside PHP — tune thresholds per environment; human review for `self_healing_recurring`.

**Configuration:** `config/self_healing.php`, `.env.example` (Arabic comments), production template [`.env.production.example`](./.env.production.example) (block at end). **Command:** `self-healing:run`.
