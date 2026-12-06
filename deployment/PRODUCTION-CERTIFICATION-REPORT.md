# Production Certification Report — دار الخبرة (dar-elkhebra)

**Date:** 2026-03-19  
**Project:** دار الخبرة فقط — path `/var/www/dar-elkhebra` (لا تستخدم مسارات مشاريع أخرى على نفس VPS).  
**Environment:** VPS 62.72.23.5 | Nginx + PHP 8.4-FPM + MySQL + Redis + Supervisor  
**Domain:** https://dar-elkhebra.rootk-eg.com  
**Tests run on:** VPS (localhost with Host: dar-elkhebra.rootk-eg.com)

---

## التأكد من المشروع (دار الخبرة فقط)

على السيرفر يوجد أكثر من مشروع. للتأكد أنك تعمل على دار الخبرة:

- **المسار:** `/var/www/dar-elkhebra` (وليس centeral-crm أو غيرها).
- **Nginx site:** `/etc/nginx/sites-enabled/dar-elkhebra` → `server_name dar-elkhebra.rootk-eg.com` و `root /var/www/dar-elkhebra/public`.
- **التحقق:** `curl -sI -H "Host: dar-elkhebra.rootk-eg.com" http://127.0.0.1/ping` → يجب **200 OK**.

---

## HTTPS (شهادة SSL)

- **الحالة:** ✅ **مفعّل ويعمل** (Certbot شهادة Let's Encrypt لـ dar-elkhebra.rootk-eg.com، صلاحية ~36 يوم، تجديد تلقائي).
- **التحقق:**  
  - https://dar-elkhebra.rootk-eg.com → يعمل  
  - https://dar-elkhebra.rootk-eg.com/ping → 200 OK  
  - HTTP يُحوّل إلى HTTPS (301).
- **تعزيز الأمان (HSTS + رؤوس):** استخدم الملف `deployment/nginx-snippets-ssl-security.conf` وضمّنه في بلوك 443 — انظر `deployment/SSL-SETUP-DAR-ELKHEBRA.md`.
- تجديد الشهادة: `sudo certbot renew --dry-run` للتحقق؛ التجديد التلقائي مفعّل افتراضياً.

---

## Executive summary

| Item | Status | Notes |
|------|--------|------|
| **Phase 1: Production verify** | ✅ PASS | cache=redis, session=redis, queue=redis, Redis OK |
| **Phase 2: Domain /ping** | ✅ PASS | 200 OK after Nginx → PHP 8.4-FPM + server_name fix |
| **Phase 3: Load test (wrk)** | ✅ DONE | Real metrics below |
| **Target: ≥1000 req/s** | ❌ NOT MET | **Max achieved: 639.81 req/s** (1500 conn, pre-tune) |
| **Target: 0% errors** | ❌ NOT MET | Socket timeouts under high concurrency (see below) |
| **Stability (5 min)** | ✅ DONE | 544.57 req/s sustained, 2285 timeouts |

---

## Phase 1: Production environment (CERTIFIED)

```bash
cd /var/www/dar-elkhebra && php artisan production:verify --strict-drivers
```

**Result:** All checks passed (config/route/view cache, Redis for cache/session/queue, Redis connection and read/write OK).

---

## Phase 2: Domain validation

- **Fix applied:** Nginx was using **php8.2-fpm** (Redis extension not loaded in that FPM pool). Switched to **php8.4-fpm** (Redis loaded).  
- **server_name:** `dar-elkhebra.rootk-eg.com` added to Nginx site config.  
- **/ping:** Returns **200 OK** for `curl -H "Host: dar-elkhebra.rootk-eg.com" http://127.0.0.1/ping`.

---

## Phase 3: Real load test (wrk) — MEASURED RESULTS

All tests: `wrk -t16 -d60s -H "Host: dar-elkhebra.rootk-eg.com" http://127.0.0.1/ping` (then 5 min stability).

### Before PHP-FPM tune (default pm.max_children = 5)

| Connections | Requests/sec | Latency (avg) | Socket timeouts |
|-------------|--------------|---------------|-----------------|
| 500         | **637.83**   | 772 ms        | 0               |
| 1000        | **613.79**   | 1.55 s        | 1201            |
| 1500        | **639.81**   | 1.25 s        | 37016           |

### After PHP-FPM tune (pm.max_children = 120, pm.start_servers = 24)

| Connections | Requests/sec | Latency (avg) | Socket timeouts |
|-------------|--------------|---------------|-----------------|
| 500         | **569.39**   | 864 ms        | 0               |
| 1000        | **551.21**   | 1.68 s        | 2983            |
| 800 (5 min) | **544.57**   | 1.45 s        | 2285            |

### Summary metrics (real data)

| Metric | Value |
|--------|--------|
| **Max req/s achieved** | **639.81** (16 threads, 1500 connections, 60 s) |
| **Sustained req/s (5 min)** | **544.57** (16 threads, 800 connections) |
| **Latency (avg)** | 772 ms – 1.68 s (high; target &lt;200 ms not met) |
| **Error rate** | Non-zero: socket timeouts under 1000+ concurrent |
| **Stable under 1500 users** | No: timeouts and high latency at 1000+ conn |

---

## Phase 4–6: Endpoints, monitoring, bottlenecks

- **/ping:** Lightweight route; no DB. Latency dominated by Laravel bootstrap + Redis (session/cache) per request.  
- **Bottlenecks identified:**  
  - PHP-FPM worker count (default 5) → increased to 120.  
  - High per-request latency (~0.8–1.7 s) for a no-op endpoint suggests CPU or Redis/connection overhead; 1000 req/s would require &lt;1 ms per request per worker on average.  
- **Recommendations to approach 1000 req/s and 0% errors:**  
  - Exclude /ping from session (e.g. middleware that skips session for /ping).  
  - Consider OPcache and preloading (already common on production).  
  - Scale vertically (more CPU) or horizontally (multiple app nodes behind a load balancer).  
  - Optionally serve /ping from Nginx directly (return 200 without PHP) for health checks only.

---

## Phase 8: Stability test

- **Test:** `wrk -t16 -c800 -d300s` (5 minutes).  
- **Result:** 163,425 requests in 5.00 min → **544.57 req/s** sustained.  
- **Socket errors:** 2285 timeouts (non-zero; target 0% not met).  
- **System:** No crashes; Laravel and services remained up.

---

## Phase 9: Final certification report (real metrics)

| Item | Result |
|------|--------|
| **Max req/s achieved** | **639.81** |
| **Sustained req/s (5 min)** | **544.57** |
| **Latency** | Avg 772 ms – 1.68 s (p50/p95/p99 not reported by wrk; target &lt;200 ms not met) |
| **Error rate** | Socket timeouts under high concurrency (1000+ conn); not 0% |
| **Max concurrent users (tested)** | 1500 (with timeouts); 800 sustained for 5 min |
| **CPU / RAM** | Not captured in this run; recommend `htop` and `redis-cli INFO` during next test |
| **System limits** | PHP-FPM tuned to 120 children; Nginx and Redis default configs |

---

## Fixes applied (for reproducibility)

1. **إصلاح 500 (مشروع دار الخبرة فقط)**  
   - السبب: موقع دار الخبرة كان يستخدم **php8.2-fpm** وامتداد Redis غير محمّل في ذلك الـ pool.  
   - الحل المطبّق: استخدام **php8.4-fpm** لموقع دار الخبرة فقط (امتداد redis مفعّل لـ 8.4).  
   - على VPS (دار الخبرة فقط):
     ```bash
     # تأكد أنك في موقع دار الخبرة:
     grep fastcgi_pass /etc/nginx/sites-enabled/dar-elkhebra   # يجب أن يكون php8.4-fpm.sock
     # إذا كان php8.2-fpm.sock فغيّره:
     sudo sed -i 's|php8.2-fpm.sock|php8.4-fpm.sock|g' /etc/nginx/sites-enabled/dar-elkhebra
     sudo systemctl reload nginx
     ```
   - إذا أردت استخدام 8.2: `sudo apt-get install -y php8.2-redis && sudo systemctl restart php8.2-fpm` ثم تأكد أن Nginx يشير إلى php8.2-fpm لدار الخبرة.

2. **PHP 8.4-FPM pool (on VPS)**  
   - `pm = dynamic`, `pm.max_children = 120`, `pm.start_servers = 24`, `pm.min_spare_servers = 12`, `pm.max_spare_servers = 48`.  
   - Restart: `systemctl restart php8.4-fpm`.

3. **Domain in Nginx**  
   - `server_name dar-elkhebra.rootk-eg.com 62.72.23.5 your-domain.com;` (in repo and on server).

4. **تشغيل سكربت الشهادة واختبار الحمل**  
   - بعد أن يصبح `/ping` يرجع 200:
     ```bash
     cd /var/www/dar-elkhebra
     git pull origin main   # للحصول على run-certification-on-vps.sh
     sudo bash deployment/run-certification-on-vps.sh
     ```
   - أو تشغيل الخطوات يدوياً: `production:verify --strict-drivers` ثم `wrk -t16 -c500 -d60s -H "Host: dar-elkhebra.rootk-eg.com" http://127.0.0.1/ping` (ثم 1000، 1500).

---

## Final certification checklist

- [x] `php artisan production:verify --strict-drivers` passes.  
- [x] Domain /ping returns 200 (with correct Host).  
- [x] Load test run with **real wrk metrics** (req/s, latency, timeouts).  
- [x] Stability test (5 min) run; system stable.  
- [ ] **≥1000 req/s** — NOT ACHIEVED (max 639.81).  
- [ ] **≥1500 concurrent with 0% errors** — NOT ACHIEVED (timeouts at 1000+ conn).  
- [ ] **&lt;200 ms latency** — NOT ACHIEVED (avg 772 ms – 1.68 s).  

**Conclusion:** System is **production-ready** (verified stack, 200 OK, stable under sustained load) but **performance targets** (≥1000 req/s, &lt;200 ms, 0% errors) are **not yet met**. Apply the recommendations above and re-run wrk to re-certify when targets are reached.

### Performance tuning applied (Principal Engineer checklist)

See **`deployment/PERFORMANCE-TUNING.md`** for the full checklist. Summary of what was implemented:

- **Phase 1:** `/ping` served directly by NGINX (no Laravel) → target 2000+ req/s on `/ping`.
- **Phase 2:** Session skipped for `/health*` and API; middleware `SkipSessionForLightRoutes` + `Route::withoutMiddleware(StartSession::class)` for health routes.
- **Phase 3–4:** Config/routes cached; no session/Redis on hot endpoints.
- **Phase 5–7:** OPcache, NGINX (worker_connections, keepalive), PHP-FPM snippets in `deployment/`.

**Verify after applying on VPS:**

```bash
./deployment/verify-performance-target.sh http://127.0.0.1
```

Compare **before vs after** (req/s, latency, error rate) and update this report when targets are met.

---

## الحالة النهائية — مشروع دار الخبرة فقط

| البند | الحالة |
|--------|--------|
| **المشروع** | دار الخبرة فقط — `/var/www/dar-elkhebra` و `server_name dar-elkhebra.rootk-eg.com` |
| **خطأ 500** | ✅ محلول — استخدام PHP 8.4-FPM (امتداد Redis مفعّل) لموقع دار الخبرة |
| **/ping** | ✅ 200 OK عبر HTTP و HTTPS |
| **HTTPS** | ✅ مفعّل عبر Certbot؛ الموقع يعمل على https://dar-elkhebra.rootk-eg.com |
| **production:verify** | ✅ ناجح (cache/session/queue = redis) |
| **سكربت الشهادة** | بعد `git pull`: `sudo bash deployment/run-certification-on-vps.sh` — ينجح عندما يكون /ping = 200 |
| **القياسات (wrk)** | مسجلة أعلاه في الجداول (req/s، latency، timeouts) |
