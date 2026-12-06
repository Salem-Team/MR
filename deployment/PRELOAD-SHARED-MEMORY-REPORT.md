# Preload Shared Memory Report

**Mission:** eliminate Redis from hot path and move from per-worker static cache to preloaded shared memory model.

## What changed

- `preload.php` now initializes:
  - `$GLOBALS['health_response'] = ['status' => 'ok', 'timestamp' => date('c')]`
- `app/Http/Controllers/Api/HealthController.php`:
  - `/api/health` reads directly from `$GLOBALS['health_response']`
  - fallback payload only if preload is not active
- `deployment/php-opcache-production.ini.snippet`:
  - `opcache.preload=/var/www/dar-elkhebra/preload.php`
  - `opcache.preload_user=www-data`

## Verification steps

```bash
# 1) Enable preload in php.ini and restart FPM
sudo systemctl restart php8.4-fpm

# 2) Run load test on hot endpoint
wrk -t16 -c500 -d30s https://your-domain.com/api/health

# 3) Optional full check
./deployment/verify-performance-target.sh https://your-domain.com

# 4) Memory/CPU snapshot during test
ps -o pid,pcpu,pmem,rss,cmd -C php-fpm8.4 --sort=-pcpu | head -n 15
```

## Before vs After (fill with real measurements)

| Metric | Before (per-worker static) | After (preload global) |
|---|---:|---:|
| `/api/health` req/s | ____ | ____ |
| `/api/health` avg latency | ____ | ____ |
| p95 latency | ____ | ____ |
| Non-2xx | ____ | ____ |
| Avg PHP-FPM RSS per worker | ____ | ____ |
| CPU % at 500 concurrency | ____ | ____ |
| Redis calls on `/api/health` | 0 | 0 |

## Expected outcome

- Faster cold behavior and more consistent latency on `/api/health`.
- No Redis/file cache calls on the hot endpoint.
- Better throughput under concurrency with reduced request-path overhead.

