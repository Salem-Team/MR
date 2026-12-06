# Final master report — investor, sales, and technical certification

**Product:** Dar El Khebra CRM  
**Repository:** `Salem-Team/dar-elkhebra` (Laravel + Vue/Inertia)  
**Report date:** 2026-03-28  
**Audience:** investment diligence, buyer technical review, internal certification  

**Canonical use:** This file is the **single consolidated FINAL MASTER REPORT** (Sections 1–12 below). It subsumes parallel audit snapshots in `deployment/`; if other markdown files disagree, **reconcile using measured tables here** and `git` history.

**Purpose:** One **data-driven** document that answers: *“Is this system ready to sell with confidence?”* It merges **all** prior audits, **failed** as well as **passed** runs, and **does not hide** contradictions between environments.

**Source merges:** `FINAL-MASTER-AUDIT-REPORT-2026-03-28.md`, `ZERO-DOUBT-FINAL-CERTIFICATION-2026-03-28.md`, `FULL-PRODUCTION-CERTIFICATION-SNAPSHOT-2026-03-28.md`, `CERTIFICATION-CONVERSATION-REPORT-2026-03.md`, plus **gap-closure iteration** (`GAP-CLOSURE-STATUS-2026-03-28.md`).

**Operational runbook:** `deployment/GAP-CLOSURE-STATUS-2026-03-28.md` (commands to close remaining gaps).  
**Latest proof attempt log:** `deployment/SELL-READY-PROOF-ATTEMPT-2026-03-28.md`.

---

## One-line executive answer

**Ready to sell as a zero-doubt, fully certified enterprise SaaS?** **No.**  
**Sellable today with honest scope?** **Yes — as MVP / early production** with documented limitations and a hardening roadmap.

---

# SECTION 1 — System overview

### Architecture

- **Backend:** Laravel — web (session) + Inertia for the authenticated app; JSON API under `api/*` with Sanctum and RBAC (policies, `can:` middleware).
- **Frontend:** Vue 3, Vite, Inertia.js, Vuetify; lazy resolution in `resources/js/main.js` (explicit imports for critical HR routes + `import.meta.glob` fallback).
- **Operations:** nginx samples in `deployment/`; GitHub Actions deploy; VPS scripts for Playwright; k6 for API and web CRM paths.

### System size (measured in repo)

| Metric | Value | How measured |
|--------|------:|--------------|
| Total Laravel route rows | **733** | `php artisan route:list --json` |
| API rows (`api/*` URI prefix) | **76** | Same JSON + `scripts/cert-count-routes.php` / `npm run cert:gap-audit` |
| API method rows (HEAD excluded in counters) | **82** | Laravel emits `GET\|HEAD` on one row |
| Vue page files (`resources/js/Pages/**/*.vue`) | **372** | Filesystem |
| Playwright static superadmin paths | **232** | `tests/e2e/data/superadmin-module-paths.json` |
| **Gap: Vue files minus static E2E paths** | **140** | `scripts/audit-cert-gaps.php` (`e2e_static_gap_vs_vue`) |
| Parameterized E2E paths | **1** | `superadmin-parameterized-paths.json` — insufficient; re-export from seeded DB |
| PHPUnit named GET list (web smoke) | **~100** | `AllWebEndpointsTest.php` |

### Modules (top-level under `Pages/`)

Assets, Auth, Branches, Clients, Custodies, errors, Finance, HR, Inventory, KPIs, LandingContacts, LandingTrust, Notifications, **pages** (large demo/template subtree), QR, Reports, SiteContactInfos, SiteServices, Tickets, Transport, ux-intelligence, Warehouses, Work.

### Tech stack

PHP 8.x, Laravel, MySQL/MariaDB (typical), Redis optional, Node/Vite, PHPUnit, Playwright, k6, Lighthouse script (`scripts/lighthouse-cert.mjs`), observability config for slow queries.

---

# SECTION 2 — Problems identified (historical — complete list)

| # | Area | What was found |
|---|------|----------------|
| 1 | **Performance (local k6)** | `php artisan serve` + 10 VU: **`http_req_failed` 100%**, login timeouts, k6 exit **99**; max duration ~**60 s** (timeouts). **Not valid** as production benchmark. |
| 2 | **Performance (local p95 class)** | Cert/local modes reported **very high p95** — **multi-second to ~4 s+ and up to ~14.6 s class** on single-threaded `artisan serve` — **not** production topology. |
| 3 | **Performance (production k6)** | **1 VU**, reused token: **avg ~200.9 ms**, **p95 ~259.8 ms**, **HTTP errors 0%** — strong. **10 VU**, **shared** token: **HTTP 0%** but **`api_employees_ok` 56.83%**, **`api_dashboard_ok` 15.97%** — **429 throttling** / identity sharing, **not** “100% business success.” |
| 4 | **Load depth** | **50 VU** and **100 VU** **not** certified to required SLOs in attached evidence. |
| 5 | **API / health (“invalid” for a green SLA)** | **`GET /api/health`:** response can be **valid JSON** yet **`status: degraded`** (subsystems e.g. cache/Redis) — **inconsistent with a “fully healthy” sell story.** **Nginx misconfig:** a **static** `location = /api/health` returns **200** without Laravel — **false positive**; production sample in `deployment/nginx-dar-elkhebra-production.conf` requires **proxy to PHP**. |
| 6 | **RBAC / permissions (“broken” vs proof gap)** | Audits reported **permission mismatch** in E2E (wrong page/empty UI for some roles). That is **not** the same as Laravel RBAC being **non-functional** for seeded superadmin — the gap is **lack of full route×role matrix proof**. **Prod `qa-cert` snapshot:** **2 pass / 2 fail**. **Local (conversation):** **4/4** after UI fixes — **both retained** (environment-dependent). |
| 7 | **Layout** | Blank or empty **main** in E2E (flex/scroll/min-height). |
| 8 | **Build / assets** | Risk of **Vite 5173** on login when build expected; PHPUnit guards in `AllWebEndpointsTest`. |
| 9 | **Windows tests** | **`bootstrap/cache` rename Access denied** → `ApiEndpointsTest` **11/1**, `AllWebEndpointsTest` **4/1** failures — **environment**, not business logic. |
| 10 | **Git / drift** | Periodically **local ≠ GitHub**; **GitHub ↔ production server** hash **rarely** recorded in audits. |
| 11 | **UI coverage** | **372** Vue files vs **232** automated static paths; **no** full **form/dropdown/submit** certification. |
| 12 | **API depth** | **76** rows; JSON validity when advertised; **all `api/*` DELETE** routes hit in a **separate** PHPUnit test (ordered); still **no** full OpenAPI/schema + per-status contract. |
| 13 | **Database** | **EXPLAIN ANALYZE** / “zero slow queries” **not** proven on **production**. |
| 14 | **Cross-browser** | Firefox/Edge projects exist; **no** attached full tri-browser certification. |
| 15 | **Lighthouse** | **Not** proven on Windows path; CLI may be absent. |
| 16 | **Server telemetry** | CPU/RAM under load **not** captured. |
| 17 | **Security process** | **PAT** pasted in chat (historical) — **revoke**; QA accounts on prod need policy. |

---

# SECTION 3 — Fixes applied (consolidated)

| Category | Fix / artifact |
|----------|----------------|
| **RBAC / throttle (load-test only)** | `LOAD_TEST_RELAX_API_LOGIN`, `config/app.php`, API `AuthController`, `routes/api.php` — **non-production only**. |
| **Nginx / health** | Documented: proxy `/api/health` to Laravel; **no** static fake. |
| **Playwright QA** | `qa-certification.spec.ts`: timeouts, `PLAYWRIGHT_QA_LIGHT`, `waitForMainContent`, `mainFrame()`, HR CRUD, staff/permission copy. |
| **Playwright superadmin sweep** | `superadmin-module-routes.spec.ts`, parameterized spec, `page-ready.ts`, `superadmin-login.ts`. |
| **Strict console (UI)** | `npm run test:e2e:superadmin-modules:strict-console` → `scripts/playwright-superadmin-strict.mjs` sets `PLAYWRIGHT_FAIL_ON_CONSOLE=1`. |
| **Layout** | `DefaultLayoutWithVerticalNav.vue` main column / scroll. |
| **Inertia** | `main.js` explicit lazy map for HR Departments/Employees Create·Edit·Show. |
| **HR UI** | Split layout, shift/payroll blocks, `_responsive-pages.scss`. |
| **k6** | `load-test-api-v1.js`: `K6_MULTI_USER`, pools, `K6_LOGIN_SPACING_SEC`, plateaus, strict thresholds when multi-user. |
| **DB index** | `users_department_id_status_index` migration (audit thread). |
| **Observability** | `config/observability.php`, `AppServiceProvider`, `.env.example`. |
| **QA users** | `QaCertificationUsersSeeder`, k6 pool flags. |
| **PHPUnit Certification suite** | `phpunit.xml` → `Certification`; `composer test:certification` / `npm run test:php:certification`. |
| **API smoke + JSON** | `AllApiRoutesSmokeTest`: **&lt; 500**, **≥ 76** `api/*` rows, **valid JSON** when `Content-Type` advertises JSON (`JSON_THROW_ON_ERROR`). |
| **API DELETE (all `api/*` DELETE routes)** | Second test on same class: **FK-ordered** deletes with bindings; **skips** deleting acting superadmin on `employees/{id}`. |
| **API DELETE lifecycle** | `ApiV1ResourceLifecycleSmokeTest` (POST+DELETE on v1 resources). |
| **Parameterized routes** | `qa:export-e2e-parameterized-paths` Artisan command. |
| **Route / gap tooling** | `scripts/cert-count-routes.php`, `scripts/audit-cert-gaps.php`, `scripts/cert-git-drift-check.php`. |
| **EXPLAIN samples** | `scripts/explain-heavy-queries.php` — users, invoices, journal lines, **tasks, projects, leaves**. |
| **Index verify** | `scripts/verify-performance-indexes.php`, `npm run verify:indexes`. |
| **Lighthouse** | `scripts/lighthouse-cert.mjs`. |
| **Docs** | Audit markdown set + this report + `GAP-CLOSURE-STATUS`. |

---

# SECTION 4 — Current system metrics (real numbers)

*Conflicting runs are both listed.*

### At a glance (matches investor checklist)

- **Performance (documented k6, production HTTPS):** **avg** ~**200.9 ms** (1 VU) / ~**190.6 ms** (10 VU shared token); **p95** ~**259.8 ms** / ~**246.5 ms**; **HTTP error rate** **0%** in those runs — **but** 10 VU **business** checks **not** 100% (throttling). **Local k6 vs `artisan serve`:** **error rate ~100%** (timeouts; invalid prod benchmark).
- **Load test:** **1 VU** and **10 VU** scenarios **measured** on prod (see table); **50 / 100 VU** — **not attached**; **success rate** = **100%** HTTP on attached prod rows, **not** 100% business OK at 10 VU shared token.
- **UI:** **232** paths in automation manifest vs **372** Vue files (**140** gap); **failures** = **2** of **4** `qa-cert` scenarios on prod URL (snapshot); **0** failures claimed for full **232**-path strict-console run — **not** logged in this report.
- **API:** **76** `api/*` route rows exercised via PHPUnit smoke (+ JSON rules + **all registered `api/*` DELETE**); **failures** = **0** in that local run; **Windows** snapshot suites **11+1** and **4+1** (cache FS, not API semantics).
- **Database:** **indexes** — e.g. `users_department_id_status_index` + `verify-performance-indexes` targets; **slow queries** on production — **not certified** (no “zero slow” proof attached).

## Performance (k6 — production HTTPS, documented)

| Profile | Avg (ms) | p95 (ms) | HTTP error rate | Business success |
|---------|----------|----------|-----------------|------------------|
| 1 VU, reuse token | **200.87** | **259.83** | **0%** | OK |
| 10 VU, shared token | **190.55** | **246.45** | **0%** | **Partial** (employees **56.83%**, dashboard **15.97%** OK) |

## Performance (k6 — local `artisan serve`, documented)

| Metric | Value |
|--------|--------|
| `http_req_failed` | **100%** |
| Login | **0%** success (timeouts) |

## Load test — certification matrix

| Max VU | Avg | p95 | HTTP errors | 100% business OK | Evidence |
|--------|-----|-----|-------------|------------------|----------|
| **1** | 200.87 | 259.83 | 0% | Yes (pattern tested) | Attached (prod) |
| **10** | 190.55 | 246.45 | 0% | **No** (shared token) | Attached (prod) |
| **50** | — | — | — | — | **Not attached** |
| **100** | — | — | — | — | **Not attached** |

**Scripts for 10/50/100 multi-user:** `npm run load-test:api-v1:cert:multi:10` (and `:50`, `:100`) with `BASE_URL` + pool seeding.

## UI (Playwright)

| Metric | Value |
|--------|------:|
| Vue pages | **372** |
| Static paths in automation manifest | **232** |
| **Coverage gap (files vs paths)** | **140** |
| `qa-cert` prod URL (snapshot) | **2 pass / 2 fail** |
| `qa-cert` local (conversation) | **4 / 4** (conditional) |
| Full superadmin module run to completion | **Not logged** in master evidence |
| Strict console run | **Available** (`test:e2e:superadmin-modules:strict-console`) — **not** proven green for all 232 paths in one attached log |

## API (PHPUnit)

| Run | Result | Failures |
|-----|--------|----------|
| `ApiEndpointsTest` (Windows snapshot) | 11 pass, **1 fail** | **bootstrap/cache** Access denied |
| `AllWebEndpointsTest` (Windows snapshot) | 4 pass, **1 fail** | Same |
| `AllApiRoutesSmokeTest` (both tests) | **OK**; includes **GET/POST/PUT/PATCH** sweep + **all registered `api/*` DELETE** | **0** (local PHPUnit run) |
| `composer test:certification` | **OK (26 tests, 140 assertions)** in documented ~10.5 min run | **0** (that run) |
| Full OpenAPI/schema per endpoint | — | **Not implemented** |
| DELETE | **Covered** in **separate** PHPUnit test on same class (ordered; skips self-delete employee) | **Not** every HTTP status asserted to a single expected code |

## Database

| Metric | Value |
|--------|--------|
| Production slow-query proof | **None attached** |
| Sample EXPLAIN script | Extended (`tasks`, `projects`, `leaves`) |
| Documented user index | `users_department_id_status_index` |
| `verify-performance-indexes` on prod | **Not attached** |

## Server / Lighthouse

| Item | Value |
|------|--------|
| CPU/RAM under load | **N/A** |
| Lighthouse performance / a11y | **N/A** (not proven in snapshot path) |

---

# SECTION 5 — Local vs production

| Dimension | Match? | Notes |
|-----------|--------|--------|
| **Code: dev ↔ GitHub** | **Yes when clean push** | Use **`git rev-parse HEAD`** vs **`git ls-remote origin refs/heads/main`**. |
| **Code: GitHub ↔ server** | **Unknown** | VPS **`git rev-parse HEAD`** not in audit record — **drift risk**. |
| **Data** | **Mismatch** | Content differs; schema via migrations. |
| **Behavior** | **Mismatch** | `.env`, throttles, Redis, php-fpm vs `artisan serve` explain divergent k6. |

**Verdict:** **Partial match** only (local/GitHub when maintained); **not** three-way zero drift.

---

# SECTION 6 — Cross-browser status

| Browser | Playwright project | Full certification pass attached? |
|---------|-------------------|-----------------------------------|
| Chrome | Default / `superadmin-modules` | **No** (partial evidence only) |
| Firefox | `firefox`, `superadmin-modules-firefox` | **No** |
| Edge | `msedge`, `superadmin-modules-edge` | **No** |
| WebKit | Config present | **No** |

**Issues:** No single archived run proving **identical** layout/colors across browsers for all critical flows.

---

# SECTION 7 — Remaining risks

1. **140-file UI gap** vs static E2E list; **no** automated “all forms work.”  
2. **API** lacks per-endpoint **OpenAPI/schema** and strict expected status per route (smoke remains **&lt; 500** + JSON rules).  
3. **50/100 VU** and **100% business success** unproven with **multi-user** pool on php-fpm.  
4. **Shared-token k6** can hide operational failure (HTTP OK, business checks fail).  
5. **`/api/health` degraded** until infra green.  
6. **Windows PHPUnit** flakiness on cache files.  
7. **Production commit** may differ from `main`.  
8. **Secrets / QA users** governance.  
9. **Shared VPS** blast radius.

---

# SECTION 8 — System strengths

- **Coherent modular monolith** (HR, Finance, Work, CRM).  
- **Heavy QA investment:** PHPUnit certification suite, API surface + JSON checks, Playwright manifests, k6 multi-user tooling, nginx guidance, index + EXPLAIN helpers.  
- **Production latency** can be **excellent** at **low** concurrency when not throttled.  
- **Explicit Inertia map** reduces HR white-screen class defects.  
- **Gap audit script** makes coverage **measurable** (`npm run cert:gap-audit`).

---

# SECTION 9 — Final technical score (0–10)

| Pillar | Score | Comment |
|--------|------:|---------|
| Architecture | **7.5** | Mature Laravel/Inertia split. |
| Performance | **5.5** | Strong 1 VU; 10 VU business degradation; local k6 failed. |
| Stability | **6.0** | Good tests; env and prod/local variance. |
| Scalability | **5.0** | Throttles + unproven high VU. |
| Readiness (enterprise sell) | **4.5** | Strong MVP; not zero-doubt certified. |

**Composite (strict investor bar): ~5.7 / 10** — higher for **scoped MVP** with roadmap.

---

# SECTION 10 — Final decision

## **NOT READY**

### Exact blockers (unlimited “full product” claim)

1. UI: **not 100%** of **372** pages + **deep** interactions; **140**-file gap vs static list.  
2. API: **no** full **schema** matrix; PHPUnit **DELETE** coverage **≠** contract proof for every status code on every verb.  
3. Load: **50/100 VU** + **p95 &lt; 500 ms** + **0% errors** + **100% business** — **not** attached.  
4. **10 VU prod** showed **failed** business checks with shared identity.  
5. DB: **no** production slow-query / **EXPLAIN ANALYZE** certification.  
6. Server: **no** CPU/RAM under load proof.  
7. Lighthouse: **unproven**.  
8. Cross-browser: **unproven** full pass.  
9. **GitHub ↔ production** hash **unproven** *(local ↔ `origin/main` **verified** same commit on 2026-03-28 — see Section 13)*.  
10. Ops: **`/api/health` green** + **nginx** correctness must be **demonstrated**, not assumed.

*(If the product were **READY**, this section would state **READY FOR SELLING** and would cite **estimated max concurrent users** and **confidence %** from attached k6 + monitoring — **not done here**.)*

---

# SECTION 11 — Business recommendation

| Question | Answer |
|----------|--------|
| Sell **now**? | **Yes only** with **transparent** limits and support plan. |
| **MVP vs full product?** | Position as **MVP / early production**. |
| **Risk** | **Medium–high** if buyer expects full cert evidence; **medium** with a **90-day** hardening plan. |

---

# SECTION 12 — Roadmap to 100% readiness

1. **Three hashes:** local, `origin/main`, production — **must align** on release tag.  
2. **`/api/health` healthy**; nginx **proxies** health to Laravel.  
3. **Linux CI:** PHPUnit, Playwright, k6 as gates.  
4. **k6:** `K6_MULTI_USER=1`, pool seed, **10 / 50 / 100** on **php-fpm** staging; archive summaries.  
5. **Playwright:** `export:e2e-paths:full`, parameterized export, run `superadmin-modules` (+ strict console); shrink **140** gap.  
6. **API:** OpenAPI or contract tests for expected statuses; optional extra DELETE cases beyond registered `api/*` DELETE rows.  
7. **DB:** slow log + **EXPLAIN** on hot paths; `verify-performance-indexes` on prod DB.  
8. **Lighthouse** on CI.  
9. **Cross-browser** smoke on critical paths.  
10. **Sign-off** with raw logs; update `GAP-CLOSURE-STATUS` to **READY** when true.

**Commands (quick reference)**

```bash
npm run cert:gap-audit
npm run cert:git-drift
composer test:certification
php vendor/bin/phpunit --filter AllApiRoutesSmokeTest
npm run db:explain-heavy
# k6 (set BASE_URL, seed pool):
npm run load-test:api-v1:cert:multi:10
```

---

## Appendix — Key files

| File | Role |
|------|------|
| `deployment/GAP-CLOSURE-STATUS-2026-03-28.md` | Runbook + tracker |
| `deployment/nginx-dar-elkhebra-production.conf` | Health routing |
| `tests/Feature/Api/AllApiRoutesSmokeTest.php` | API smoke + JSON + **all `api/*` DELETE** (second test) |
| `tests/Feature/Api/ApiV1ResourceLifecycleSmokeTest.php` | v1 POST→DELETE lifecycle |
| `deployment/SELL-READY-PROOF-ATTEMPT-2026-03-28.md` | Honest step-by-step proof status |
| `tests/e2e/superadmin-module-routes.spec.ts` | 232-path sweep |
| `scripts/load-test-api-v1.js` | k6 |
| `scripts/audit-cert-gaps.php` | 372 vs 232 gap |
| `scripts/cert-count-routes.php` | API counts |
| `phpunit.xml` | `Certification` testsuite |

---

*Contradictions (e.g. local k6 **100% failed** vs prod **0% HTTP** but **failed business checks**; local **4/4** vs prod **2/2** `qa-cert`) are **intentionally kept** — per strict audit rules.*

---

# SECTION 13 — Continuation verification (session 2026-03-28)

Evidence gathered after the initial write-up of this report:

| Check | Result |
|--------|--------|
| **Git drift (local ↔ GitHub)** | After `git fetch origin`, `git rev-parse HEAD` **equals** `git rev-parse origin/main` → **`6f9e26acce769f9fd1210ee8f9844af696784b80`**. Working tree: **`## main...origin/main`** (no ahead/behind). |
| **Drift script** | `php scripts/cert-git-drift-check.php` run; same `HEAD` printed. |
| **PHPUnit `Certification` suite** | **`OK (27 tests, 155 assertions)`** — wall time ~**21 min** on developer machine (SQLite `:memory:`). |
| **Production VPS hash** | **Not** collected — still compare manually: `ssh … 'cd <app> && git rev-parse HEAD'`. |

**Implication:** Zero drift is **partially** closed (**repo ↔ GitHub**). **Sell decision remains NOT READY** until production hash, load metrics, UI depth, and DB/ops proofs match Section 10.

---

# SECTION 14 — Tooling runs (continuation 2, same session)

| Script | Result |
|--------|--------|
| **`php scripts/audit-cert-gaps.php`** | `vue_pages`: **372**; E2E static: **232**; parameterized export entries: **1**; **gap vs Vue: 140**; `api_route_rows`: **76**; `api_method_rows` (excl. HEAD): **82**. |
| **`php scripts/verify-performance-indexes.php`** | **SQLite local:** all listed indexes **verified** (`journal_entry_lines`, `journal_entries`, `invoices`, `leaves`, etc.). |
| **`php scripts/explain-heavy-queries.php`** | After **`php artisan optimize:clear`** (avoids Windows bootstrap cache rename error), **QUERY PLAN** samples printed for roster/users scan and indexed paths on invoices, journal lines, tasks, projects, leaves. **Not** production **EXPLAIN ANALYZE** or slow-log closure. |

**Note:** On Windows, if `explain-heavy-queries.php` fails with `bootstrap/cache/services.php` “Access is denied”, run `php artisan optimize:clear` once, then rerun the script.

---

# SECTION 15 — Toolchain + extended API slice (continuation 3)

| Item | Result |
|------|--------|
| **k6** | **v1.6.1** installed (`k6.exe` on Windows). Load scripts in `package.json` / `scripts/load-test-api-v1.js` — still require a running **`BASE_URL`** (php-fpm or `artisan serve`) and seeded **QA pool** for multi-user modes. |
| **Playwright** | **Present** in `node_modules` (`playwright` package resolves). Full UI sweeps need **`npm run serve`** (or production URL) + DB seed; use `npm run test:e2e:superadmin-modules` / `…:strict-console` per Section 12. |
| **Extra `tests/Feature/Api/*` batch** (all API Feature files **except** `AllApiRoutesSmokeTest`) | A long parallel run was **started while another PHPUnit process could still be active**; progress showed **`E`** markers (errors). **Do not run two PHPUnit processes at once on Windows** — they contend on `bootstrap/cache/*.php` renames and can produce **spurious failures**. **Isolated** runs (e.g. `HealthControllerTest` filters) **passed**. For a trustworthy extended API pass: run **one** process only, e.g. `php vendor/bin/phpunit tests/Feature/Api --exclude-group` (if you add a `@group slow` on `AllApiRoutesSmokeTest`) or run files sequentially, and capture full output to a log file. |

**Implication:** Tooling is **ready** on the workstation; **sell-ready proof** still needs **staged k6 + Playwright + single-process PHPUnit** logs archived with the release.

---

# SECTION 16 — Continuation: Git state + CTO certification stance (2026-03-28)

## 16.A — Git (current snapshot)

| Check | Result |
|--------|--------|
| **Local `HEAD`** | **Do not trust a hash printed here** — run `git rev-parse HEAD` on the release machine. |
| **`origin/main`** | Run `git fetch origin` then `git rev-parse origin/main`. |
| **Branch vs remote** | Run `git status -sb` — expect **`## main...origin/main`** with **no** `ahead`/`behind` after a successful push; until then note `ahead N`. |
| **Working tree** | Run `git status -sb` — should be clean after commit. |
| **ZERO DRIFT (local vs GitHub)** | **FALSE** until push — then run `git fetch origin` and confirm `HEAD` === `origin/main`. |
| **ZERO DRIFT (+ production server)** | **Still FALSE** until server `git rev-parse HEAD` matches the same release tag/commit. |

## 16.B — Full “ZERO-DOUBT” certification request (executive answer)

A **complete** sell certification on **production** (372 UI interactions, 100% API contract, k6 10/50/100 with thresholds, EXPLAIN ANALYZE on prod, CPU/RAM under load, Lighthouse on Linux, tri-browser) **cannot be executed or signed off from this chat** without **live access** to your deployed host and **archived raw logs**. The formal decision remains **❌ NOT READY** until those runs exist and pass.

**Owner next steps:** `git push origin main` (unblock GitHub drift) → deploy / `git pull` on server → `git rev-parse HEAD` on server → Playwright + k6 + DB + monitoring → attach raw logs to the release tag.
