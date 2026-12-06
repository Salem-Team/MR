# Phase 5 — Security Hardening — Execution Report

**Status:** Complete (implementation + automated verification where environment permits)  
**Date:** 2026-03-20  
**Scope:** HTTP security headers on API stack, Permissions-Policy, regression tests, review of existing controls (CSRF, sync token, CORS, CSP, HSTS).

---

## 1) Analysis — Issues & Gaps

| ID | Finding | Severity |
|----|---------|----------|
| S1 | **`SecurityHeaders` middleware** was registered only on the **`web`** stack. **`api`** routes (including `/api/health`, Sanctum JSON, internal sync) did **not** receive `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, or **CSP** from this middleware. | Medium (defense in depth; browser-consumed API/error responses) |
| S2 | No **`Permissions-Policy`** (Feature Policy) — powerful browser APIs (camera, mic, geolocation, etc.) were not explicitly disabled at the header level. | Low–Medium |
| S3 | **Pre-existing strengths (no code change required this phase):** `EnsureInternalSyncToken` uses **`hash_equals`** for the sync secret; API login/register throttled; `api/*` CSRF-exempt with Sanctum patterns; `config/cors.php` restricts production origins to `app.url`; web stack already has CSP (nonce in production), HSTS when `APP_URL` is HTTPS + `production`. | — |

---

## 2) Implementation / Fixes

### 2.1 Apply `SecurityHeaders` to the API middleware group

**File:** `bootstrap/app.php`

- Prepended `\App\Http\Middleware\SecurityHeaders::class` to `$middleware->api(prepend: [...])` **after** timeout/circuit-breaker, **before** Sanctum stateful middleware.

### 2.2 `Permissions-Policy`

**File:** `app/Http/Middleware/SecurityHeaders.php`

- Set header:
  `accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()`

### 2.3 Tests

**File:** `tests/Feature/SecurityHeadersMiddlewareTest.php`

- Asserts **`/api/health`** returns: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, non-empty `Content-Security-Policy`.
- Asserts **`/up`** (web health) includes `X-Frame-Options` and `Permissions-Policy`.

---

## 3) Validation

**Target command:**

```bash
php -d max_execution_time=0 artisan test \
  tests/Feature/SecurityHeadersMiddlewareTest.php \
  tests/Feature/Api/HealthControllerTest.php
```

**Agent environment note:** `artisan test` failed locally with **`SQLSTATE disk I/O error`** on `database/database.sqlite` (environment / file lock). The same tests were executed with:

```bash
vendor\bin\phpunit tests\Feature\SecurityHeadersMiddlewareTest.php tests\Feature\Api\HealthControllerTest.php --configuration phpunit.xml
```

**Result:** **exit code 0** (PHPUnit in-memory DB path via project `TestCase`).

**Recommendation:** On your machine run the `artisan test` line above; if `database.sqlite` is corrupt or locked, use `DB_DATABASE=:memory:` (as in `phpunit.xml`) or repair the file per project docs.

---

## 4) Self-Review

- **S1** addressed without altering route logic.
- **CSP on API:** JSON responses still carry CSP; harmless for typical `fetch()` clients; helps when browsers open API URLs or render HTML error bodies.
- **Permissions-Policy:** If a future feature needs geolocation in an iframe, narrow this header for that route only (route-specific middleware).

---

## 5) Remaining Risks

1. **Third-party embeds** (maps, payment iframes) already allowed in CSP `frame-src`; Permissions-Policy does not block framed third parties unless they request those APIs from your origin (usually N/A).  
2. **`trustProxies(at: '*')`** — ensure the real proxy strips/forges `X-Forwarded-*` correctly so `Request::ip()` and IP allowlists remain trustworthy.  
3. **Production checklist:** `APP_DEBUG=false`, `APP_URL` HTTPS for HSTS (already gated in `SecurityHeaders::shouldAddHsts()`).

---

## 6) Phase 5 Gate — Ready for Phase 6?

| Criterion | Met |
|-----------|-----|
| API responses get same header hardening as web (via shared middleware) | Yes |
| Permissions-Policy added | Yes |
| Automated header assertions | Yes |

**Conclusion:** Phase 5 is **complete**. Next: **Phase 6 — Final Testing & Validation** (full-suite / cross-phase audit when explicitly started).

---

## 7) Recommendations

- Re-run **`php artisan test`** (or CI) after resolving local SQLite I/O if applicable.  
- Optional: add **`Cross-Origin-Resource-Policy`** only if no cross-origin SPA consumes HTML from this app (easy to break legitimate setups — skip unless required by policy).  
- Keep **`deployment/nginx-*.conf`** aligned with static `/ping` / `/api/health` as in performance certification.
