# Production Scaling & High-Availability (1000+ RPS)

This document describes how to run Dar-Elkhebra CRM at **high concurrency** on Ubuntu 24.04 with Nginx, PHP-FPM, Redis, and queue workers.

---

## 0. Verification script (run on VPS)

After deployment, run the audit and light load test on the server:

```bash
cd /var/www/dar-elkhebra-crm
chmod +x deployment/verify-production.sh
./deployment/verify-production.sh https://your-domain.com
```

This checks: Nginx config (`nginx -t`), PHP-FPM processes, Laravel config/routes/views cache, Redis (`redis-cli ping`), curl response time, optional `wrk` load test, and recent Laravel/Nginx log errors. Exit code 0 = all critical checks passed.

---

## 1. Environment (Production)

Create `.env` from `.env.example` and set:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Redis (mandatory for high traffic)
CACHE_STORE=redis
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null
```

Optional tuning:

```env
RESILIENCE_WEB_THROTTLE_PER_MINUTE=600
API_RATE_LIMIT_PER_MINUTE=300
RESILIENCE_REQUEST_TIMEOUT_SECONDS=60
```

---

## 2. Laravel Optimize (after every deploy)

```bash
cd /var/www/dar-elkhebra-crm
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

---

## 3. Nginx

- Use `deployment/nginx-production.conf` as reference.
- Key settings: `worker_connections 4096`, `multi_accept on`, FastCGI cache zone.
- Create cache directory: `sudo mkdir -p /var/cache/nginx/php && sudo chown www-data:www-data /var/cache/nginx/php`
- Reload: `sudo nginx -t && sudo systemctl reload nginx`

---

## 4. PHP-FPM

- Apply `deployment/php-fpm-www.conf.snippet` to your pool (e.g. `www.conf`).
- Suggested: `pm = dynamic`, `pm.max_children = 50`, `pm.start_servers = 10`, `pm.max_requests = 500`.
- Restart: `sudo systemctl restart php8.2-fpm`

---

## 5. Redis

```bash
sudo apt install redis-server php-redis
sudo systemctl enable redis-server
sudo systemctl start redis-server
```

Ensure Laravel can connect (same host or set `REDIS_HOST`).

---

## 6. Queue Workers (Supervisor)

- **Quick install (on server):** `chmod +x deployment/supervisor-install.sh && ./deployment/supervisor-install.sh` — installs Supervisor if needed, copies config (with app path), and starts workers.
- **Manual:** Copy `deployment/supervisor-laravel-worker.conf` to `/etc/supervisor/conf.d/laravel-worker.conf`, update paths, then: `sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start laravel-worker:*`
- **Full reference:** See `deployment/QUEUE-RATE-EXCEPTIONS-SUPERVISOR.md` (Queue, rate limiting, exception handler, Supervisor).

---

## 7. Rate Limiting

- Web throttle is controlled by `config/resilience.php`: `web_throttle_per_minute` (default 120). For high traffic set `RESILIENCE_WEB_THROTTLE_PER_MINUTE=600` or higher.
- With Redis, rate limits are shared across all PHP-FPM workers.

---

## 8. Load Testing (mandatory before go-live)

Install tools:

```bash
# Apache Bench
sudo apt install apache2-utils

# wrk (recommended)
sudo apt install wrk
```

Run tests:

```bash
# 10k requests, 1000 concurrent
ab -n 10000 -c 1000 https://your-domain.com/

# 12 threads, 1000 connections, 30 seconds
wrk -t12 -c1000 -d30s https://your-domain.com/
```

Success criteria:

- No 500 errors
- Response time p95 < 300ms (or your SLA)
- No crashes; workers and Nginx stable

---

## 9. Monitoring

- **htop** – CPU/RAM
- **Laravel logs** – `storage/logs/laravel.log`
- **Nginx** – `access.log`, `error.log`
- **PHP-FPM** – optional `pm.status_path` and `ping.path` for health
- **Supervisor** – `supervisorctl status`

---

## 10. Auto-Healing

- Supervisor restarts queue workers on crash.
- For PHP-FPM, systemd restarts the service on failure if configured (e.g. `Restart=on-failure` in unit file).
- Database circuit breaker in the app returns 503 when DB is down instead of 500.

---

## 11. Frontend (Vue/Inertia)

- Build for production: `npm ci && npm run build`. Assets go to `public/build/`.
- The Vite config already uses **code splitting** (`manualChunks`) and **lazy-loaded routes** (Inertia + Vue Router). No extra steps required.
- Set `VITE_USE_BUILD=true` in production so the app serves from `public/build` only.
- For static assets, use a CDN by setting `ASSET_URL` if needed.

---

## 12. Final Validation

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] Redis used for cache, session, queue
- [ ] `config:cache`, `route:cache`, `view:cache` run after deploy
- [ ] Nginx + PHP-FPM tuned; FastCGI cache enabled where safe
- [ ] Queue workers running under Supervisor
- [ ] Load test: 1000+ concurrent, no 500s, stable response times
- [ ] Monitoring and logs in place
- [ ] Frontend: `npm run build`; `VITE_USE_BUILD=true`

---

## 13. Final verification checklist (audit before go-live)

| Phase | Check | Command / action |
|-------|--------|-------------------|
| **1 Config** | Nginx valid | `nginx -t` |
| | worker_connections ≥ 2048 | In nginx.conf `events { worker_connections 4096; }` |
| | PHP-FPM running | `ps aux \| grep php-fpm`; pool `pm.max_children` suitable for RAM |
| | Laravel cached | `php artisan about` → Config, Routes, Views = CACHED |
| | Redis up | `redis-cli ping` → PONG |
| **2 Perf** | Response time | `curl -o /dev/null -s -w "%{time_total}\n" https://your-domain.com` (target &lt;300ms) |
| | Memory/CPU | `free -h`; `htop` under load |
| **3 Load** | Stress test | `wrk -t12 -c500 -d30s https://your-domain.com` then `-c1000` |
| | No 500 / timeout | Inspect wrk output and Nginx/Laravel logs |
| **4 Fix loop** | If bottleneck | Add caching, optimize queries, tune PHP-FPM/Nginx, re-test |
| **5 Stability** | Survive 1000+ | Repeated refresh / wrk; no crash, no restart |
| **6 Edge** | Invalid / heavy | Test bad requests, large payloads, parallel logins |
| **7 Logs** | No critical | `tail -n 100 storage/logs/laravel.log`; `sudo tail -n 100 /var/log/nginx/error.log` |

Run the automated script on the server: `./deployment/verify-production.sh https://your-domain.com`

**Related docs:**
- **Queue, rate limiting, exception handler, Supervisor:** `deployment/QUEUE-RATE-EXCEPTIONS-SUPERVISOR.md`
- **Load test & deploy checklist (frontend + wrk/ab):** `deployment/LOAD-TEST-DEPLOY.md`
