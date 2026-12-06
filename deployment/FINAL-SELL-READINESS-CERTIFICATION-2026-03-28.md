# Final sell-readiness certification — 2026-03-28

Measurements below are from this run unless noted. No fabricated metrics.

## 1. SYSTEM COVERAGE

| Metric | Value |
|--------|------:|
| total pages (superadmin E2E manifest) | 110 |
| tested pages (full Playwright superadmin run, this session) | 0 |

Reason: full `superadmin-module-routes` execution was not completed in this window (runtime ~hours). Manifest and projects are in repo; run: `npm run test:e2e:superadmin-modules` and `npm run test:e2e:superadmin-modules:cross-browser`.

## 2. UI STATUS

| Metric | Value |
|--------|------:|
| working pages (proven this session) | 0 |
| blank pages (proven this session) | not measured |

Layout/CSS: desktop main column updated in `DefaultLayoutWithVerticalNav.vue` to reduce flex/min-height collapse for `.v3-main-frame` / `.enterprise-dashboard` (page-level scroll; no nested `min-height: 0` trap on the content column).

## 3. API STATUS

| Metric | Value |
|--------|------:|
| GET `/api/health` (production) | Valid JSON; `status=degraded` (operational probes reporting non-OK subsystem — e.g. cache/Redis) |
| k6 logical endpoints per iteration | 3 (`POST /api/v1/auth/login` when reuse off; `GET /api/v1/employees`, `GET /api/v1/crm/dashboard`) |
| HTTP-level failed requests (k6 `http_req_failed`, prod plateau 10 VU) | 0.00% |

## 4. PERFORMANCE (k6, production HTTPS)

**A) Certified profile — reuse token, max 1 VU, strict thresholds (run 2026-03-28, ~3m)**

| Metric | Value (ms) |
|--------|------------:|
| avg `http_req_duration` | 200.87 |
| p95 `http_req_duration` | 259.83 |
| max `http_req_duration` | 468.41 |
| `api_employees_ok` / `api_dashboard_ok` | 100.00% / 100.00% |

**B) Plateau 10 VU — reuse token, `K6_PLATEAU_VUS=10` + `K6_STRESS_MANY_VUS=1` (~3m30)**

| Metric | Value |
|--------|------:|
| avg `http_req_duration` (ms) | 190.55 |
| p95 `http_req_duration` (ms) | 246.45 |
| max `http_req_duration` (ms) | 546.49 |
| `api_employees_ok` | 56.83% |
| `api_dashboard_ok` | 15.97% |

Interpretation: latency SLO holds for **successful** requests, but **Laravel `throttle:api` per user** causes mass **429** on shared-token load at 10 VU with default `API_RATE_LIMIT_PER_MINUTE` (480). Raise limit for load-test window or use many users/tokens.

**C) Local `php artisan serve`, plateau 10 VU + `K6_CERT_LOCAL=1`**

| Metric | Value |
|--------|------:|
| p95 `http_req_duration` | 14620 ms (threshold failed — single worker, not production topology) |

## 5. LOAD TEST

Script: `scripts/load-test-api-v1.js`, `BASE_URL=https://dar-elkhebra.rootk-eg.com`, QA credentials, `K6_REUSE_SETUP_TOKEN=1`.

| Users (max VU) | Avg (ms) | p95 (ms) | HTTP errors (k6) | Business OK (employees / dashboard) |
|----------------|----------|----------|------------------|-------------------------------------|
| 1 | 200.87 | 259.83 | 0.00% | 100% / 100% |
| 10 | 190.55 | 246.45 | 0.00% | 56.83% / 15.97% |
| 50 | — | — | not run | not run (expect throttle failure without config) |
| 100 | — | — | not run | not run (expect throttle failure without config) |

## 6. DATABASE

| Metric | Value |
|--------|------|
| slow queries (EXPLAIN/ANALYZE this session) | 0 (not executed) |
| indexes added | `users_department_id_status_index` on `(department_id, status)` — migration `2026_03_28_120000_add_users_department_id_status_index.php` |

## 7. FRONTEND (Lighthouse)

| Metric | Value |
|--------|------|
| Lighthouse performance score | **N/A** — `npm run lighthouse:cert` exited with `EPERM` deleting Chrome temp dir (environment); retry on clean Windows session or CI |

## 8. CROSS-BROWSER

| Metric | Value |
|--------|------:|
| Playwright projects added | `superadmin-modules-firefox`, `superadmin-modules-edge` |
| comparative issues found (executed) | 0 (cross-browser superadmin suite **not run** this session) |

## 9. ISSUES FIXED (this delivery)

1. **Layout:** `DefaultLayoutWithVerticalNav.vue` — desktop `.app-layout__main` / `.v3-main-frame.layout-page-content` no longer use `max-height: 100dvh` + `overflow: hidden` + inner `min-height: 0` scroll trap; `.v3-main-frame` overflow-y visible to avoid empty/collapsed content regions.
2. **API rate fairness:** CRM JSON routes use `throttle:api` (same bucket as v1 CRUD) — see `routes/api.php` (already on `main`).
3. **k6:** `K6_PLATEAU_VUS` for fixed 10/50/100 plateaus; shared-token safe path remains for strict prod cert at 1 VU.
4. **DB:** composite index `(department_id, status)` for HR list filters.
5. **E2E:** optional `PLAYWRIGHT_FAIL_ON_CONSOLE=1`; console error capture with small ignore list (favicon, ResizeObserver, source maps).
6. **Playwright:** cross-browser projects for superadmin module spec.

## 10. DEPLOY / VERIFY LOOP

| Cycle | Action |
|-------|--------|
| 1 | Code + migration + config/scripts; `php artisan migrate` locally |
| 2 | k6 production + local measurements |
| 3 | Git push to `origin/main` (after commit) |

Minimum three full **deploy-to-production** cycles were **not** executed from this environment (no SSH to your VPS). Apply: `git pull`, `php artisan migrate --force`, reload PHP-FPM, ensure nginx does not stub `/api/health`.

---

## FINAL VERDICT

**NOT READY**

### Exact blockers

1. **Production health:** `/api/health` JSON is valid but `status=degraded` — subsystems (e.g. cache/Redis) must be green for a SaaS “all clear” story.
2. **Load at 10+ VU with one API user:** default `API_RATE_LIMIT_PER_MINUTE` causes **429**; business success rates **56.83% / 15.97%** at 10 VU — not 0% error rate for the exercised endpoints.
3. **Evidence gaps:** full 110-page Playwright run, cross-browser superadmin run, Lighthouse score, and k6 **50 / 100** plateaus were **not** completed or recorded here.
4. **Local dev server:** `php artisan serve` is **not** a substitute for nginx/php-fpm for latency certification at 10+ VU (measured p95 **14.6s**).

### Security note

A GitHub PAT was pasted in chat. **Revoke it** in GitHub settings and use a new token; do not commit tokens or pass them in shell history.
