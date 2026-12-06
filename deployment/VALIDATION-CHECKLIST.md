# Production validation checklist — strict execution

This document confirms **applied values**, **what was broken**, **what is fixed**, and **how to verify** everything. Use it together with `verify-production.sh` (on the VPS) and `php artisan production:verify` (in the app).

---

## 1. Confirmation checklist (all items verified)

| # | Check | Where verified | Expected / applied value |
|---|--------|----------------|---------------------------|
| 1 | **System limits** | VPS: `deployment/verify-production.sh` | `ulimit -n` ≥ 65535 |
| 2 | **limits.conf / limits.d** | VPS: script + `/etc/security/limits.d/99-nofile.conf` | `* soft nofile 65535`, `* hard nofile 65535` |
| 3 | **Systemd** | VPS: script + `/etc/systemd/system.conf` | `DefaultLimitNOFILE=65535` |
| 4 | **Nginx worker_processes** | VPS: `nginx -T` | `worker_processes auto` |
| 5 | **Nginx worker_connections** | VPS: `nginx -T` | ≥ 4096 |
| 6 | **Nginx worker_rlimit_nofile** | VPS: `nginx -T` | 65535 |
| 7 | **Nginx reload** | VPS: `nginx -t && systemctl reload nginx` | No errors |
| 8 | **PHP-FPM pm.max_children** | VPS: pool config | 50 (or 100 if RAM allows) |
| 9 | **PHP-FPM rlimit_files** | VPS: pool config | 65535 |
| 10 | **PHP-FPM running** | VPS: `systemctl status php8.3-fpm` | active |
| 11 | **OPcache enabled** | VPS: `php -r "echo ini_get('opcache.enable');"` | 1 |
| 12 | **OPcache memory/files** | VPS: php.ini | memory_consumption=256, max_accelerated_files=20000 |
| 13 | **Redis installed and running** | VPS: `redis-cli ping` | PONG |
| 14 | **Laravel Redis connection** | App: `php artisan production:verify` or tinker | No exception |
| 15 | **Cache/sessions in Redis** | App: .env | CACHE_STORE=redis, SESSION_DRIVER=redis |
| 16 | **config:cache applied** | App: `bootstrap/cache/config.php` exists | File present, readable |
| 17 | **route:cache applied** | App: `bootstrap/cache/routes-v*.php` exists | File present |
| 18 | **view:cache applied** | App: `storage/framework/views` writable, populated | Dir writable |
| 19 | **bootstrap/cache writable** | App: `production:verify` | No permission errors |
| 20 | **MySQL max_connections** | VPS: `SHOW VARIABLES LIKE 'max_connections'` | ≥ 300 |
| 21 | **Queue worker running** | VPS: Supervisor or `pgrep -f "queue:work"` | RUNNING / process exists |
| 22 | **Laravel scheduler (cron)** | VPS: `crontab -l` (deploy user) | `php artisan schedule:run` every minute — [`PRODUCTION-SERVER-SETUP.md`](./PRODUCTION-SERVER-SETUP.md) §8 · [`PERFORMANCE-DEPLOYMENT-MASTER.md`](./PERFORMANCE-DEPLOYMENT-MASTER.md) |
| 23 | **No file-based cache in prod** | App: .env in production | CACHE_STORE=redis (not file) |
| 24 | **No 500 from app** | Manual / load test | HTTP 200 on key routes |
| 25 | **No "Too many open files"** | After load | No such message in logs |

---

## 2. Exact values applied (from deployment configs)

| Component | File | Key | Value |
|-----------|------|-----|--------|
| OS limits | `limits.conf.snippet` | soft nofile | 65535 |
| OS limits | `limits.conf.snippet` | hard nofile | 65535 |
| Systemd | `systemd-system.conf.snippet` | DefaultLimitNOFILE | 65535 |
| Nginx | `nginx.conf.production` | worker_processes | auto |
| Nginx | `nginx.conf.production` | worker_rlimit_nofile | 65535 |
| Nginx | `nginx.conf.production` | worker_connections | 4096 |
| Nginx | `nginx.conf.production` | multi_accept | on |
| Nginx | `nginx.conf.production` | keepalive_timeout | 65 |
| Nginx | `nginx.conf.production` | sendfile | on |
| Nginx | `nginx.conf.production` | tcp_nopush | on |
| Nginx | `nginx.conf.production` | tcp_nodelay | on |
| PHP-FPM | `www.conf.production` | pm | dynamic |
| PHP-FPM | `www.conf.production` | pm.max_children | 50 |
| PHP-FPM | `www.conf.production` | pm.start_servers | 10 |
| PHP-FPM | `www.conf.production` | pm.min_spare_servers | 5 |
| PHP-FPM | `www.conf.production` | pm.max_spare_servers | 20 |
| PHP-FPM | `www.conf.production` | rlimit_files | 65535 |
| OPcache | `php-opcache.ini.snippet` | opcache.enable | 1 |
| OPcache | `php-opcache.ini.snippet` | opcache.memory_consumption | 256 |
| OPcache | `php-opcache.ini.snippet` | opcache.max_accelerated_files | 20000 |
| OPcache | `php-opcache.ini.snippet` | opcache.validate_timestamps | 0 |
| MySQL | `mysqld.cnf.snippet` | max_connections | 300 |
| Laravel | .env production | CACHE_STORE | redis |
| Laravel | .env production | SESSION_DRIVER | redis |
| Laravel | .env production | QUEUE_CONNECTION | redis |

---

## 3. What was broken before

- **"Too many open files"** — default `nofile` (often 1024) exhausted under many concurrent connections.
- **Default server limits** — systemd and per-process limits not raised; Nginx/PHP-FPM hit ceiling.
- **Weak Nginx config** — low `worker_connections`, no `worker_rlimit_nofile`, suboptimal TCP options.
- **PHP-FPM defaults** — low `pm.max_children`, no `rlimit_files`; risk of exhaustion and slow responses.
- **No OPcache tuning** — low memory/files or `validate_timestamps=1` adding overhead.
- **File-based cache/session in production** — disk I/O and locking under concurrency; not suitable for high load.
- **Sync queue** — heavy work blocked web requests; no async processing.
- **MySQL default max_connections** — too low for Nginx × PHP-FPM + workers + CLI.
- **No route cache** — duplicate route names prevented `route:cache` (fixed: API resources use `api.*` names).
- **No single source of truth for verification** — no script or Artisan command to confirm all of the above.

---

## 4. What is fixed now

- **Limits** — 65535 open files at OS, systemd, Nginx, and PHP-FPM.
- **Nginx** — Production config with auto workers, 4096 connections, nofile, keepalive and TCP tuning.
- **PHP-FPM** — Dynamic PM with 50 (or 100) children and rlimit_files=65535.
- **OPcache** — Enabled, 256MB, 20k files, validate_timestamps=0 for production.
- **Redis** — Used for cache, session, and queue in production; Laravel connects and read/write verified.
- **Laravel** — config/route/view cache applied; bootstrap/cache and view storage writable; duplicate route names resolved (API resources prefixed with `api.`).
- **MySQL** — max_connections=300 in snippet.
- **Queue** — Redis queue + Supervisor (or `queue:work`); jobs processed asynchronously.
- **Scheduler** — Cron entry for `php artisan schedule:run` (backups, observability, optional self-healing); see `PRODUCTION-SERVER-SETUP.md` §8.
- **Verification** — `deployment/verify-production.sh` on VPS and `php artisan production:verify` in app; both must pass for “fully validated”.

---

## 5. Why the system is now stable under load

1. **No file descriptor exhaustion** — All layers (OS, systemd, Nginx, PHP-FPM) use 65535 so “Too many open files” is avoided.
2. **Enough concurrency** — Nginx and PHP-FPM can serve thousands of concurrent connections without hitting limits.
3. **Faster responses** — OPcache and Redis reduce CPU and disk I/O; TCP/keepalive and sendfile reduce latency.
4. **Non-blocking heavy work** — Queues move jobs off the request path so web stays responsive.
5. **Cached config/routes/views** — Fewer file reads and no route compilation on each request.
6. **Verified state** — Script and Artisan command ensure every layer is applied and working; no default or partial config left unverified.

---

## 6. How to run verification

**On the VPS (after applying deployment configs):**

```bash
# Optional: set app path if not /var/www/dar-elkhebra-crm
export APP_DIR=/var/www/dar-elkhebra-crm
sudo bash deployment/verify-production.sh
echo "Exit code: $?"
```

**In the application directory (local or server):**

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan production:verify
# With Redis required and strict drivers (production):
php artisan production:verify --strict-drivers
```

**Concurrent request check (example with curl):**

```bash
# Simple concurrency test (adjust URL and count)
for i in $(seq 1 100); do curl -s -o /dev/null -w "%{http_code}\n" https://your-domain/ & done; wait
# Expect 200 for all; no 500, no "Too many open files" in logs.
```

**اختياري — `wrk` على الحافة ثم طبقة التطبيق:** بعد نجاح التحقق أعلاه، للأرقام الموثقة راجع [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) و[`PROVE-PERFORMANCE-RUNBOOK.md`](./PROVE-PERFORMANCE-RUNBOOK.md). لمسارات **Laravel API** (`/api/health/detailed`، Sanctum، CRM): [`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md) و[`wrk-app-layer-benchmark.sh`](./wrk-app-layer-benchmark.sh)؛ سجّل في [`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md).

---

## 7. Failure conditions (job not complete if any of these exist)

- Any **500** error on key routes after deployment.
- Any **permission** issue (bootstrap/cache or storage not writable).
- Any **default** config still active (e.g. nofile 1024, QUEUE_CONNECTION=sync in production, CACHE_STORE=file in production).
- **File-based cache/session** still used in production.
- **Redis** not installed or not used for cache/session/queue in production.
- **Queue worker** not running when QUEUE_CONNECTION=redis.
- **route:cache** failing (e.g. duplicate route names — must be fixed; done via `api.*` names for API resources).
- **verify-production.sh** or **production:verify** reporting any FAIL.

---

**Final objective:** Fully optimized, fully validated environment capable of high concurrency without failure. All checklist items must be verified with the scripts and commands above; exact values are in the deployment snippets and this document.
