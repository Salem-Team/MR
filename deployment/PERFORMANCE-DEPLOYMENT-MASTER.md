# High-Performance SaaS Backend — Deployment Master

**Dar-Elkhebra CRM** — Target: **≥1000 req/s**, **≥1500 concurrent users**, **<150ms cached / <300ms DB**, **0% errors**.

---

## Absolute Rules

- **DO NOT** assume anything works — verify everything on the server.
- **DO NOT** leave file cache, file session, or sync queue in production.
- **DO NOT** stop until load test proves success (Phase 12).
- **Optimize in order:** Infrastructure → Laravel → DB → validate with wrk.

**Composer shortcuts:** `composer run smoke` (PHPUnit Smoke), `composer run performance:docker:up|down|logs` (see `deployment/performance/docker-compose.yml`). **Octane (Linux):** `deployment/OCTANE-LINUX.md`, then `composer run octane:install` / `composer run octane:start`.

---

## Phase 1: Server Rebuild (Mandatory)

Remove unstable runtimes; install clean stack on **Ubuntu 24.04** (4 vCPU, 16GB RAM).

**Run on VPS:**

```bash
sudo bash deployment/REBUILD-SERVER-UBUNTU24.sh
```

**Installs:** Nginx (stable), PHP 8.3 + PHP-FPM, Redis, MySQL 8, Supervisor, wrk.

**PHP extensions:** redis, opcache, pdo_mysql, intl, bcmath, pcntl, sockets (pcntl/sockets via php8.3-cli if needed).

---

## Phase 2: PHP-FPM Extreme Tuning

Copy `deployment/php-fpm-www-extreme.conf` into `/etc/php/8.3/fpm/pool.d/www.conf` (or merge the `[www]` section).

- `pm = dynamic`
- `pm.max_children = 120`
- `pm.start_servers = 30`
- `pm.min_spare_servers = 15`
- `pm.max_spare_servers = 50`
- `pm.max_requests = 1000`

Restart: `sudo systemctl restart php8.3-fpm`

---

## Phase 3: OPcache + JIT

Copy `deployment/php-opcache-extreme.ini` into `/etc/php/8.3/fpm/conf.d/99-opcache.ini` and `/etc/php/8.3/cli/conf.d/99-opcache.ini`.

- `opcache.memory_consumption=512`
- `opcache.max_accelerated_files=40000`
- `opcache.validate_timestamps=0`
- `opcache.jit_buffer_size=256M`
- `opcache.jit=1255`

Restart PHP-FPM.

---

## Phase 4: Redis (Non-Negotiable)

**1) .env on server** (use `deployment/.env.production.example` as reference):

```env
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_CACHE_DB=1
REDIS_QUEUE_DB=2
REDIS_PERSISTENT=true
```

**2) Redis tuning** — merge `deployment/redis-production.conf` into `/etc/redis/redis.conf`:

- `maxmemory-policy allkeys-lru`
- `tcp-keepalive 60`

Restart: `sudo systemctl restart redis-server`

**3) Verify:** `bash deployment/verify-redis-production.sh` (cache write, session driver, queue driver).

---

## Phase 5: Queue System (High Concurrency)

Use **Supervisor** with 8–12 workers. Copy `deployment/supervisor-laravel-worker-extreme.conf` to `/etc/supervisor/conf.d/laravel-worker.conf`.

Command: `php artisan queue:work redis --sleep=1 --tries=3 --timeout=60`

Then:

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start laravel-worker:*
```

Ensure no blocking jobs run inside HTTP requests; all heavy work (exports, reports, notifications) must be queued.

### Laravel scheduler (cron) — required for background automation

`routes/console.php` registers **overlap-safe** tasks: observability scans, autonomous agent cycles, backups, UX pruning, and **`self-healing:run`** (only when `SELF_HEALING_ENABLED=true`). **Without `schedule:run` every minute, these never execute.**

Example crontab (adjust app path and PHP user):

```cron
* * * * * cd /var/www/dar-elkhebra-crm && php artisan schedule:run >> /dev/null 2>&1
```

**Optional** rule-based self-healing (default off): [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md) · env block: [`.env.production.example`](./.env.production.example).

---

## Phase 6: Nginx Extreme Tuning

Use `deployment/nginx-extreme.conf` as your main Nginx config (or merge its `events` and `http` blocks).

- `worker_connections 8192`
- `multi_accept on`
- `use epoll`
- `keepalive_requests 10000`
- `fastcgi_buffers 16 16k`
- `fastcgi_buffer_size 32k`
- `fastcgi_cache_path` keys_zone=FASTCGI:200m

Set `root` and `server_name` for your app. Restart: `sudo systemctl restart nginx`

---

## Phase 7: Database Optimization

- **Slow query log:** merge `deployment/mysqld-extreme.cnf` into MySQL config; enable `slow_query_log`, `long_query_time = 2`.
- **Indexes:** run migrations (includes `2026_03_23_100000_add_dashboard_and_invoice_performance_indexes` and existing performance index migrations).
- **No N+1:** use eager loading (`with()`) everywhere; DashboardService uses single-query aggregates for clients, projects, tasks, contracts.

---

## Phase 8: Laravel Hard Optimization

On the server (after deploy):

```bash
cd /var/www/dar-elkhebra-crm
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

Or run: `bash deployment/full-optimize-production.sh`

Ensure **no `env()` in runtime code** (use `config()` only; config is cached). Ensure **APP_DEBUG=false**, **APP_ENV=production**.

---

## Phase 9: Remove All Bottlenecks

- **Remove:** file cache, file session, sync queue, debug mode, any blocking logic in request path.
- **Force:** CACHE_STORE=redis, SESSION_DRIVER=redis, QUEUE_CONNECTION=redis.

---

## Phase 10: Code Optimization

- **DashboardService:** already uses Cache::remember and single-query aggregates for clients/projects/tasks/contracts stats.
- **Heavy endpoints:** cache where appropriate; reports/exports run via queue (ExportReportJob, ExportListPdfJob).
- **Services layer:** eager load relations; pagination capped (e.g. PERFORMANCE_MAX_PER_PAGE=100).

---

## Phase 11: Frontend Optimization

- **Vite:** build uses `manualChunks` (vuetify, vue, inertia, charts, etc.); vendor split and lazy route chunks are in place.
- Run `npm run build` for production assets.

---

## Phase 12: Real Load Testing (Mandatory)

Install wrk (if not already): `sudo apt install wrk -y`

Run:

```bash
./deployment/load-test-extreme.sh http://127.0.0.1
```

Tests: `wrk -t12 -c400 -d30s`, `-c800`, `-c1200` against `/ping`. Target: **≥1000 req/s**, **0% Non-2xx**.

---

## Phase 13: Performance Loop

If target not reached:

1. Analyze CPU (htop, top).
2. Analyze DB (slow query log, EXPLAIN).
3. Optimize queries and indexes.
4. Increase PHP-FPM workers or Nginx worker_connections if needed.

Repeat until **≥1000 req/s** and **stable at 1500+ concurrent users**.

---

## Phase 14: Stress + Failure Test

Run: `./deployment/stress-test-extreme.sh [BASE_URL]`

- Simulates overload (1500 then 2000 connections, 30s each).
- Success = no connection refused (server did not crash); 503/timeout under extreme load is acceptable (graceful degradation).

---

## Phase 15: Final Report

**Generate report from load test:** `./deployment/generate-final-report.sh [BASE_URL] [OUTPUT_MD]`  
Writes markdown with max req/s, latency, error rate, and target checklist (default: `FINAL-PERFORMANCE-REPORT.md`).

Or fill manually after load and stress tests:

| Metric | Value |
|--------|--------|
| **Max req/s** | _____ |
| **Latency p50** | _____ ms |
| **Latency p95** | _____ ms |
| **Latency p99** | _____ ms |
| **Error rate** | _____ % |
| **Max concurrent users (stable)** | _____ |
| **Bottlenecks fixed** | List (e.g. Redis, OPcache, PHP-FPM children, indexes) |

**Final result:** System is HIGH-PERFORMANCE SaaS, STABLE under heavy load, READY for scaling.

---

## File Reference

| File | Purpose |
|------|---------|
| `REBUILD-SERVER-UBUNTU24.sh` | Phase 1 install script |
| `php-fpm-www-extreme.conf` | PHP-FPM pool (120 children) |
| `php-opcache-extreme.ini` | OPcache 512M, JIT 256M |
| `redis-production.conf` | Redis maxmemory-policy, tcp-keepalive |
| `supervisor-laravel-worker-extreme.conf` | 10 queue workers |
| `nginx-extreme.conf` | Nginx 8192 connections, FastCGI cache |
| `mysqld-extreme.cnf` | MySQL slow log, InnoDB tuning |
| `.env.production.example` | Production .env (Redis, no file/sync) + optional observability / self-healing block |
| [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md) | Opt-in rule-based healing; needs scheduler + env when enabled |
| `load-test-extreme.sh` | wrk 400/800/1200 conn, target 1000 req/s |
| `stress-test-extreme.sh` | Phase 14: overload 1500/2000 conn, no crash |
| `generate-final-report.sh` | Phase 15: generate FINAL-PERFORMANCE-REPORT.md from wrk output |
| `verify-redis-production.sh` | Verify cache/session/queue use Redis |

---

## Prove performance with real data (runbook)

**Run real wrk on VPS;** capture CPU/RAM; detect bottlenecks; fix from data.

- **`deployment/PROVE-PERFORMANCE-RUNBOOK.md`** — Single runbook: Phase 1 wrk commands (single + distributed), Phase 2 capture metrics (htop, Redis), Phase 3 detect bottleneck (CPU/RAM/Redis/DB), Phase 4 fix, Phase 5 real endpoints, Phase 6 failure test, Phase 7 loop, Phase 8 final report.
- **`deployment/run-real-load-test.sh [BASE_URL]`** — Runs `wrk -t16 -c500/1000/2000 -d60s` and outputs metrics block for report (RPS, errors, reminder to paste CPU/RAM from htop).
- **`deployment/WRK-APP-LAYER-BENCHMARK-GUIDE.md`** + **`deployment/wrk-app-layer-benchmark.sh`** — wrk on **PHP/API** paths (detailed health, Sanctum `auth/user`, CRM dashboard); complementary to edge `/api/health` certification. Results: **`WRK-APP-LAYER-RESULTS-TEMPLATE.md`**.

---

## Push to maximum limit (real measurement)

For **strict target** (≥1000 req/s real, ≥1500 concurrent, <150ms/<300ms latency, 0% errors):

- Use **`deployment/performance-push/`**: advanced load test (60s), real user simulation, CPU/RAM monitoring, PHP-FPM tuning, DB slow query & Redis profiling, bottleneck audit, performance loop, stability test, final report template.
- Run: **`load-test-advanced.sh`** then **`performance-loop.sh`** until target met. See **`performance-push/README.md`**.

---

## Distributed system (5000+ req/s, 10k concurrent)

For **horizontal scaling**, **load balancing**, and **zero downtime**, see:

- **`deployment/distributed/README-DISTRIBUTED.md`** — full architecture (LB, multiple app instances, central Redis, queue distribution, failover, stateless checklist).
- **`deployment/distributed/`** — Nginx load balancer config, PHP-FPM pools (app1/app2), `.env.distributed.example`, supervisor workers, `load-test-distributed.sh` (target 5000 req/s).

---

**Final rule:** Do not stop until **≥1000 req/s**, **≥1500 concurrent users stable**, **0% errors under load**.
