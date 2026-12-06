# Production-Grade High-Performance Stack (600–800 req/s)

This document describes the infrastructure and validation required to run Dar-Elkhebra CRM as a **production-grade SaaS** with:

- **600–800+ requests/sec** (minimum 500)
- **0% error rate** under load
- **<200ms latency** (p95)
- **High concurrency stability**

---

## Critical rules

- **Do not** use `php artisan serve` in production.
- **Do not** use file cache, file session, or sync queue in production.
- **Do** use Nginx + PHP-FPM + Redis + OPcache and validate with real load tests.

---

## Phase 1: Infrastructure

| Component   | Role |
|------------|------|
| **Nginx**  | Reverse proxy, gzip, FastCGI cache, keepalive, worker_connections 4096+ |
| **PHP-FPM**| Process manager: `pm=dynamic`, `pm.max_children=60`, `pm.max_requests=500` |
| **Redis**  | Cache store, session driver, queue connection |
| **OPcache**| `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.validate_timestamps=0` |

**Apply:**

```bash
./deployment/apply-production-infra.sh
./deployment/redis-install-verify.sh
```

Merge into your server:

- `deployment/nginx-production.conf` → Nginx site config
- `deployment/php-fpm-www.conf.snippet` → PHP-FPM pool (e.g. `/etc/php/8.2/fpm/pool.d/www.conf`)
- `deployment/php-opcache.ini.snippet` → PHP-FPM php.ini (e.g. `/etc/php/8.2/fpm/conf.d/99-opcache.ini`)

Create FastCGI cache directory:

```bash
sudo mkdir -p /var/cache/nginx/php
sudo chown www-data:www-data /var/cache/nginx
```

---

## Phase 2: Redis migration

**.env (production):**

```env
CACHE_STORE=redis
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null
```

**Verify:**

```bash
redis-cli ping                    # PONG
./deployment/verify-redis-laravel.sh
php artisan production:verify --strict-drivers
```

---

## Phase 3: Queue system

Workers must run via **Supervisor** (or equivalent), not ad-hoc:

```bash
php artisan queue:work redis --sleep=1 --tries=3
```

Use the provided config:

```bash
sudo cp deployment/supervisor-laravel-worker.conf /etc/supervisor/conf.d/laravel-worker.conf
# Edit paths if app is not in /var/www/dar-elkhebra-crm
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start laravel-worker:*
```

Ensure:

- Exports/reports run as queued jobs (not blocking the request).
- Notifications are dispatched to the queue.
- Heavy work is not done inside controllers.

---

## Phase 4: Remove bottlenecks

| Avoid in production | Use instead |
|---------------------|------------|
| `QUEUE_CONNECTION=sync` | `QUEUE_CONNECTION=redis` |
| `SESSION_DRIVER=file`   | `SESSION_DRIVER=redis` |
| `CACHE_STORE=file`      | `CACHE_STORE=redis` |

Run before go-live:

```bash
php artisan production:verify --strict-drivers
```

This fails if cache/session/queue are not Redis in production.

---

## Phase 5: Nginx optimization (already in config)

- **gzip** on
- **fastcgi_cache** with 100MB zone (GET/HEAD, skip auth/dynamic and `/ping`)
- **keepalive** 65s, 1000 requests
- **worker_connections** 4096

`/ping` is intentionally excluded from FastCGI cache so load tests measure real PHP throughput.

---

## Phase 6: Real load test

**Requires:** `wrk` (e.g. `apt install wrk` or `brew install wrk`).

```bash
./deployment/load-test.sh http://localhost
```

This runs:

- Warm-up, then
- 12 threads × 400 connections × 30s
- 12 threads × 600 connections × 30s
- 12 threads × 800 connections × 30s

against `http://localhost/ping` and prints RPS, non-2xx count, and passes/fails against the target.

**Target:**

- ≥ **500 req/s** minimum (script fails below this).
- **600–800 req/s** goal.
- **0% errors** (non-2xx = 0).
- Latency **<200ms** (inspect wrk latency distribution in output).

---

## Phase 7–8: Target validation and optimization loop

If the load test fails:

1. **Analyse:** Check Nginx/PHP-FPM error logs, `storage/logs/laravel.log`, slow request logs.
2. **Tune:** Increase `pm.max_children` if CPU allows; ensure OPcache is enabled and `validate_timestamps=0` in production.
3. **Indexes:** Optimise slow queries and add DB indexes where needed.
4. **Middleware:** Reduce or cache heavy middleware where possible.
5. **Re-test:** Run `./deployment/load-test.sh` again.

Repeat until you meet:

- ≥ 600 req/s (or at least 500),
- 0% errors,
- Stable under concurrency.

---

## Phase 9: Final hardening

- **OPcache:** Enabled with `validate_timestamps=0` in production (no file checks per request).
- **APP_DEBUG=false**, **APP_ENV=production**.
- **config:cache**, **route:cache**, **view:cache** applied.
- **Secure headers:** X-Frame-Options, X-Content-Type-Options, X-XSS-Protection (in Nginx config).

One-shot Laravel cache rebuild:

```bash
./deployment/full-optimize-production.sh
```

---

## Summary

| Step | Command / action |
|------|------------------|
| Infra | `./deployment/apply-production-infra.sh` |
| Redis | `./deployment/redis-install-verify.sh`, `./deployment/verify-redis-laravel.sh` |
| Drivers | `.env`: `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis` |
| Workers | Supervisor with `deployment/supervisor-laravel-worker.conf` |
| Verify | `php artisan production:verify --strict-drivers` |
| Load test | `./deployment/load-test.sh http://localhost` |
| Harden | `./deployment/full-optimize-production.sh`, OPcache, no debug |

Result: **SaaS-grade, horizontally scalable, production-stable, high-performance backend** capable of 600–800 req/s with 0% errors when properly tuned.
