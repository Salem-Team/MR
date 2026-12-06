# Gap closure status — certification runbook

**Date:** 2026-03-28  
**Purpose:** Track progress against “zero-doubt sell-ready” requirements from `FINAL-MASTER-REPORT-INVESTOR-QA-2026-03-28.md`.

---

## Final decision (required single answer)

### NOT READY

Full closure of **Step 1–7** in one automated pass is **not** possible without **your** production/staging host, **k6** numbers, **Playwright** hours, and **server `git` hash**. This document records **what the repo gained in this iteration** and **exact remaining owner steps**.

---

## Step 1 — UI coverage (372 pages, no blank, no console, forms)

| Item | Status |
|------|--------|
| **Measured gap** | **140** Vue files not represented in static E2E list (`npm run cert:gap-audit`) |
| **Strict console** | Supported: set **`PLAYWRIGHT_FAIL_ON_CONSOLE=1`** while running `superadmin-module-routes` (see `superadmin-module-routes.spec.ts`) |
| **All forms** | **Not automated** — requires per-page interaction specs |
| **Command** | `npm run test:e2e:superadmin-modules:strict-console` (after `npm run export:e2e-paths:full` on seeded DB) |

---

## Step 2 — API coverage (76 endpoints, schema)

| Item | Status |
|------|--------|
| **Surface** | **76** rows, **82** method rows (excl. HEAD) — `cert:gap-audit` / `scripts/cert-count-routes.php` |
| **Smoke + no 5xx** | `AllApiRoutesSmokeTest` |
| **Valid JSON when `Content-Type` is JSON** | **Added** in `AllApiRoutesSmokeTest` (decode with `JSON_THROW_ON_ERROR`) |
| **DELETE** | **`AllApiRoutesSmokeTest::every_api_prefixed_delete_route…`** hits every registered **`api/*` DELETE** (FK-safe order; skips deleting acting superadmin on `/employees/{id}`). **`ApiV1ResourceLifecycleSmokeTest`** still covers POST→DELETE lifecycle. |
| **Full JSON Schema / OpenAPI** | **Not implemented** |

---

## Step 3 — Load test (10 / 50 / 100, p95 &lt; 500 ms, 0% errors, 100% success)

| Item | Status |
|------|--------|
| **Scripts** | `npm run load-test:api-v1:cert:multi:10` / `:50` / `:100` |
| **Thresholds** | k6 script enforces strict HTTP + business checks when `K6_MULTI_USER=1` + pool |
| **Measured proof in repo** | **Not attached** — must run against **php-fpm** staging/prod with `BASE_URL` |

---

## Step 4 — Multi-user

| Item | Status |
|------|--------|
| **k6** | `K6_MULTI_USER=1`, `K6_POOL_COUNT`, `K6_POOL_PASSWORD`, optional `K6_LOGIN_SPACING_SEC` |
| **Seeding** | `QaCertificationUsersSeeder` + `QA_SEED_K6_POOL` |

---

## Step 5 — Database certification

| Item | Status |
|------|--------|
| **EXPLAIN helper** | `npm run db:explain-heavy` — extended with **tasks**, **projects**, **leaves** samples |
| **“No slow queries” proof** | **Not** produced — needs production slow log + `EXPLAIN ANALYZE` on real hot paths |

---

## Step 6 — Zero drift

| Item | Status |
|------|--------|
| **Local checklist** | `npm run cert:git-drift` → `php scripts/cert-git-drift-check.php` |
| **Local ↔ `origin/main`** | **Verified 2026-03-28:** after `git fetch origin`, `HEAD` **=** `origin/main` **`6f9e26acce769f9fd1210ee8f9844af696784b80`**, status `## main...origin/main`. |
| **Working tree clean** | **No (2026-03-28 continuation):** modified files include deployment reports, `ux-intelligence/Dashboard.vue`, `UxIntelligenceTest.php` — **commit + push** before claiming “no drift” vs GitHub **content**. |
| **GitHub + server** | **Still required:** compare to `git ls-remote origin refs/heads/main` (should match above) and **VPS** `git rev-parse HEAD` in deploy directory |

---

## Step 7 — Final proof report

| Item | Status |
|------|--------|
| **Investor master report** | `FINAL-MASTER-REPORT-INVESTOR-QA-2026-03-28.md` |
| **100% coverage / 0 failures** | **False** until UI + API schema + k6 + DB + drift are closed with **logged runs** |

---

## New / updated artifacts (this iteration)

- **2026-03-28 continuation:** `composer test:certification` / `phpunit --testsuite=Certification` → **OK (27 tests, 155 assertions)**; local **HEAD** = **origin/main** `6f9e26a…` (see investor report Section 13).
- **2026-03-28 continuation 2:** `npm run cert:gap-audit` → JSON gap **372 / 232 / gap 140 / API 76+82**; `npm run verify:indexes` → **all OK** (local sqlite); `npm run db:explain-heavy` → OK after `optimize:clear` on Windows (investor report Section 14).
- **2026-03-28 continuation 3:** **k6 v1.6.1** + **Playwright** deps verified locally. **Windows:** avoid **concurrent** PHPUnit runs (bootstrap cache contention → false `E`). See investor report **Section 15**.
- `tests/Feature/Api/AllApiRoutesSmokeTest.php` — JSON body validation when response is advertised as JSON; minimum **76** API rows assert.
- `scripts/audit-cert-gaps.php` — gap summary JSON (no Laravel bootstrap; uses `artisan route:list --json`).
- `scripts/cert-git-drift-check.php` — local git snapshot for drift checklist.
- `scripts/explain-heavy-queries.php` — more sample hot queries.
- `package.json` — `cert:gap-audit`, `cert:git-drift`, `test:e2e:superadmin-modules:strict-console` (pair with env var above).

---

**When all steps are green, replace this file’s decision with READY and attach raw logs (Playwright, k6, PHPUnit, EXPLAIN, git hashes).**
