# Final master report — CTO / QA / certification (consolidated)

**Product:** Dar El Khebra CRM  
**Repository:** `Salem-Team/dar-elkhebra`  
**Report date:** 2026-03-28  
**Audience:** investment decision, selling the system, technical certification  

**Sources merged (no omission):**  
`FINAL-MASTER-REPORT-INVESTOR-QA-2026-03-28.md` (canonical metrics + Sections 13–16 continuations), `FINAL-MASTER-AUDIT-REPORT-2026-03-28.md` (historical; **superseded path count** where it says **110** — current manifest is **232**), `GAP-CLOSURE-STATUS-2026-03-28.md`, `CERTIFICATION-CONVERSATION-REPORT-2026-03.md`, `SELL-READY-PROOF-ATTEMPT-2026-03-28.md` (where referenced), sell-readiness / production k6 snapshots cited in investor report, and **verified continuation runs** (PHPUnit Certification **27** tests, `cert:gap-audit`, `verify:indexes`, `explain-heavy-queries`, toolchain checks).

**Rule:** Conflicting runs (e.g. local k6 **100% failed** vs prod **0% HTTP** but partial business checks; local **4/4** vs prod **2/2** `qa-cert`) are **all retained** — that is the honest technical truth.

---

## One-line executive answer

**Ready to sell as zero-doubt, fully certified enterprise SaaS?** **No.**  
**Sellable with confidence under honest scope?** **Yes — as MVP / early production** with documented limits, support, and a hardening roadmap.

---

# SECTION 1: SYSTEM OVERVIEW

### Architecture

- **Backend:** Laravel — session web + **Inertia** for the authenticated app; JSON API under `api/*` with Sanctum and RBAC (`can:` middleware, policies).
- **Frontend:** **Vue 3**, Vite, Inertia.js, Vuetify; lazy resolution in `resources/js/main.js` (explicit imports for critical HR routes + `import.meta.glob` fallback).
- **Operations:** nginx samples in `deployment/` (including health routing guidance), GitHub Actions deploy, k6 scripts (`scripts/load-test-api-v1.js`, `deployment/k6/*`), Playwright E2E, optional Lighthouse (`scripts/lighthouse-cert.mjs`).

### System size (measured in repo)

| Metric | Value | How measured |
|--------|------:|--------------|
| Total Laravel route rows | **733** | `php artisan route:list --json` |
| API rows (`api/*`) | **76** | Same + `scripts/cert-count-routes.php` / `npm run cert:gap-audit` |
| API method rows (HEAD excluded in counter) | **82** | Laravel emits `GET\|HEAD` on one row |
| Vue page files | **372** | `resources/js/Pages/**/*.vue` |
| Playwright static superadmin paths (current manifest) | **232** | `tests/e2e/data/superadmin-module-paths.json` |
| **UI gap (Vue files − static E2E paths)** | **140** | `npm run cert:gap-audit` |
| Parameterized E2E paths | **1** | `superadmin-parameterized-paths.json` — needs re-export from seeded DB (`export:e2e-paths:full`) |

### Modules (top-level under `Pages/`)

Assets, Auth, Branches, Clients, Custodies, errors, Finance, HR, Inventory, KPIs, LandingContacts, LandingTrust, Notifications, **pages** (large subtree), QR, Reports, SiteContactInfos, SiteServices, Tickets, Transport, **ux-intelligence**, Warehouses, Work.

### Tech stack

PHP 8.x, Laravel 12, MySQL/MariaDB (typical prod), Redis optional (health may show **degraded** if cache/redis misconfigured), Node/Vite, PHPUnit, Playwright, k6, observability config for slow queries.

---

# SECTION 2: PROBLEMS IDENTIFIED (HISTORICAL)

| # | Area | What was found |
|---|------|----------------|
| 1 | **Performance (local k6)** | k6 vs `php artisan serve` + 10 VU: **`http_req_failed` ~100%**, login timeouts — **invalid** as production benchmark. |
| 2 | **Performance (local p95 class)** | Very high p95 on single-worker serve (multi-second to **~14.6 s** class in documented threads) — **not** php-fpm topology. |
| 3 | **Performance (production k6)** | **1 VU**, reused token: **avg ~200.9 ms**, **p95 ~259.8 ms**, **HTTP 0%** — strong. **10 VU**, **shared** token: **HTTP 0%** but **`api_employees_ok` ~56.83%**, **`api_dashboard_ok` ~15.97%** — **429 / throttling** + shared identity — **not** 100% business success. |
| 4 | **Load depth** | **50 / 100 VU** **not** certified to required SLOs with archived evidence. |
| 5 | **API / health** | `GET /api/health` can be **valid JSON** but **`status: degraded`** (subsystems). **Nginx risk:** static `location = /api/health` returning **200** without Laravel — **false positive**; must **proxy** to PHP (see `deployment/nginx-dar-elkhebra-production.conf`). |
| 6 | **RBAC / permissions** | Full **route × role** matrix **not** proven. **`qa-cert` on prod URL (snapshot):** **2 pass / 2 fail**. **Local (conversation):** **4/4** after fixes — **environment-dependent**; **both** kept. |
| 7 | **Layout** | Empty **`main`** in E2E (flex / scroll / min-height). |
| 8 | **Build / assets** | Risk of Vite **5173** on login when build expected; guarded in `AllWebEndpointsTest`. |
| 9 | **Windows / PHPUnit** | `bootstrap/cache\services.php` **Access denied** → **`ApiEndpointsTest`** **11/1**, **`AllWebEndpointsTest`** **4/1** in snapshots — **environment**, not domain logic. |
| 10 | **Concurrent PHPUnit (Windows)** | Two PHPUnit processes → cache rename contention → spurious **`E`** in extended API batch (continuation session). |
| 11 | **Git / drift** | Periodically **local ≠ GitHub**; **GitHub ↔ production** hash **rarely** archived; post-session **doc commits** required **`git push`**; Section 16 uses **commands** instead of stale inline hashes. |
| 12 | **UI coverage** | **372** Vue files vs **232** static paths; **no** full form / dropdown / submit certification. |
| 13 | **API depth** | Smoke + JSON rules + **all registered `api/*` DELETE** in PHPUnit — **no** full OpenAPI / per-status contract for every verb. |
| 14 | **Database** | Production **slow query / EXPLAIN ANALYZE** certification **not** attached. |
| 15 | **Cross-browser** | Firefox/Edge projects exist; **no** archived full tri-browser pass for all modules. |
| 16 | **Lighthouse** | Not proven on Windows certification path; script exists. |
| 17 | **Server telemetry** | CPU/RAM under load **not** captured. |
| 18 | **Security process** | Historical **PAT pasted in chat** — **must be revoked**; QA accounts on prod need policy. |

---

# SECTION 3: FIXES APPLIED

| Category | Fix / artifact |
|----------|----------------|
| **RBAC / throttle (load-test only)** | `LOAD_TEST_RELAX_API_LOGIN`, `config/app.php`, API `AuthController`, `routes/api.php` — **non-production** intent. |
| **Nginx / health** | Documented: proxy `/api/health` to Laravel; no static fake 200. |
| **Playwright QA** | `qa-certification.spec.ts`: timeouts, `PLAYWRIGHT_QA_LIGHT`, `waitForMainContent`, `mainFrame()`, HR CRUD waits, staff/permission copy. |
| **Playwright superadmin sweep** | `superadmin-module-routes.spec.ts`, parameterized spec, `page-ready.ts`, `superadmin-login.ts`. |
| **Strict console** | `npm run test:e2e:superadmin-modules:strict-console` → `scripts/playwright-superadmin-strict.mjs` (`PLAYWRIGHT_FAIL_ON_CONSOLE=1`). |
| **Layout** | `DefaultLayoutWithVerticalNav.vue` main column / scroll. |
| **Inertia** | `main.js` explicit lazy map for HR Departments/Employees Create·Edit·Show. |
| **HR UI** | Split layout, shift/payroll blocks, `_responsive-pages.scss`. |
| **k6** | `load-test-api-v1.js`: `K6_MULTI_USER`, pools, `K6_LOGIN_SPACING_SEC`, plateaus, strict thresholds when multi-user. |
| **DB** | `users_department_id_status_index` and other migrations; `verify-performance-indexes.php`. |
| **Observability** | `config/observability.php`, `AppServiceProvider`, `.env.example`. |
| **QA users** | `QaCertificationUsersSeeder`, k6 pool env flags. |
| **PHPUnit Certification** | `phpunit.xml` → `Certification`; `composer test:certification` / `npm run test:php:certification`. |
| **API smoke + JSON** | `AllApiRoutesSmokeTest`: no 5xx class, **≥ 76** `api/*` rows, valid JSON when `Content-Type` advertises JSON. |
| **API DELETE** | Second test: all registered **`api/*` DELETE** routes, FK-safe order; skips self-delete on `employees/{id}`. |
| **API lifecycle** | `ApiV1ResourceLifecycleSmokeTest` (POST→DELETE on v1 resources). |
| **Tooling** | `cert:gap-audit`, `cert:git-drift`, `cert-count-routes.php`, `explain-heavy-queries.php` (tasks/projects/leaves samples). |
| **Docs** | Investor master report + continuations (Sections 13–16), GAP closure, this CTO consolidated report. |

---

# SECTION 4: CURRENT SYSTEM METRICS

*Where runs conflict, **both** are listed.*

## Performance (documented k6, production HTTPS)

| Profile | Avg (ms) | p95 (ms) | HTTP error rate | Business success |
|---------|----------|----------|-----------------|------------------|
| 1 VU, reuse token | **200.87** | **259.83** | **0%** | OK (pattern tested) |
| 10 VU, shared token | **190.55** | **246.45** | **0%** | **Partial** (employees **56.83%**, dashboard **15.97%** OK) |

## Performance (local `artisan serve`, documented)

| Metric | Value |
|--------|--------|
| `http_req_failed` | **~100%** |
| Login | timeouts / not comparable to prod |

## Load test — certification matrix

| Max VU | Avg | p95 | HTTP errors | 100% business OK | Evidence |
|--------|-----|-----|-------------|------------------|----------|
| **1** | 200.87 | 259.83 | 0% | Yes (as measured) | Prod (attached in investor doc) |
| **10** | 190.55 | 246.45 | 0% | **No** (shared token) | Prod |
| **50** | — | — | — | — | **Not attached** |
| **100** | — | — | — | — | **Not attached** |

**Scripts:** `npm run load-test:api-v1:cert:multi:10` / `:50` / `:100` with `BASE_URL` + pool seeding.

## UI (Playwright)

| Metric | Value |
|--------|------:|
| Vue pages | **372** |
| Static paths in manifest | **232** |
| Gap | **140** |
| `qa-cert` prod snapshot | **2 pass / 2 fail** |
| `qa-cert` local (conversation) | **4 / 4** (conditional) |
| Full 232-path strict-console green log | **Not attached** in master evidence |

## API (PHPUnit)

| Run | Result | Failures |
|-----|--------|----------|
| `ApiEndpointsTest` (Windows snapshot) | 11 / **1** | `bootstrap/cache` Access denied |
| `AllWebEndpointsTest` (Windows snapshot) | 4 / **1** | Same |
| `AllApiRoutesSmokeTest` (GET/PUT/PATCH + all `api/*` DELETE) | **OK** (local) | **0** in that run |
| **`Certification` testsuite** (documented re-run) | **OK (27 tests, 155 assertions)** | **0** |
| Full OpenAPI per endpoint | — | **Not implemented** |

## Database

| Metric | Value |
|--------|--------|
| Production slow-query proof | **None attached** |
| Sample EXPLAIN script | `npm run db:explain-heavy` — extended samples; **SQLite QUERY PLAN** on dev when DB up; **not** prod **EXPLAIN ANALYZE** |
| `verify-performance-indexes` (local SQLite session) | **All listed indexes OK** |
| `verify-performance-indexes` on prod | **Not attached** |

## Server / Lighthouse

| Item | Value |
|------|--------|
| CPU/RAM under load | **N/A** |
| Lighthouse performance / a11y | **N/A** (not proven in snapshot path) |

---

# SECTION 5: LOCAL VS PRODUCTION

| Dimension | Result | Explanation |
|-----------|--------|-------------|
| **Code: local ↔ GitHub** | **Verify each release** | Use `git fetch origin`, `git rev-parse HEAD`, `git rev-parse origin/main`, `git status -sb` — see investor report **Section 16.A** (no stale inline hash). |
| **Code: GitHub ↔ server** | **Unproven in audits** | Run on VPS: `git rev-parse HEAD` in deploy dir; must match release tag. |
| **Data** | **Mismatch expected** | Prod vs local content differs; schema via migrations. |
| **Behavior** | **Mismatch** | `.env`, throttles, Redis, **php-fpm vs `artisan serve`** explain divergent k6. |

**Overall:** **Strict triple parity (local = GitHub = production)** — **not proven** in archived evidence.

---

# SECTION 6: CROSS-BROWSER STATUS

| Browser | Playwright project | Full certification pass attached? |
|---------|-------------------|-----------------------------------|
| Chrome | Default / `superadmin-modules` | **No** |
| Firefox | `superadmin-modules-firefox` | **No** |
| Edge | `superadmin-modules-edge` | **No** |

**Issues:** No single archived run proving **identical** UI across browsers for all critical flows.

---

# SECTION 7: REMAINING RISKS

1. **140-file UI gap**; no automated “all forms / dropdowns / submits.”  
2. **API** — no full **schema** / OpenAPI; smoke ≠ contract for every status code.  
3. **50/100 VU** + **100% business success** unproven with **multi-user** pool on php-fpm.  
4. **Shared-token k6** — HTTP OK while business checks fail (429).  
5. **`/api/health` degraded** until infra correct.  
6. **Windows PHPUnit** flakiness on `bootstrap/cache`.  
7. **Production commit** may differ from `main` if deploy discipline slips.  
8. **Secrets / QA users** governance.  
9. **Shared VPS** blast radius.

---

# SECTION 8: SYSTEM STRENGTHS

- **Modular monolith** spanning HR, Finance, Work, CRM — coherent for SME / mid-market.  
- **Heavy engineering investment:** Certification PHPUnit suite, API surface + JSON + DELETE sweep, Playwright manifests, k6 multi-user tooling, nginx guidance, index + EXPLAIN helpers, gap audit script (`npm run cert:gap-audit`).  
- **Production latency** can be **excellent** at **low** concurrency when not throttled (1 VU numbers).  
- **Explicit Inertia map** reduces HR white-screen class defects.  
- **Honest documentation** — failures and contradictions preserved for diligence.

---

# SECTION 9: FINAL TECHNICAL SCORE (0–10)

| Pillar | Score | Comment |
|--------|------:|---------|
| Architecture | **7.5** | Mature Laravel/Inertia split. |
| Performance | **5.5** | Strong 1 VU; 10 VU business degradation; local k6 failed. |
| Stability | **6.0** | Good tests; env and prod/local variance. |
| Scalability | **5.0** | Throttles + unproven high VU. |
| Readiness (enterprise “full product” sell) | **4.5** | Strong MVP; not zero-doubt certified. |

**Composite (strict investor bar): ~5.7 / 10** — higher for **scoped MVP** with roadmap.

---

# SECTION 10: FINAL DECISION

## ❌ NOT READY

### Exact blockers (full “unlimited product” claim)

1. UI: **not 100%** of **372** pages + deep interactions; **140**-file gap vs static E2E list.  
2. API: **no** full **schema** matrix; smoke + DELETE sweep **≠** contract for every status on every verb.  
3. Load: **50/100 VU** + **p95 &lt; 500 ms** + **0% errors** + **100% business** — **not** attached.  
4. **10 VU prod** showed **failed** business checks with shared identity.  
5. DB: **no** production slow-query / **EXPLAIN ANALYZE** certification.  
6. Server: **no** CPU/RAM under load proof.  
7. Lighthouse: **unproven**.  
8. Cross-browser: **unproven** full pass.  
9. **GitHub ↔ production** hash **unproven** in audit trail (local↔GitHub must be re-verified per release — Section 16).  
10. Ops: **`/api/health` green** + **nginx** correctness must be **demonstrated**, not assumed.

---

# SECTION 11: BUSINESS RECOMMENDATION

| Question | Answer |
|----------|--------|
| Sell **now**? | **Yes only** with **transparent** limits, SLA, and support plan. |
| **MVP vs full product?** | Position as **MVP / early production**. |
| **Risk** | **Medium–high** if buyer expects full cert evidence; **medium** with a **90-day** hardening plan. |

---

# SECTION 12: ROADMAP TO 100% READY

1. **Three hashes:** developer machine, `origin/main`, production — **must align** on release tag (`git rev-parse` everywhere).  
2. **`/api/health` healthy**; nginx **proxies** health to Laravel (no static stub).  
3. **CI (Linux):** PHPUnit, Playwright, k6 as **gates** with archived artifacts.  
4. **k6:** `K6_MULTI_USER=1`, pool seed, **10 / 50 / 100** on **php-fpm** staging; save summary JSON.  
5. **Playwright:** `npm run export:e2e-paths:full`, run `superadmin-modules` + **strict console**; close **140** gap.  
6. **API:** OpenAPI or contract tests for expected statuses.  
7. **DB:** slow log + **EXPLAIN ANALYZE** on hot paths; `npm run verify:indexes` on **prod** DB.  
8. **Lighthouse** in CI (Linux).  
9. **Cross-browser** smoke on critical paths.  
10. **Sign-off** with raw logs; set `GAP-CLOSURE-STATUS` to **READY** only when true.

**Commands (quick reference)**

```bash
npm run cert:gap-audit
npm run cert:git-drift
composer test:certification
php vendor/bin/phpunit --testsuite=Certification
npm run verify:indexes
npm run db:explain-heavy
# k6 (set BASE_URL, seed pool):
npm run load-test:api-v1:cert:multi:10
```

---

## Appendix — Canonical files

| File | Role |
|------|------|
| `deployment/FINAL-MASTER-REPORT-INVESTOR-QA-2026-03-28.md` | Detailed investor master + Sections 13–16 continuations |
| `deployment/GAP-CLOSURE-STATUS-2026-03-28.md` | Runbook + gap tracker |
| `deployment/nginx-dar-elkhebra-production.conf` | Health routing |
| `tests/Feature/Api/AllApiRoutesSmokeTest.php` | API smoke + JSON + all `api/*` DELETE |
| `tests/e2e/superadmin-module-routes.spec.ts` | 232-path sweep |
| `scripts/load-test-api-v1.js` | k6 |
| `scripts/audit-cert-gaps.php` | 372 vs 232 gap |
| `phpunit.xml` | `Certification` testsuite |

---

*This document is the CTO-facing **consolidated** mirror of the investor master report: same final truth, reorganized to match the requested section outline.*
