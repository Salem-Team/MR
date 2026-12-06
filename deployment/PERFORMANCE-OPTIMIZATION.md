# Performance Optimization Summary

This document summarizes the production-grade performance changes applied to Dar-Elkhebra CRM.

## 1. Environment & Infrastructure

- **APP_ENV=production**, **APP_DEBUG=false** in production.
- **CACHE_STORE=redis_file_failover** — Redis with file fallback so the app does not crash if Redis is temporarily unavailable.
- **SESSION_DRIVER=redis** — Shared sessions for horizontal scaling.
- **QUEUE_CONNECTION=redis** — All queued jobs (notifications, mail, finance listeners, report exports) run in workers instead of in-request.

After deploy, run (clear then rebuild for maximum performance):

```bash
./deployment/optimize-production.sh
```

Or manually: `php artisan optimize:clear` then `php artisan config:cache` then `route:cache` then `view:cache`.

## 2. Queue Workers (Critical)

Heavy work is moved to the queue:

- Notifications and mail (already `ShouldQueue`) run asynchronously when `QUEUE_CONNECTION=redis`.
- **Report exports (Excel/PDF)** are queued: user requests export → job runs in background → user gets a notification with a one-time download link.

Start workers (e.g. with Supervisor):

```bash
php artisan queue:work redis --queue=notifications,default --tries=3 --timeout=300
```

See `deployment/supervisor-laravel-worker.conf` and `deployment/supervisor-install.sh`.

## 3. Dashboard & Caching

- Dashboard data is computed inside **Cache::remember** (5 min TTL by default) to avoid thundering herd and reduce DB load.
- **CACHE_TTL_DASHBOARD** (default 300) is configurable via `.env`.
- Live data (e.g. attendance today) is merged after cache and is not cached.

## 4. Heavy Exports (No Longer Blocking)

- **Finance reports** (trial balance, income statement, PDF/Excel): request returns immediately with “تم بدء تصدير التقرير. سنقوم بإشعارك عند الجاهزية.”; the export runs in a job; user receives a notification with a link to download.
- **Custody report Excel**: same flow.
- Download link: `/exports/download/{token}` (one-time; token stored in cache by the job).

## 5. Database & Code

- Custody index stats use a **single aggregated query** (no N+1 counts).
- Failed queue jobs use the app database (`config/queue.php` failed driver).
- Existing performance indexes (migrations in `database/migrations`) are used for reports and lists.
- **Migration `2026_03_19_120000_add_timesheets_and_list_performance_indexes`**: indexes on `timesheets` (date, user_id+status, status) and `jobs` (queue). Run `php artisan migrate` after deploy.
- **Export limits**: `ClientController::exportClient` and `TimesheetController::export` cap results (e.g. 1000/5000) to avoid memory exhaustion.

## 6. Frontend

- Vite **manualChunks** (vuetify, vendor, charts, etc.) and route-based code splitting are in place; heavy chunks load on demand.

## 7. Validation Checklist

- [ ] Redis installed and running; `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis` (or `CACHE_STORE=redis` / `redis_file_failover`).
- [ ] Queue workers running (Supervisor or equivalent); run `./deployment/verify-production.sh` to verify.
- [ ] `config:cache`, `route:cache`, `view:cache` run after every deploy.
- [ ] `php artisan production:verify --strict-drivers` passes (included in `verify-production.sh` Phase 0).
- [ ] Test: login, dashboard, request a report export, confirm notification and download link work.
- [ ] No 500 errors on high concurrency; health endpoints `/health`, `/health/db`, `/health/cache` used for monitoring.
- [ ] Load test: run `./deployment/load-test.sh [BASE_URL]` (wrk c300/c600/c800); fill `PERFORMANCE-FINAL-REPORT.md` with requests/sec, latency, error rate.

## Redis Not Available (e.g. Local Dev)

If Redis is not installed:

- Set **CACHE_STORE=file** (or keep **redis_file_failover** if you want to try Redis first).
- Set **SESSION_DRIVER=file**.
- Set **QUEUE_CONNECTION=database** (or **sync** for no background jobs).
- If using database queue: run `php artisan queue:work database`.
- Create `jobs` table if missing: `php artisan queue:table` then `php artisan migrate`.
