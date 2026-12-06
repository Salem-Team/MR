# Deployment & architecture documentation

فهرس مختصر لأهم وثائق التشغيل والهندسة. التفاصيل داخل كل ملف.

| المستند | الاستخدام |
|---------|-----------|
| [**MASTER-SAAS-PROGRAM-REPORT.md**](./MASTER-SAAS-PROGRAM-REPORT.md) | مرآة برنامج المنتج (**15 مرحلة** — حوكمة + مراقبة ذاتية): المنفَّذ، الجزئي، الفجوات، التقرير النهائي (8 بنود) |
| [**COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md**](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md) | تدقيق نظام **كامل** (CTO/QA/أداء/UX/أمان) — مدمج مع الوثائق والاختبارات؛ **ليس** بديل قياس إنتاج حيّ |
| [**EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md**](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md) | سوق مصر + استثمار: PMF، منافسة، تسعير، **نقاط 0–100**، حكم جاهزية البيع |
| [**FINAL-PERFORMANCE-CERTIFICATION.md**](./FINAL-PERFORMANCE-CERTIFICATION.md) | شهادة `wrk` لـ `/api/health` + فهرس وثائق `deployment/` |
| [**WRK-APP-LAYER-BENCHMARK-GUIDE.md**](./WRK-APP-LAYER-BENCHMARK-GUIDE.md) | قياس `wrk` لمسارات **PHP/API** (Sanctum، CRM، health detailed) — مكمّل الشهادة |
| [**wrk-app-layer-benchmark.sh**](./wrk-app-layer-benchmark.sh) | تشغيل Tier B/C/D على VPS (يُفضّل بعد `chmod +x`) |
| [**WRK-APP-LAYER-RESULTS-TEMPLATE.md**](./WRK-APP-LAYER-RESULTS-TEMPLATE.md) | قالب تسجيل نتائج طبقة التطبيق (قبل/بعد) |
| [**PERFORMANCE-FIRST-SRE-CHARTER.md**](./PERFORMANCE-FIRST-SRE-CHARTER.md) | ميثاق الأداء أولاً + تقرير أداء موحّد (قبل/بعد، مخاطر، توصيات) |
| [**RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md**](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md) | مرونة، قواطع دوائر، صحة، تدهور أنيق، مخاطر متبقية (صادق هندسياً) |
| [**SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md**](./SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md) | اختبار مرونة **آمن**، RCA، قالب تقرير استقرار — **لا فوضى على الإنتاج** |
| [**SELF-HEALING-SYSTEM-REPORT.md**](./SELF-HEALING-SYSTEM-REPORT.md) | شفاء ذاتي **قواعد فقط** (افتراضي معطّل)، تبريد، تدقيق، ربط المراقبة |
| [**ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md**](./ENTERPRISE-ARCHITECTURE-STATUS-REPORT.md) | RBAC، إشعارات، تدقيق، مراقبة — تقييم نضج |
| [**PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md**](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md) | تحسينات طبقة التطبيق (كاش صلاحيات، طابور fan-out، audit async) |
| [**UX-INTELLIGENCE-PRODUCT-REPORT.md**](./UX-INTELLIGENCE-PRODUCT-REPORT.md) | تتبع سلوك المستخدم (أحداث خفيفة) |
| [**ADAPTIVE-UX-SMART-PRODUCT-REPORT.md**](./ADAPTIVE-UX-SMART-PRODUCT-REPORT.md) | واجهة تكيّفية بالقواعد فوق التتبع |
| [**PROJECT-CHAT-SYSTEM-REPORT.md**](./PROJECT-CHAT-SYSTEM-REPORT.md) | دردشة المشروع |
| [**VERIFY-UNTIL-TARGET.md**](./VERIFY-UNTIL-TARGET.md) | التحقق المحلي و`artisan test` (مثلاً Windows) — مرتبط بـ [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) |
| [**UI-UX-RESPONSIVE-AUDIT-REPORT.md**](./UI-UX-RESPONSIVE-AUDIT-REPORT.md) | تدقيق تجاوب P0–P3 |
| [**WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md**](./WORLD-CLASS-UI-SYSTEM-AUDIT-REPORT.md) | خريطة نظام التصميم وتدقيق الواجهة |
| [**PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md**](./PREMIUM-UI-UX-PROGRAM-PHASES-0-10.md) | برنامج واجهة/تجربة مرتبط بالتدقيقات أعلاه |
| [**nginx-dar-elkhebra-production.conf**](./nginx-dar-elkhebra-production.conf) | قالب vhost إنتاج (يشمل `/ping` من الحافة) |
| [**PERFORMANCE-DEPLOYMENT-MASTER.md**](./PERFORMANCE-DEPLOYMENT-MASTER.md) | نشر عالي الأداء: Redis، طوابير، **cron** (`schedule:run`)، wrk، شفاء اختياري |
| [**PRODUCTION-SERVER-SETUP.md**](./PRODUCTION-SERVER-SETUP.md) | إعداد VPS (nofile، PHP-FPM، Supervisor، **جدولة Laravel**) |
| [**VPS-GITHUB-DEPLOY-RUNBOOK.md**](./VPS-GITHUB-DEPLOY-RUNBOOK.md) | **نشر آمن:** SSH لـ GitHub، Secrets للـ Actions، مسار `/var/www/dar-elkhebra`، بدون tokens في الكود |
| [**ENV-LOCAL-VS-SERVER.md**](./ENV-LOCAL-VS-SERVER.md) | **محلي فقط ↔ سيرفر فقط:** `.env`، قوالب Git، مسح الكاش بعد النشر، ربط إصلاح صلاحيات HR |
| [**SSH-VPS-PRODUCTION-ACCESS.md**](./SSH-VPS-PRODUCTION-ACCESS.md) | **هوية SSH للـ VPS (إنتاج):** IP، المستخدم، **أي ملف مفتاح يعمل** (`id_ed25519`)، مقطع `config`، أوامر تحقق — **بدون** أسرار في Git |
| [**SCALING-HA-ARCHITECTURE.md**](./SCALING-HA-ARCHITECTURE.md) | **توسع وHA:** موازن NGINX/HAProxy، Redis/جلسات، `DB_READ_HOSTS`، k6، فشل منفرد |
| [**nginx/l7-load-balancer.example.conf**](./nginx/l7-load-balancer.example.conf) | موازن طبقة 7 لعدة عقد تطبيق |
| [**haproxy/app-lb.example.cfg**](./haproxy/app-lb.example.cfg) | مثال HAProxy + `httpchk` على `/api/health` |
| [**k6/scaling-ramp.js**](./k6/scaling-ramp.js) | اختبار حمل متدرج (100→500→1000 VUs) |
| [**scripts/post-deploy-smoke.sh**](./scripts/post-deploy-smoke.sh) | فحص سريع بعد النشر (`/up`, `/ping`) |
| [**scripts/health-watchdog.sh**](./scripts/health-watchdog.sh) + [**self-heal-lite.sh**](./scripts/self-heal-lite.sh) | cron: `curl` على `/api/health` ثم `queue:restart` ومسح كاش (بدون systemctl) |
| [**scripts/incident-snapshot.sh**](./scripts/incident-snapshot.sh) + [**incident-classify-hints.sh**](./scripts/incident-classify-hints.sh) | Phase 0 على VPS: لقطة نظام + تلميحات تصنيف OOM/FPM/DB/Redis |
| [**VALIDATION-CHECKLIST.md**](./VALIDATION-CHECKLIST.md) | قائمة تحقق صارمة + ربط `verify-production.sh` / `production:verify` |
| [**PROVE-PERFORMANCE-RUNBOOK.md**](./PROVE-PERFORMANCE-RUNBOOK.md) | إثبات الأداء ببيانات حقيقية (wrk) + روابط SRE |

للإنتاج العالي التحميل: راجع أيضاً `.env.example` و [`.env.production.example`](./.env.production.example).
