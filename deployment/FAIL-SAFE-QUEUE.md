# Fail-Safe: Queue & Overload (Phase 9)

## Graceful fallback

- **Cache:** Use `CACHE_STORE=redis_file_failover` so if Redis is down, the app falls back to file cache and does not return 500.
- **Session:** If `SESSION_DRIVER=redis` and Redis is unavailable, Laravel will error. For maximum resilience on a single server, you can use `SESSION_DRIVER=file`; for multi-server, ensure Redis is highly available.
- **Queue:** With `QUEUE_CONNECTION=redis`, if Redis is down, dispatched jobs will fail. Run queue workers so jobs are consumed; monitor Redis memory.

## No crash on overload

- **Request timeout:** `RESILIENCE_REQUEST_TIMEOUT_SECONDS=60` (or similar) stops requests from hanging forever.
- **Database circuit breaker:** `DatabaseCircuitBreakerMiddleware` returns 503 after repeated DB failures so the app does not exhaust connections.
- **Throttling:** Web and API throttling (e.g. `RESILIENCE_WEB_THROTTLE_PER_MINUTE`, `throttle:api`) limit abuse and reduce overload risk.

## Queue overflow handling

- **Redis queue:** No fixed “overflow” limit; backlog grows until Redis memory or connection limits. Mitigations:
  - Run enough workers: `php artisan queue:work redis --queue=default,notifications,low --tries=3`
  - Monitor queue length (e.g. Redis LLEN or Laravel Horizon) and scale workers or add rate limiting on export/report endpoints.
- **Rate limit heavy endpoints:** Limit concurrent report/export requests per user so the queue does not grow unbounded.
- **Job `$tries` and `$timeout`:** Already set on `ExportListPdfJob`, `ExportReportJob`; failed jobs go to `failed_jobs` table for inspection.

## Summary

- Use **redis_file_failover** for cache when aiming for fail-safe.
- Keep **request timeout**, **circuit breaker**, and **throttling** enabled.
- Monitor **queue length** and **Redis memory**; scale workers or rate-limit heavy actions as needed.
