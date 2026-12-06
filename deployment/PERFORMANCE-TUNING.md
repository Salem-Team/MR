# Performance Tuning — Principal Engineer Checklist

**Mission:** ≥1200 req/s, ≤150ms latency, 0% errors under 1000 concurrent users.

**Critical insight:** Bottleneck is Laravel request lifecycle (session, middleware, providers, Redis). Optimize lifecycle first; do not add servers yet.

---

## Phase 1: Ultra-fast /ping (MANDATORY) ✅

**Move /ping outside Laravel.** NGINX serves it directly.

- **File:** `deployment/nginx-dar-elkhebra.conf`
- **Snippet:**
  ```nginx
  location = /ping {
      access_log off;
      return 200 "OK";
      add_header Content-Type text/plain;
  }
  ```
- **Apply:** Copy to `/etc/nginx/sites-available/dar-elkhebra`, then `nginx -t && systemctl reload nginx`.
- **Expected:** 2000–4000 req/s on `/ping`, zero PHP/Laravel.

---

## Phase 2: Remove session from hot routes ✅

- **No Redis session hit, no session locking** on `/api/*`, `/ping`, health endpoints.
- **Middleware:** `SkipSessionForLightRoutes` (marks `skip_session` for `/ping`, `/health*`, `api/*`).
- **Routes:** `/health`, `/health/db`, `/health/cache` use `Route::withoutMiddleware([StartSession::class])`.
- **API:** `/api/*` stateless (api middleware group has no StartSession).

---

## Phase 3: Lazy load / minimize boot ✅

- **Remove unused service providers:** Bootstrap already uses minimal `withProviders` (View, Event); App/Auth/Fortify stay.
- **Defer heavy services:** Singletons resolve on first use; keep boot lean.
- **Config + routes + view cached:** `php artisan config:cache`, `route:cache`, `view:cache` — **config already applied** in production.
- **Debug off:** `APP_DEBUG=false`, `APP_ENV=production`
- **Scripts:** `deployment/full-optimize-production.sh`, `deployment/optimize-production.sh`

---

## Phase 4: Cache everything possible ✅

- **Config cached** (see Phase 3).
- **Dashboard cached:** `DashboardService` uses `Cache::remember` with `CACHE_TTL_DASHBOARD` (production: 300s); invalidation via `CacheKeyRegistry::bumpDashboardVersion()`.
- **DB-heavy queries:** Dashboard stats, permission slugs, etc. use `CacheKeyRegistry` TTLs.
- No session on hot endpoints (Phase 2); no unnecessary cache reads on `/ping`, `/api/health`.

---

## Phase 5: OPcache + preloading ✅

- **File:** `deployment/php-opcache-production.ini.snippet`
- **Settings:** `opcache.enable=1`, `opcache.validate_timestamps=0`; optional `opcache.preload` if a preload script is added.
- **Apply:** Include in PHP-FPM (e.g. `/etc/php/8.4/fpm/conf.d/`), restart `php8.4-fpm`.

---

## Phase 6: NGINX tuning ✅

- **File:** `deployment/nginx-http-events-tuning.conf.snippet`
- **In `nginx.conf`:**
  - **main:** `worker_processes auto;`
  - **events:** `worker_connections 8192;` `multi_accept on;`
  - **http:** `sendfile on;` `keepalive_timeout 65;` `keepalive_requests 10000;`

---

## Phase 7: PHP-FPM smart scaling ✅

- **File:** `deployment/php-fpm-www-8.4.conf.snippet`
- **Tune by CPU:** Avoid overload; balance latency vs throughput. `pm.max_children` from RAM and worker RSS; 2–4 workers per core typical; reduce if CPU saturates.
- **Apply:** Merge into `/etc/php/8.4/fpm/pool.d/www.conf`, restart `php8.4-fpm`.

---

## Phase 8: Real test ✅

```bash
# HTTPS (production)
./deployment/verify-performance-target.sh https://dar-elkhebra.rootk-eg.com

# Or local
wrk -t16 -c500 -d30s https://your-domain.com/ping
wrk -t16 -c500 -d30s https://your-domain.com/api/health
```

**Target after optimization:**
- **/ping:** 2000–4000 req/s (Nginx direct), latency &lt;50ms.
- **API:** ≥1200 req/s, latency ≤150ms.
- **Errors:** 0% under 1000 concurrent users.

**Before vs after:** See **`deployment/PERFORMANCE-REPORT.md`** — fill req/s, latency, error rate from `verify-performance-target.sh` output.
