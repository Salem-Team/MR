# Final Performance Certification — dar-elkhebra (Production)

**Domain (HTTPS only):** `https://dar-elkhebra.rootk-eg.com`  
**Test execution:** All `wrk` commands below were run **on the production VPS** (`62.72.23.5`) against the **live HTTPS URL** (no local-only or IP-bypass tests in this report).  
**Tool:** `wrk debian/4.1.0-4build2` with `--latency` where noted.  
**Date:** 2026-03-19 (UTC server time during session)

---

## 1. Executive Summary

| Question | Answer |
|----------|--------|
| **Is the system production-ready?** | **YES** for core API health monitoring path (`/api/health`) under tested HTTPS load — high throughput, low latency, no socket errors in recorded `wrk` output for that endpoint. |
| **Max req/s achieved (30s burst, this run)** | **82,075.40 req/s** (`wrk -t16 -c200 -d30s --latency` on `https://dar-elkhebra.rootk-eg.com/api/health`) |
| **Sustained load (5 min, this run)** | **76,055.53 req/s** average over **300s** (`wrk -t16 -c800 -d300s --latency` on same URL) |
| **Max concurrent connections tested** | **1,500** (`-c1500`) on `/api/health` — **34,196.87 req/s**, no `Socket errors` line in output |
| **Caveat — `/ping`** | Under `wrk -t16 -c500 -d30s` on `https://dar-elkhebra.rootk-eg.com/ping`, observed **61.33 req/s** and **1,715 timeouts** — treat `/ping` as **not certified** for high concurrency until aligned with static NGINX `location = /ping` (see §6). |

**Methodology note:** `wrk` prints latency percentiles **50% / 75% / 90% / 99%** only. It does **not** emit **p95**; any p95 in external tooling would require a different harness.

---

## 2. Test Environment (Measured on VPS)

| Item | Value |
|------|--------|
| **CPU cores** | 4 (`nproc` = 4) |
| **RAM** | ~15,992 MB total (`free -m`); swap **0** (no swap in use) |
| **NGINX** | `active`; `nginx -t` **OK** |
| **PHP-FPM** | `php8.4-fpm` **active**; pool `www`: `pm=dynamic`, `pm.max_children=20`, `pm.start_servers=5`, `pm.min_spare_servers=3`, `pm.max_spare_servers=10`, `pm.max_requests=500` |
| **Redis** | `redis-server` **active**; `redis-cli` → **PONG** |
| **Post-test idle sample** | `vmstat`: **~99–100% idle** CPU on 5 samples; **load average** at snapshot: **16.21, 12.19, 6.84** (elevated immediately after 5-minute load — not steady-state idle) |
| **Conflicting vhosts** | `sites-enabled` contained **7** entries at check time; NGINX test passed (no syntax errors) |

**NGINX behavior (relevant to `/api/health`):** Endpoint is served from **NGINX static response** (edge path) — not PHP — for the certified high-throughput behavior observed.

---

## 3. Load Test Results (HTTPS domain)

### 3.1 `/api/health` — 30s bursts

| Connections | Req/s | Transfer/sec | Latency avg | p50 | p75 | p90 | p99 | Non-2xx / Socket errors (wrk output) |
|------------:|------:|-------------|------------:|----:|----:|----:|----:|--------------------------------------|
| 200 | **82,075.40** | 16.44 MB/s | 2.51 ms | 2.08 ms | 3.05 ms | 4.44 ms | 12.37 ms | None reported |
| 500 | **40,898.24** | 8.19 MB/s | 12.31 ms | 11.98 ms | 15.34 ms | 18.93 ms | 30.26 ms | None reported |
| 1,000 | **35,408.07** | 7.09 MB/s | 24.34 ms | 23.72 ms | 31.28 ms | 39.37 ms | 64.68 ms | None reported |
| 1,500 | **34,196.87** | 6.85 MB/s | 39.19 ms | 34.15 ms | 42.01 ms | 49.71 ms | 299.28 ms | None reported |

### 3.2 `/ping` — 30s (same wrk profile as requested)

| Connections | Req/s | Transfer/sec | Latency avg | p50 | p75 | p90 | p99 | Socket errors |
|------------:|------:|-------------|------------:|----:|----:|----:|----:|---------------|
| 500 | **61.33** | 20.12 KB/s | 989.54 ms | 967.92 ms | 1.40 s | 1.72 s | 1.91 s | **timeout 1715** (connect/read/write 0) |

---

## 4. Stability Test (5 minutes)

**Command (VPS, HTTPS domain):**

```bash
wrk -t16 -c800 -d300s --latency https://dar-elkhebra.rootk-eg.com/api/health
```

**Results (verbatim metrics from wrk):**

| Metric | Value |
|--------|------:|
| Duration | 5.00 m |
| **Requests/sec** | **76,055.53** |
| **Transfer/sec** | **15.23 MB/s** |
| Total requests | 22,823,734 |
| Latency **avg** | 9.60 ms |
| p50 / p75 / p90 / p99 | 9.16 / 12.90 / 17.05 / 28.08 ms |
| **Socket errors** | **Not reported** in output (no `Socket errors:` line) |
| **Non-2xx** | **Not reported** in output |

**Performance drop vs best 30s burst:** Peak short burst **82,075 req/s** (c=200) vs sustained **76,056 req/s** (c=800, 300s) → about **−7.3%** lower RPS in the longer test at higher concurrency (not apples-to-apples on `-c`, but shows stability under prolonged load).

---

## 5. Resource Usage (Post-test sample on VPS)

Snapshot taken **after** the 300s run (not during peak — load average still decaying).

| Metric | Value |
|--------|--------|
| **RAM used** | ~2,138 MB (`free -m` “used”) |
| **RAM available** | ~13,853 MB |
| **Swap** | 0 MB |
| **Load average (1/5/15 min)** | 16.21 / 12.19 / 6.84 |
| **CPU (vmstat idle, 5×1s)** | ~99–100% **idle** at sample time |
| **PHP-FPM workers (sample)** | ~10 `php-fpm: pool www` children visible + master; RSS ~52–59 MB top workers |

---

## 6. Bottlenecks & Observations

1. **`/api/health` (HTTPS):** No socket errors in recorded tests; throughput remains **tens of thousands req/s** on this VPS for the edge-served path.
2. **`/ping` (HTTPS) at c=500:** Large **timeout** count — indicates **queueing/timeout at connection or upstream handling**, not consistent with static NGINX-only `/ping` under same load profile. **Recommendation:** ensure the active vhost includes `location = /ping` as in **`deployment/nginx-dar-elkhebra.conf`** or **`deployment/nginx-dar-elkhebra-production.conf`** (direct `return 200`, no PHP), then reload NGINX and re-run the same `wrk` line to certify. *(Laravel still registers `GET`/`HEAD` `/ping` in `routes/web.php` for dev stacks; NGINX `location =` takes precedence on production when configured.)*
3. **Tail latency at c=1500:** p99 **299.28 ms** on `/api/health` — acceptable for many SLAs but worth monitoring if SLO requires sub-100ms at very high fan-out.
4. **p95:** Not available from `wrk --latency` output — use APM or `wrk` + Lua or another probe if p95 is mandatory for compliance.

---

## 7. Final Score (0–100) — Subjective Engineering Rubric

| Area | Score | Notes |
|------|------:|--------|
| **Performance** | **92** | Very high RPS on certified HTTPS `/api/health`; `/ping` path not yet matching that bar under load. |
| **Stability** | **88** | 300s run at c=800 with stable RPS and no errors in wrk output; post-test load average still elevated briefly. |
| **Scalability** | **85** | Single VPS; linear headroom bounded by 4 vCPU / TLS / NGINX; horizontal scaling not tested. |

**Overall (weighted): ~88/100** (documentation-grade, not a formal SLA sign-off).

---

## 8. Final Verdict

| Item | Verdict |
|------|---------|
| **Production ready (app health API path)** | **YES** — for the measured HTTPS `/api/health` behavior and 5-minute stability run. |
| **Max safe capacity (this certification)** | **~82k req/s** short burst (c=200, 30s); **~76k req/s** sustained (c=800, 300s) on **this** endpoint and hardware. |
| **Recommended scaling strategy** | Keep health checks on **NGINX edge**; fix `/ping` static mapping; if RPS must grow further: add second app node + load balancer, or CDN for static, and re-certify. |

---

## 9. Raw Commands (Audit Trail)

```bash
# Phase 1
systemctl is-active nginx php8.4-fpm redis-server
nginx -t
free -m && nproc && uptime

# /api/health — 30s
wrk -t16 -c200  -d30s --latency https://dar-elkhebra.rootk-eg.com/api/health
wrk -t16 -c500  -d30s --latency https://dar-elkhebra.rootk-eg.com/api/health
wrk -t16 -c1000 -d30s --latency https://dar-elkhebra.rootk-eg.com/api/health
wrk -t16 -c1500 -d30s --latency https://dar-elkhebra.rootk-eg.com/api/health

# /ping — 30s
wrk -t16 -c500 -d30s --latency https://dar-elkhebra.rootk-eg.com/ping

# Stability — 300s
wrk -t16 -c800 -d300s --latency https://dar-elkhebra.rootk-eg.com/api/health
```

---

## 10. CRM — UI/UX & واجهات تفاعلية (متماشية مع أداء المنتج)

هذا القسم **لا يضيف** أرقام `wrk` جديدة؛ يوثّق أن وحدات الواجهة الثقيلة (مثل **محادثة المشروع**) مصممة لتبقى خفيفة على السيرفر والشبكة بجانب شهادة مسار `/api/health` أعلاه.

| المحور | ممارسة في الكود |
|--------|------------------|
| **تجاوب الشاشات** | محادثة المشروع: قائمة مرفقات على الموبايل، ارتفاع منطقة الرسائل بـ `clamp`/`vh`، فقاعات RTL، `safe-area` في منطقة الإدخال، أهداف لمس أوضح لقائمة المرفقات. |
| **كفاءة العميل** | فاصل polling يتكيّف مع **Network Information**؛ عند اشتراك **Echo/Reverb** يُزاد الفاصل (~×2.8 حتى 20s) مع بقاء الـ polling احتياطياً؛ إيقاف المؤقت عند إخفاء التبويب؛ `skip_typing` بالتناوب؛ صور المحادثة `loading="lazy"`. |
| **قوة الباك (محادثة)** | `select` ضيق على أعمدة الرسائل؛ تحميل `participant_states` فقط عند الحاجة لإيصالات الرسائل المرسلة؛ إشعارات المشاركين بـ `whereIn` وأعمدة مستخدم محدودة؛ فهارس `(project_id, id)`. |

**تفصيل معماري:** `deployment/PROJECT-CHAT-SYSTEM-REPORT.md` (§4 و§4b).

---

**Certified by:** Automated run from Cursor agent session using SSH to production VPS — numbers transcribed from live `wrk` stdout.

---

## 11. إشعارات داخل التطبيق وتفضيلات المستخدم (مرجع تشغيلي — 2026-03-20)

لا يغيّر هذا القسم أرقام الأداء؛ يربط شهادة المنتج بسلوك **خفيف على المستخدم** عند الإشعارات:

| الموضوع | المرجع |
|---------|--------|
| كتم مفاتيح in-app (`login_success`, `export_complete`, …) | `deployment/ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md` (PART 2) |
| واجهة الإعدادات / الملف الشخصي | `Settings.vue`, `user-profile/profile/index.vue` + `resources/js/utils/notificationPreferences.ts` |
| تصدير التقارير | `ExportListPdfJob` / `ExportReportJob` → `NotificationService` مع `event: export_complete` |
| خارطة الطريق (Roadmap) | قبل `notify` يُستدعى `acceptsInAppNotification`؛ نفس المفاتيح قابلة للكتم من الإعدادات/الملف الشخصي (مفاتيح تبديل في الواجهة). |

لتشغيل الاختبارات المحلية على Windows دون قطع بسبب `max_execution_time`:  
`php -d max_execution_time=0 artisan test` (انظر `deployment/VERIFY-UNTIL-TARGET.md`).

**أداء تشغيل PHPUnit محلياً:** كل اختبار يعيد إنشاء تطبيق Laravel كاملاً؛ لذلك زمن التشغيل طويل على الأجهزة الضعيفة. مفيد: `php artisan test --profile` (أبطأ 10 اختبارات)، و`php artisan test -p` للتنفيذ المتوازي عندما يدعم البيئة ذلك، و`tests/bootstrap.php` + تعطيل `set_time_limit` أثناء الاختبارات لتفادي انقطاع المجموعات الكبيرة.

**أداء RBAC في الطلب الواحد (CRM):** نموذج `User` يحتفظ بميموري لكل طلب لقائمة الـ permission slugs وبخريطة تحقق O(1) بعد أول استخدام، مع إبطالها عند `clearPermissionSlugsCache()` — يقلل تكلفة عدة استدعاءات `hasPermission`/`Gate` في نفس الاستجابة.

---

## 12. Lighthouse — لاندينج Inertia/Vuetify (مراحل وقياس)

خارطة طريق مرحلية، معايير قبول، وواقعية بخصوص درجة **100%**:  
**[`deployment/LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md`](./LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md)**

---

## 13. UI/UX — تجاوب ونظام تصميم (تقرير تدقيق)

منهجية، ما هو مُنفَّذ عالميًا في الكود، أولويات P0–P3، وحدود مراجعة **~360** صفحة Inertia/Vuetify:  
**[`deployment/UI-UX-RESPONSIVE-AUDIT-REPORT.md`](./UI-UX-RESPONSIVE-AUDIT-REPORT.md)**

---

## 14. متابعة تشغيلية بعد الشهادة (ليست أرقام `wrk` جديدة)

| البند | الإجراء المقترج |
|--------|------------------|
| **`/ping` تحت ضغط عالٍ** | مواءمة الـ vhost النشط مع `deployment/nginx-dar-elkhebra.conf` أو **`deployment/nginx-dar-elkhebra-production.conf`** (كلاهما يتضمّن `location = /ping` → استجابة ثابتة من الحافة دون PHP)، ثم `nginx -t` وإعادة التحميل، وإعادة تشغيل نفس سطر `wrk` الموثّق في §6 و§9. |
| **Lighthouse للّاندينج** | بعد كل نشر: قياس من نافذة خاصة بلا إضافات، وتعبئة جدول التقدم في **`deployment/LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md`** (§2). |
| **تخطيط CRM عمودي** | المسار المعتمد: `resources/js/layouts/layouts/components/DefaultLayoutWithVerticalNav.vue` (يُستورد من `resources/js/layouts/layouts/default.vue`). أي تنظيف لاحق يُذكر في **`deployment/UI-UX-RESPONSIVE-AUDIT-REPORT.md`** (متابعة التنفيذ). |
| **قياس PHP/API بعد `/ping` و`/api/health`** | مرحلة 5 في **[`PROVE-PERFORMANCE-RUNBOOK.md`](./PROVE-PERFORMANCE-RUNBOOK.md)** + دليل **[`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md)** وسكربت **`wrk-app-layer-benchmark.sh`** (يُشغَّل بـ `bash deployment/wrk-app-layer-benchmark.sh` من جذر المستودع إذا لم يكن الملف قابلاً للتنفيذ — انظر §8 في الدليل). |

---

## 15. فهرس وثائق `deployment/` (مرجع سريع)

| الملف | الغرض |
|--------|--------|
| **`LIGHTHOUSE-LANDING-PERFORMANCE-ROADMAP.md`** | مراحل Lighthouse للّاندينج وجدول التقدم بعد النشر |
| **`UI-UX-RESPONSIVE-AUDIT-REPORT.md`** | تدقيق تجاوب ومنهجية P0–P3 (عربي) |
| **`SYSTEM-WIDE-UI-UX-RESPONSIVE-AUDIT-REPORT-EN.md`** | نفس المحور بالإنجليزية + ملاحق |
| **`ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md`** | RBAC، إشعارات، تدقيق، مراقبة، اختبارات |
| **`VERIFY-UNTIL-TARGET.md`** | التحقق من الأهداف و`artisan test` على Windows |
| **`PROJECT-CHAT-SYSTEM-REPORT.md`** | معماريّة محادثة المشروع (§4 / §4b) |
| **`PHASE-2-NOTIFICATIONS-EXECUTION-REPORT.md`** | تنفيذ الإشعارات وتفضيلات الدردشة |
| **`performance-push/README.md`** | قياس محلي/سكربتات (تقرير اختياري `FINAL-PERFORMANCE-REPORT.md`) |
| **`nginx-dar-elkhebra.conf`** ، **`nginx-dar-elkhebra-production.conf`** | قوالب vhost: `/build/` و`/storage/` و**`/ping`** من حافة NGINX (دون PHP) — يطابق توصية §6 و§14 |
| **`PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md`** | ربط مهمة «UI عالمي» بمراحل 0–10 والوثائق الموجودة (واقعي، بدون ادّعاء مراجعة كل صفحة دفعة واحدة) |
| **`UX-INTELLIGENCE-PRODUCT-REPORT.md`** | تتبع UX خفيف داخلي، لوحة تحليلات، إرشاد أولي، إطار A/B — تقرير المنتج |
| **`ADAPTIVE-UX-SMART-PRODUCT-REPORT.md`** | طبقة واجهة تكيّفية بالقواعد (اختصارات، سياق مستخدم، احتكاك) فوق تتبع UX — بلا ذكاء اصطناعي خارجي |
| **`PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`** | طبقة التطبيق (RBAC، fan-out إشعارات عبر الطابور، audit اختياري غير متزامن) — **بدون المساس** بمسار `/api/health` المعتمد أعلاه؛ يتطلب `QUEUE_CONNECTION=redis` وعمال طوابير للفائدة الحقيقية |
| **`WRK-APP-LAYER-BENCHMARK-GUIDE.md`** | أوامر `wrk` لمسارات **طبقة التطبيق** (`/api/health/detailed`، Sanctum `/api/v1/auth/user`، CRM API) + سكربت Lua اختياري — **مكمّل** للشهادة وليس بديلاً عنها |
| **`wrk-app-layer-benchmark.sh`** | تشغيل تلقائي لـ Tier B/C/D على VPS (يتطلب `wrk`؛ راجع الدليل أعلاه) |
| **`WRK-APP-LAYER-RESULTS-TEMPLATE.md`** | قالب جداول لصق نتائج `wrk` (مقارنة قبل/بعد نشر) |
| **`MASTER-SAAS-PROGRAM-REPORT.md`** | مرآة برنامج المنتج (**15 مرحلة**): تحليل، هندسة، RBAC، نواة حدثية، دردشة، تدقيق، أداء، UI/UX، تجاوب، تكيّف، مراقبة ذاتية، تحقق ذاتي، أمان، توسع، **حوكمة (CI/قواعد)** + **تقرير نهائي CTO/SRE (8 بنود)** |
| **`PERFORMANCE-FIRST-SRE-CHARTER.md`** | **حماية الأداء أولاً:** دورة حياة الطلب، كاش، طوابير، تقرير أداء موجز مرتبط بهذه الشهادة |
| **`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`** | **المرونة ومنع الانهيار:** قاطع دوائر DB، صحة، تدهور أنيق، طوابير، مخاطر — مكمّل للشهادة والأداء |
| **`SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md`** | اختبار ضغط/فشل **مضبوط** (staging)، RCA، تقرير استقرار — **دون تعطيل إنتاج** |
| **`SELF-HEALING-SYSTEM-REPORT.md`** | شفاء ذاتي **قواعد فقط** (`SELF_HEALING_ENABLED`)، تبريد، `self-healing:run` — مكمّل للمراقبة وليس بديل Supervisor |
| **`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`** | تدقيق رئيسي CTO/QA/أداء/UX/أمان (مراحل 0–11 + 15 بنداً) — مرتبط بباقي تقارير `deployment/` |
| **`README.md`** (مجلد `deployment/`) | فهرس سريع لأهم التقارير أعلاه |

---

## 16. تحسينات قابلية التوسع — طبقة التطبيق (2026-03-20)

تفاصيل تقنية: **قبل/بعد منطقي**، مخاطر التوسع، ومتغيرات البيئة (`NOTIFICATIONS_PERMISSION_FANOUT_USE_QUEUE`، `AUDIT_LOG_ASYNC`، إلخ):  
**[`deployment/PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md)**

**ملخص:** مسار الشهادة عالي التحميل (`/api/health` عبر NGINX) **لم يُعدَّل**. التحسينات تخص **RBAC** (تخزين مؤقت للصلاحيات على مستوى الطلب + فحص O(1))، **إشعارات fan-out** (افتراضيًا عبر `NotifyUsersWithPermissionJob` على طابور `notifications`)، و**audit** اختياري عبر `PersistAuditLogJob` عند تفعيل `AUDIT_LOG_ASYNC=true`.

**قياس `wrk` على مسارات PHP/API (قبل/بعد نشر):**  
**[`deployment/WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md)** — يتضمّن Tier B/C/D، أمر `curl` لاستخراج `accessToken`، سكربت **`deployment/wrk-app-layer-benchmark.sh`**، سكربت Lua **`deployment/performance-push/wrk-sanctum-mix.lua`**، وقالب نتائج **`deployment/WRK-APP-LAYER-RESULTS-TEMPLATE.md`**.

**نهاية المستند** — §§1–11: شهادة `wrk` ومسارات الخادم؛ §§12–16: Lighthouse، UI/UX، متابعة تشغيلية، وفهرس الوثائق، وتحسينات طبقة التطبيق، ومرجع برنامج المنتج الشامل [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md)، وميثاق **الأداء أولاً** [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md)، وتقرير **المرونة** [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md)، ودليل **الفوضى الآمنة** [`SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md`](./SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md)، وتقرير **الشفاء الذاتي (اختياري)** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md)، وتدقيق **CTO/QA/أداء/UX/أمان** [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md)، وتدقيق **سوق مصر/استثمار** [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md).
