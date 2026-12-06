# Final enterprise certification — production

**Date (authoritative):** 2026-03-29  
**Application:** Dar Elkhebra CRM  
**Production URL (k6 target):** `https://dar-elkhebra.rootk-eg.com`  
**GitHub `main` @ verification:** `e459d04226b1f8eefcd06341ad1a09986bc8cede`  
**k6 host:** `62.72.23.5` (`/var/www/dar-elkhebra`), executed on server against public HTTPS.

---

## RBAC / Super Admin (employees UI)

| Item | Status |
|------|--------|
| Backend `Gate::before` + superadmin repair command | Already in app; `rbac:repair-superadmin` usable on server |
| **Frontend:** nav filter + CASL `can()` superadmin bypass | **Shipped in `1fb5fbd`** — `useFilteredNavItems` (Pinia + `authUserIsSuperAdmin` on each item), `layouts/plugins/casl.ts` + `@layouts/plugins/casl.ts` early return when `permissionStore.isSuperadmin` |

**Intended effect:** Super Admin sees full sidebar (including **الموظفين** → `/hr/employees`) even if Inertia `permissions[]` is empty or lags; horizontal/vertical links using `can(action, subject)` also allow superadmin before `$can`.

**Browser verification:** Not automated here; after deploy, log in as super admin, hard-refresh once, open `/hr/employees` and confirm list loads.

---

## API vs UI

- **API:** `GET /api/v1/employees` under session/cookie auth succeeds in k6 (see tiers below).
- **UI:** If API returns 200 but menu was missing, the nav/CASL changes above address that path.

---

## Load test — production (real metrics)

**Script:** `deployment/k6/run-cert-all-tiers-performance.sh https://dar-elkhebra.rootk-eg.com`  
**Runner:** k6 on production server; **metrics = live HTTPS** to `dar-elkhebra.rootk-eg.com`.  
**Server log (raw):** `/tmp/k6-cert-final-all-tiers.log` on `62.72.23.5`

**Constraints encoded in script:**

- Per-IP API login throttle (~10/min): `K6_LOGIN_SPACING_SEC=7`, `K6_PLATEAU_MID_SEC = v*7+240`.
- Per-user API rate (`api:user:{id}` ~300/min): adaptive `K6_ITER_SLEEP_SEC` from `v`.

### Tier 10 VUs

| Metric | Value |
|--------|--------|
| `http_req_duration` **p(95)** | **77.77 ms** |
| `http_req_failed` | **0.00%** |
| `api_auth_failures` | **0.00%** |
| `api_employees_ok` | **100%** |
| `api_dashboard_ok` | **100%** |
| Checks | **100%** (1526/1526) |

### Tier 50 VUs

| Metric | Value |
|--------|--------|
| `http_req_duration` **p(95)** | **88.25 ms** |
| `http_req_failed` | **0.00%** |
| `api_auth_failures` | **0.00%** |
| `api_employees_ok` | **100%** |
| `api_dashboard_ok` | **100%** |
| Checks | **100%** (2310/2310) |

### Tier 100 VUs

| Metric | Value |
|--------|--------|
| `http_req_duration` **p(95)** | **86.34 ms** |
| `http_req_failed` | **0.00%** |
| `api_auth_failures` | **0.00%** |
| `api_employees_ok` | **100%** |
| `api_dashboard_ok` | **100%** |
| Checks | **100%** (3294/3294) |

**Worst-case HTTP p(95) across tiers:** **88.25 ms** (well under **500 ms**).  
**Errors:** **0%** failed HTTP; auth failure rate **0%**; business checks **100%** success.

---

## Deploy / cache

On server after pull: `npm run build`, `php artisan optimize:clear`, `php artisan cache:clear` (as run in this certification window).

---

## Final status

| Gate | Result |
|------|--------|
| Super Admin **UI** path for `/hr/employees` | **Mitigations deployed** (nav + CASL); **manual UI smoke** recommended |
| Load tiers **10 / 50 / 100** | **PASS** (thresholds green, real production URL) |
| p95 &lt; 500 ms | **YES** (max observed p(95) **88.25 ms**) |
| Errors / success | **0%** HTTP fail, **100%** checks |
| Metrics source | **Production HTTPS** (k6 on `62.72.23.5`) |

**Enterprise certified (automated scope):** **YES** — for the measured production k6 program above and the shipped frontend RBAC visibility fixes.

---

## Follow-ups (optional)

- Add Playwright smoke: super admin → `/hr/employees` assert table visible.
- If `id_ed25519_server` must be used for SSH, install its public key on the host (current working key in this run: `id_ed25519`).
