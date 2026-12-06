# Maximum Throughput & Concurrency — 12-Phase Checklist

This document is the single reference for **maximizing requests/sec, concurrent users, and stability** on a single VPS, then preparing for horizontal scaling.

---

## Phase 1: Eliminate Bottlenecks (Redis Only)

| Item | Required | Status |
|------|----------|--------|
| **CACHE_DRIVER** | `redis` | Set in `.env`; use `CACHE_STORE=redis` for max throughput, or `redis_file_failover` for failover. |
| **SESSION_DRIVER** | `redis` | No file session; no session locks. |
| **QUEUE_CONNECTION** | `redis` | Never `sync` in production. |

```env
CACHE_STORE=redis
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
```

Ensure Redis is running and queue workers are started (Supervisor). See `deployment/supervisor-laravel-worker.conf`.

---

## Phase 2: Stateless System

- No reliance on local disk for session or cache (Redis only).
- No session file locks; Redis session is non-blocking.
- Shared Redis across app instances when scaling horizontally.

---

## Phase 3: Query Optimization

- **CustodyController::index** — Single aggregated query for stats (done).
- **Dashboard** — Cached with `Cache::remember` (5 min TTL).
- **Indexes** — Migration `2026_03_19_120000_add_timesheets_and_list_performance_indexes` adds indexes for timesheets and jobs.
- Use **pagination** everywhere; `performance.max_per_page` caps list size (default 100).
- Audit remaining list/report endpoints for N+1 and add `with()` or raw aggregates where needed.

---

## Phase 4: Heavy Task Offloading

| Task | Status |
|------|--------|
| Report exports (PDF/Excel) | Queued via `ExportReportJob`; user gets notification + one-time download link. |
| Notifications / Mail | `ShouldQueue`; run in workers when `QUEUE_CONNECTION=redis`. |
| Dashboard heavy calculations | Inside `Cache::remember`; cold path runs once per TTL. |
| List "table-pdf" exports | ✅ Queued via `ExportListPdfJob` for Designation, Branch, Department, Employee, Shift, Leave, Project, Task, Contract, Attendance, Timesheet, Client, Salary, Salaries inventory. Controllers dispatch job and redirect; user gets notification + one-time download link. Single-entity PDFs (e.g. one contract, one invoice) remain inline by design. |

All critical heavy work (reports, notifications, mail, list PDFs) runs in queue or cache.

---

## Phase 5: Aggressive Caching

- **Dashboard:** `DashboardService` uses `Cache::remember` with `config('performance.dashboard_cache_ttl', 300)`.
- **Client index stats:** `Cache::remember('clients_index_stats', 120, ...)`.
- **Invoice stats:** CacheKeyRegistry for tenant-scoped keys.
- Use `Cache::remember(key, 300, fn() => ...)` for any repeated stats/list aggregates.

---

## Phase 6: Nginx Performance Tuning

Use `deployment/nginx-production.conf`:

- **gzip** — Enabled (level 5, common MIME types).
- **keepalive** — `keepalive_timeout 65`, `keepalive_requests 1000`.
- **worker_connections** — 4096; `worker_processes auto`.
- **FastCGI cache** — GET requests cached (skip for login, dashboard, api, admin, and when cookie present); 60m validity.

Symlink or include in your Nginx site config; set `root` and `fastcgi_pass` to match your VPS.

---

## Phase 7: PHP-FPM Tuning

Use `deployment/php-fpm-www.conf.snippet`:

- **pm = dynamic**, **pm.max_children = 50** (tune for RAM: ~50–80 MB per child; 2 GB RAM → ~25–30 children).
- **pm.start_servers**, **pm.min_spare_servers**, **pm.max_spare_servers** for scaling.
- **pm.max_requests = 500** to recycle workers.
- **request_terminate_timeout = 120** to avoid hung workers.

Use `deployment/php-opcache.ini.snippet` for OPcache + JIT:

- **opcache.enable=1**, **opcache.validate_timestamps=0** in production (run `php artisan config:cache` after deploy).
- **opcache.jit_buffer_size=128M**, **opcache.jit=1255** for maximum throughput.

Restart PHP-FPM after changes.

---

## Phase 8: Frontend Optimization

- **Lazy load routes** — Inertia + Vite use `import.meta.glob`; dashboard and heavy pages are lazy-loaded.
- **manualChunks** in `vite.config.js` — vendor, vuetify, charts, fullcalendar split; heavy chunks load on demand.
- Run `npm run build` and ensure critical path stays under ~500 KB; large chunks only on relevant routes.

---

## Phase 9: Load Testing (Mandatory)

Install **wrk** (e.g. `apt install wrk` or `brew install wrk`). Then:

```bash
# From project root
./deployment/load-test.sh http://127.0.0.1:8000
```

Or run manually:

```bash
# Light endpoint — max RPS
wrk -t12 -c500 -d30s http://127.0.0.1:8000/ping

# Higher concurrency
wrk -t12 -c1000 -d30s http://127.0.0.1:8000/ping

# App entry (no auth)
wrk -t12 -c200 -d20s http://127.0.0.1:8000/
```

**Analyze:** Requests/sec, latency distribution, non-2xx/5xx count. Target: no 500s, stable latency under load.

---

## Phase 10: Optimization Loop

1. **Detect slow endpoints** — Set `PERFORMANCE_LOG_SLOW_REQUESTS=true` and `PERFORMANCE_SLOW_REQUEST_THRESHOLD=2.0` in `.env`; check `storage/logs/laravel.log` for "Slow request" entries.
2. **Optimize** — Add cache, reduce queries, move work to queue, add indexes.
3. **Re-run load test** — Confirm improved RPS and latency.
4. Repeat until no bottlenecks and stable under target load.

---

## Phase 11: Prepare for Horizontal Scaling

- **Stateless app** — Session and cache in Redis; no local file dependency.
- **Shared Redis** — Same Redis for all app servers (cache, session, queue).
- **Load balancer** — Sticky session not required when using Redis session; health check to `/ping` or `/health`.
- **Queue workers** — Run on one or more dedicated nodes; same Redis queue.
- **Storage** — Use shared storage (e.g. S3 or NFS) for uploads if multiple app servers serve the same files.

---

## Phase 12: Fail-Safe System

- **Never crash** — Exception handler returns safe HTML/JSON (no empty 500).
- **Always respond** — Request timeout guard (`resilience.request_timeout_seconds`); circuit breaker for DB.
- **Overload** — `ThrottleWeb` returns 429 with Retry-After when rate limit exceeded; avoids exhaustion.
- **Health** — Use for load balancer and monitoring:
  - **GET /ping** — Lightweight 200 (no auth).
  - **GET /health** — App health.
  - **GET /health/db** — Database connectivity.
  - **GET /health/cache** — Cache (Redis) connectivity.
  - **GET /api/health** — API health (if using API).

---

## Final Validation

System must achieve:

- **High requests/sec** — Measure with wrk on `/ping` and key pages.
- **High concurrent users** — No 500s; 429 when over limit (expected).
- **Stable performance** — Latency and RPS consistent over test duration.
- **No 500 errors** under normal and high load (except when timeout/circuit breaker triggers 503 by design).

---

## Quick Reference

| Config | Location |
|--------|----------|
| Nginx | `deployment/nginx-production.conf` |
| PHP-FPM | `deployment/php-fpm-www.conf.snippet` |
| OPcache | `deployment/php-opcache.ini.snippet` |
| Load test | `deployment/load-test.sh` |
| Queue workers | `deployment/supervisor-laravel-worker.conf`, `supervisor-install.sh` |
| Performance config | `config/performance.php` |
| Slow request logging | `PERFORMANCE_LOG_SLOW_REQUESTS`, `PERFORMANCE_SLOW_REQUEST_THRESHOLD` |
