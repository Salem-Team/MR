# PROVE SYSTEM PERFORMANCE WITH REAL DATA

**Mission:** Do **not** rely on local tests. Run **real wrk on VPS**, capture **CPU/RAM/network**, detect bottlenecks, fix from data, and **do not stop** until real metrics meet target.

---

## Target (strict)

| Scenario | Req/s | Concurrent | Latency | Errors |
|----------|--------|------------|---------|--------|
| **Single server** | ≥1000 | ≥1500 | <200ms | 0% |
| **Distributed** | ≥3000–5000 | ≥5000 | <200ms | 0% |

---

## PHASE 1: Real server load test (run on VPS)

**Single server** (replace `SERVER_IP` with your VPS IP or use `127.0.0.1` on the server):

```bash
wrk -t16 -c500 -d60s http://SERVER_IP/ping
wrk -t16 -c1000 -d60s http://SERVER_IP/ping
wrk -t16 -c2000 -d60s http://SERVER_IP/ping
```

**Distributed** (run against LOAD BALANCER):

```bash
wrk -t16 -c1000 -d60s http://LOAD_BALANCER_IP/ping
wrk -t16 -c3000 -d60s http://LOAD_BALANCER_IP/ping
wrk -t16 -c5000 -d60s http://LOAD_BALANCER_IP/ping
```

**Or use scripts:**
- Single: `./deployment/performance-push/load-test-advanced.sh http://SERVER_IP`
- Distributed: `./deployment/distributed/load-test-distributed-real.sh http://LOAD_BALANCER_IP`

Record: **Requests/sec**, **Non-2xx**, **Latency** (from wrk output).

---

## PHASE 2: Capture metrics (while testing)

In a **second terminal on the VPS** (or from a monitoring host):

```bash
htop
```

**Collect:**

| Metric | Where | Note |
|--------|--------|------|
| **CPU %** | htop (per core and total) | Peak during wrk run |
| **RAM usage** | htop (RES for php-fpm, nginx) | Stable or growing? |
| **PHP-FPM** | `curl -s http://127.0.0.1/fpm-status` if enabled, or `ps aux \| grep php-fpm` | active/idle workers |
| **Redis** | `redis-cli INFO memory` and `redis-cli INFO stats` | used_memory, hit rate |

---

## PHASE 3: Detect bottleneck

| Observation | Bottleneck | Next step (Phase 4) |
|-------------|------------|----------------------|
| **CPU = 100%** (sustained) | CPU | Add workers (PHP-FPM) or more app nodes; optimize hot code paths |
| **RAM full** / OOM | Memory | Cap pm.max_children; reduce per-request memory; add RAM or nodes |
| **Redis slow** / high latency | Cache | Check hit rate, maxmemory, TTL; add Redis memory or tune Laravel TTLs |
| **DB slow** / high Threads_connected | Query | Enable slow query log; EXPLAIN; add indexes; reduce N+1; cache more |

---

## PHASE 4: Fix based on data

- **PHP-FPM:** Increase `pm.max_children`, `pm.start_servers` (if CPU < 70%); reduce if CPU > 90%.
- **DB:** Optimize slow queries; add indexes; use eager loading; cache heavy reads.
- **Redis:** Increase `maxmemory` or TTL; ensure `maxmemory-policy allkeys-lru`; `REDIS_PERSISTENT=true`.
- **Blocking:** Move heavy work to queue (redis); ensure no sync queue in production.

---

## PHASE 5: Real endpoint testing

After `/ping` meets target, test real endpoints:

- `/login` (GET page, POST login)
- `/dashboard`
- `/api/health`, `/api/*`
- Heavy endpoints (reports, exports)

Use: `./deployment/performance-push/real-user-simulation.sh http://SERVER_IP` or wrk with Lua script.  
Target: same as above (latency <200ms, 0% errors under load).

**Laravel API / PHP stack (not edge static health):** use **[`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md)** — Tier B (`/api/health/detailed`, `/api/health/metrics`), Tier C (`/api/v1/auth/user` + Sanctum token), Tier D (`/api/v1/crm/dashboard`, mind throttle). One-shot script:

```bash
export BASE_URL="https://YOUR_STAGING_OR_APPROVED_HOST"
PHASE=tier-b ./deployment/wrk-app-layer-benchmark.sh
# export TOKEN=… then PHASE=tier-c / tier-d / all
```

Log numbers in **[`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md)** for before/after deploy comparison.

---

## PHASE 6: Failure test (distributed)

- Kill **one app node** (e.g. stop PHP-FPM on one backend).
- Run wrk to LB; verify **no downtime** (0% or brief spike only).
- Restore node; verify traffic resumes.

Script: `./deployment/distributed/failure-test.sh http://LOAD_BALANCER_IP`

---

## PHASE 7: Performance loop

Repeat until target:

1. **Test** — run Phase 1 (and 5 if needed).
2. **Analyze** — Phase 2 + 3 (metrics + bottleneck).
3. **Optimize** — Phase 4 (fix from data).

**Single server:** `./deployment/performance-push/performance-loop.sh http://SERVER_IP`  
**Distributed:** `./deployment/distributed/performance-loop-distributed.sh http://LOAD_BALANCER_IP`

**Stop when:** ≥1000 req/s (single) or ≥3000–5000 req/s (distributed), 0% errors, stable under target concurrent users.

---

## PHASE 8: Final report

Fill with **real measured** values:

| Item | Value |
|------|--------|
| **Max req/s achieved** | _____ (from wrk) |
| **Latency** | p50 _____ ms, p95 _____ ms, p99 _____ ms |
| **CPU usage** | _____ % (from htop during test) |
| **RAM usage** | _____ (from htop) |
| **Bottlenecks fixed** | _____ |
| **Max concurrent users** | _____ (largest -c with 0% errors) |
| **Error rate** | _____ % |

Templates:
- Single: `deployment/performance-push/FINAL-PERFORMANCE-REPORT-TEMPLATE.md` or output of `measure-and-report.php`
- Distributed: `deployment/distributed/FINAL-DISTRIBUTED-REPORT-TEMPLATE.md`

---

## Related (ops & SRE)

- **Deploy stack + Laravel cron (`schedule:run`) + optional self-healing:** [`PERFORMANCE-DEPLOYMENT-MASTER.md`](./PERFORMANCE-DEPLOYMENT-MASTER.md)  
- **Edge `/api/health` certification context:** [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md)  
- **App-layer wrk (Sanctum, CRM, health/detailed):** [`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md) · [`wrk-app-layer-benchmark.sh`](./wrk-app-layer-benchmark.sh)  
- **Rule-based self-healing (opt-in):** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md)
- **Full technical audit:** [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md) · **Egypt market / investment:** [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md)

---

## Rules

- ❌ Do **not** rely on local tests — run wrk **on VPS** against real SERVER_IP or LB.
- ❌ Do **not** assume performance — **measure** RPS, latency, CPU, RAM.
- ❌ Do **not** stop without real metrics — fill Phase 8 report with actual numbers.
- ✅ **Run real wrk** on VPS (commands above or scripts).
- ✅ **Measure** CPU, RAM, network (htop, Redis INFO, DB status).
- ✅ **Detect** bottlenecks (Phase 3 table) and fix (Phase 4).

---

## Final rule

**DO NOT STOP until:**

- **Real measured** req/s meets target (≥1000 single, ≥3000–5000 distributed).
- System **stable** under real load (target concurrent users, no OOM/crash).
- **0%** errors during load tests.
