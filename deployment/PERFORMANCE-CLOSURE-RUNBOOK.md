# Performance Closure Runbook — 35 → 400–800 req/s

Run on **production VPS (Linux)**. Order matters.

---

## 1. Redis (critical blocker)

Without Redis, session and cache fall back or fail; performance target cannot be met.

```bash
# Install Redis server + PHP extension (phpredis)
sudo bash deployment/redis-install-verify.sh
```

**Verify:**

```bash
php -m | grep redis    # must show: redis
redis-cli ping         # must show: PONG
cd /var/www/dar-elkhebra-crm && php artisan production:verify --strict-drivers
```

**.env must have:**

```env
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

---

## 2. Queue workers (async jobs)

Jobs must run in workers, not in the HTTP request.

```bash
# Option A: Supervisor (recommended)
sudo cp deployment/supervisor-laravel-worker.conf /etc/supervisor/conf.d/laravel-worker.conf
# Edit path in command= to your app root
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start laravel-worker:*

# Option B: foreground (for testing)
php artisan queue:work redis --sleep=3 --tries=3
```

**Verify:**

```bash
./deployment/queue-verify.sh
# Jobs must be queued (not run in request): php artisan queue:verify-async
# With worker running: php artisan queue:verify-async --wait=5
# or: pgrep -f "queue:work" && echo "workers running"
```

---

## 3. Production infra

- **Nginx:** Use `deployment/nginx-production.conf` (symlink into sites-enabled, edit `server_name`, `root`, `fastcgi_pass`).
- **PHP-FPM:** Merge `deployment/php-fpm-www.conf.snippet` into pool config; restart PHP-FPM.
- **OPcache:** Merge `deployment/php-opcache.ini.snippet` into PHP-FPM php.ini; restart PHP-FPM.

```bash
./deployment/apply-production-infra.sh
```

Then:

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo systemctl restart php8.2-fpm
```

---

## 4. Load test (mandatory)

**On server (with wrk):**

```bash
# Install wrk if needed: apt install wrk
./deployment/load-test.sh https://your-domain.com
# Or directly:
wrk -t12 -c400 -d30s https://your-domain.com/ping
wrk -t12 -c600 -d30s https://your-domain.com/ping
wrk -t12 -c800 -d30s https://your-domain.com/ping
```

**Without wrk (e.g. Windows or CI):**

```bash
php deployment/load-test-php.php https://your-domain.com 200 30
```

Capture: **requests/sec**, **latency (p50/p95/p99)**, **error rate (non-2xx)**. Target: **400+ req/s**, **0% errors**; goal **600–800 req/s**.

---

## 5. Bottleneck loop

If target not reached:

1. **CPU** — `top` / `htop` during load; scale workers or optimize code.
2. **DB** — slow query log; add indexes; use Redis for cache/session.
3. **Redis** — `redis-cli info stats`; ensure phpredis and Redis server running.
4. **Queue** — ensure workers running; check `failed_jobs` and queue depth.

Fix and re-run load test.

---

## 6. Test suite (CI/local)

- **Memory:** `phpunit.xml` has `memory_limit=1024M`, `max_execution_time=300`.
- **Critical suite (must pass):** `php artisan test --testsuite=Critical` — health, API envelope, basic unit (14 tests).
- **Full suite:** `php artisan test` — many tests may fail due to tenant/seed; fix as needed. No OOM, no 60s timeout.

---

## 7. One-shot validation

```bash
./deployment/performance-closure-master.sh https://your-domain.com
```

Then fill **PERFORMANCE-CLOSURE-REPORT.md** (root) with actual RPS, latency, and bottlenecks.

---

## Quick reference

| Script | Purpose |
|--------|--------|
| `redis-install-verify.sh` | Install Redis + phpredis, verify |
| `queue-verify.sh` | Verify queue workers |
| `apply-production-infra.sh` | Nginx/PHP-FPM/OPcache + Laravel caches |
| `load-test.sh` | wrk load test (Linux) |
| `load-test-php.php` | PHP concurrent load test (no wrk) |
| `verify-production.sh` | Full production verification |
| `performance-closure-master.sh` | Redis + queue + infra + load test |
