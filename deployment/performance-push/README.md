# Push system to maximum limit

**Target (strict):** ≥1000 req/s (real), ≥1500 concurrent, <150ms (cached) / <300ms (DB), 0% errors.

---

## Phase overview

| Phase | What | File / command |
|-------|------|----------------|
| **1** | Real load testing (60s, 400/800/1200 conn) | `load-test-advanced.sh [BASE_URL]` |
| **2** | Real user simulation (login, dashboard, api) | `real-user-simulation.sh`, `real-user-simulation-php.php`, `real-user-scenarios.lua` |
| **3** | CPU & memory profiling | `monitor-and-tune.md` — htop, PHP-FPM status |
| **4** | PHP-FPM limit tuning | `monitor-and-tune.md` — decision tree (CPU <70% vs >90%) |
| **5** | DB deep analysis | `db-slow-query-guide.md` — slow log, EXPLAIN, indexes |
| **6** | Redis profiling | `redis-profile.md` — hit rate, memory |
| **7** | Remove final bottlenecks | `bottleneck-audit.md` — middleware, queries |
| **8** | Performance loop | `performance-loop.sh` — test → analyze → optimize → repeat |
| **9** | Stability test | `stability-test.sh` — long run, no crash/leak |
| **10** | Final report | `FINAL-PERFORMANCE-REPORT-TEMPLATE.md` |

**Measure and generate report (real numbers, no wrk):**  
`php deployment/performance-push/measure-and-report.php [BASE_URL|kernel] [OUTPUT_MD]`  
- Use `kernel` for in-process stress (no HTTP server). Use a real BASE_URL for HTTP + latency. Writes `FINAL-PERFORMANCE-REPORT.md` with measured RPS and errors.

---

## Quick start (on server)

```bash
# 1) Advanced load test (60s each)
./deployment/performance-push/load-test-advanced.sh http://127.0.0.1

# 2) If target not met: run loop (runs load test, then prompts to tune and re-run)
./deployment/performance-push/performance-loop.sh http://127.0.0.1

# 3) Real user mix
./deployment/performance-push/real-user-simulation.sh http://127.0.0.1

# 4) Stability (5 min)
./deployment/performance-push/stability-test.sh http://127.0.0.1 300
```

During tests, in another terminal: `htop`, `redis-cli INFO stats`, and check MySQL slow log and Laravel logs.

---

## Rules

- **Do not** assume performance — measure with wrk and monitoring.
- **Do not** rely on config only — verify Redis, PHP-FPM, DB with real load.
- **Do not** stop until real numbers: ≥1000 req/s, 0% errors, stable under 1500 users.
- **Measure** CPU, RAM, DB; **find** real bottlenecks; **optimize** based on data.

---

## Local / Windows (no wrk)

```bash
# In-process measure + generate report
php deployment/performance-push/measure-and-report.php kernel

# Against a running server (PHP-FPM/Nginx or artisan serve)
php deployment/performance-push/measure-and-report.php http://127.0.0.1:8000
```

Report is written to `deployment/performance-push/FINAL-PERFORMANCE-REPORT.md` with real RPS, errors, and latency (when HTTP is used).

**`wrk` on Laravel API paths (Sanctum, CRM, health/detailed):** see **[`../WRK-APP-LAYER-BENCHMARK-GUIDE.md`](../WRK-APP-LAYER-BENCHMARK-GUIDE.md)** · shell **`../wrk-app-layer-benchmark.sh`** · optional Lua **`wrk-sanctum-mix.lua`** (this folder) · results **`../WRK-APP-LAYER-RESULTS-TEMPLATE.md`**.
