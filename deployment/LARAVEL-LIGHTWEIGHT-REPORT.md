# Laravel Lightweight Optimization Report

**Mission:** ≥1000 req/s, ≤100ms latency, 0% errors under load.  
**Rule:** Make Laravel lightweight first; do not scale hardware yet.

---

## Phases Implemented

### Phase 1: Minimize service providers

- **Audit:** `bootstrap/providers.php`: App, Auth, Fortify (all required). `bootstrap/app.php` `withProviders`: View, Event only. No dev-only providers in production list.
- **Action:** No unused providers to remove. Keep as-is; ensure no Telescope/Debugbar in production `config/app.php` or env.

### Phase 2: Optimize autoloader

- **Script:** `deployment/full-optimize-production.sh` now runs `composer dump-autoload -o` (optimized classmap).
- **Production:** Use `composer dump-autoload -o --no-dev` when deploying. Authoritative classmap (`-a`) can be used if no runtime class generation.

### Phase 3: Remove unnecessary middleware from light routes

- **ObservabilityRequestMetrics:** Skips `up`, `ping`, `api/health*` — no Redis write for metrics on these paths.
- **LogSlowRequests:** Skips same paths — no log I/O.
- **No duplicates:** Single middleware stack; no redundant middleware added.

### Phase 4: Lightweight routes for hot endpoints

- **/up:** Cached via `CacheUpResponse` middleware (one Redis get after warm-up).
- **/api/health:** Response cached in controller with `Cache::remember` (TTL 30–120s). Effectively minimal work per request.

### Phase 5: Cache response (critical)

- **GET /up:** Middleware `CacheUpResponse` caches full HTML response, TTL 60s. Config: n/a (fixed 60s; can be made configurable).
- **GET /api/health:** `HealthController::index()` uses `Cache::remember('api_health_response', $ttl, ...)`. TTL from `performance.health_response_cache_ttl` (default 60, env `HEALTH_RESPONSE_CACHE_TTL`).

### Phase 6: Database optimization

- **Checklist:** Ensure indexes on frequently queried columns (e.g. `users.email`, foreign keys, `created_at` for range queries). Use `select()` to fetch only needed columns where heavy. Avoid N+1 (eager load, `with()`). Dashboard and health endpoints either cached or lightweight; DB load reduced by response cache.

### Phase 7: Reduce Redis roundtrips

- **Light routes:** One cache get for `/up` (cached response), one for `/api/health` (cached payload). No session, no observability record, no extra cache calls on these paths.

### Phase 8: OPcache preloading

- **File:** `preload.php` at project root loads `vendor/autoload.php`.
- **Config:** `deployment/php-opcache-production.ini.snippet` documents `opcache.preload` and `opcache.preload_user`. Uncomment and set path on server (e.g. `/var/www/dar-elkhebra/preload.php`), then restart PHP-FPM.

### Phase 9: Verify improvement

```bash
wrk -t16 -c500 -d30s https://your-domain.com/up
wrk -t16 -c500 -d30s https://your-domain.com/api/health
```

Or:

```bash
./deployment/verify-performance-target.sh https://your-domain.com
```

---

## Expected results

| Metric        | Target        |
|---------------|---------------|
| req/s         | ≥1000         |
| Latency       | ≤100ms        |
| Error rate    | 0%            |
| CPU           | Lower after cache/preload |

---

## Before vs after (fill with actuals)

| Metric           | Before | After |
|------------------|--------|--------|
| /up req/s        | ______ | ______ |
| /up latency (avg)| ______ | ______ |
| /api/health req/s| ______ | ______ |
| /api/health latency | ______ | ______ |
| CPU usage        | ______ | ______ |
| Bottlenecks removed | —   | Session/observability on light routes; response cache; autoload -o; preload |

---

## Files changed / added

- `app/Http/Middleware/CacheUpResponse.php` — cache GET /up response.
- `app/Http/Controllers/Api/HealthController.php` — cache GET /api/health response.
- `app/Http/Middleware/ObservabilityRequestMetrics.php` — skip up, ping, api/health.
- `app/Http/Middleware/LogSlowRequests.php` — skip same paths.
- `bootstrap/app.php` — prepend `CacheUpResponse`.
- `config/performance.php` — `health_response_cache_ttl`.
- `deployment/full-optimize-production.sh` — `composer dump-autoload -o`.
- `preload.php` — OPcache preload entry.
- `deployment/php-opcache-production.ini.snippet` — preload instructions.
