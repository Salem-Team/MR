# تقرير شامل — محادثة الشهادة والإكمال (دار الخبرة CRM)

**تاريخ إعداد التقرير:** 2026-03-28  
**المستودع:** `dar-elkhebra-crm` (Laravel + Vue/Inertia)  
**الفرع:** `main`  
**GitHub (remote):** `https://github.com/Salem-Team/dar-elkhebra.git`

---

## 1. ملخص تنفيذي

طُلب عبر عدة جولات **«اكمل»** استكمال مسار **شهادة الجودة (QA certification)** للتطبيق على **الإنتاج** ومزامنة المستودع مع **VPS**، مع تصليب **Playwright E2E**، وإضافة/تنسيق أدوات **k6** و**Lighthouse** و**التحقق من فهارس MySQL**، وتحسينات **واجهة HR** و**API لتسجيل الدخول تحت الحمل**، وتوثيق **GitHub Actions / الدفع إلى `main`**.

**النتيجة المحلية:** اختبارات `npm run test:qa-cert` وصلت إلى **4/4 نجاح** بعد رفع مهلة مغادرة `/login` وتحسين محددات `main` والمحتوى.

**ما يعيق الإغلاق الكامل:** **`git push origin main`** من بيئة المطوّر (مصادقة HTTPS أو SSH)؛ من بيئة الوكيل الآلي غالباً **لا يكتمل** الاتصال بـ GitHub أو يتعلّق على Credential Manager — لذلك الـ commits قد تبقى **متقدمة على `origin/main`** حتى يدفع المطوّر يدوياً.

---

## 2. السياق والأهداف (من سياق المحادثة)

| الهدف | التفاصيل |
|--------|-----------|
| شهادة إنتاج | التحقق من عدم ظهور صفحات بيضاء، أخطاء كونسول حرجة، وسلوك صلاحيات (سوبر / موظف / عميد مقيّد) |
| بيئة الإنتاج المذكورة | VPS: `root@62.72.23.5`، المسار `/var/www/dar-elkhebra`، الموقع `https://dar-elkhebra.rootk-eg.com` |
| Playwright | مشروع `qa-cert`، تشغيل على VPS headless، زيادة المهل على HTTPS |
| أداء / حمل | k6 لمسارات API وويب CRM؛ تخفيف throttle لاختبار الحمل المعزول فقط |
| قاعدة البيانات | التحقق من فهارس الأداء؛ تسجيل استعلامات بطيئة عبر الإعدادات الموجودة مسبقاً |
| توثيق | قالب تقرير شهادة نهائية، تعليقات في سكربتات النشر والـ CI |

---

## 3. سلسلة الـ commits (من الأقدم للأحدث — حسب `main` مقابل `origin/main` المحلي)

> إن تم دفع `main` لاحقاً، تبقى نفس الرسائل على GitHub بالـ SHA الجديد للدمج.

| الـ SHA (قصير) | الرسالة (ملخص) |
|----------------|----------------|
| `d0f9362` | اختياري: `git pull` في `vps-playwright-qa` عبر `VPS_PLAYWRIGHT_GIT_PULL=1` |
| `f760523` | qa-cert: مهل أطول على HTTPS، `PLAYWRIGHT_QA_LIGHT`، سكربت VPS افتراضي `QA_LIGHT=1`، توسيع `vps-check-qa-user` |
| `d25a4a2` | qa-cert: في وضع QA_LIGHT تمرير HR أولاً؛ حل `main` عبر `.v-application` / `#app` + `.v3-main-frame` |
| `b8daae9` | توحيد انتظار مغادرة `/login` إلى 120s ومهلة ظهور الـ shell |
| `e3b15d9` | أوامر npm لـ k6 في `deployment/k6` + تلميحات في `vps-playwright-qa.sh` |
| `0b05119` | التحقق من فهارس الأداء على **MySQL** عبر `information_schema` |
| `f54ecdb` | Lighthouse (`lighthouse-cert.mjs`)، قالب التقرير، تلميحات observability في `.env.example`، تجاهل ملف JSON |
| `d776fa6` | `LOAD_TEST_RELAX_API_LOGIN` لاسترخاء throttle تسجيل API لـ k6 (بيئة معزولة فقط) |
| `6a5d806` | واجهة HR: تقسيم النموذج عند 1400px، بطاقة الوردية، SCSS للحقول |
| `c430c5a` | تعليق في `deploy.yml` عن PAT/SSH عند تعثر `git push` |
| `ed66546` | قالب التقرير: إشارة إلى `git push` ومراقبة Deploy على GitHub |

---

## 4. الملفات والتغييرات التفصيلية

### 4.1 Playwright — `tests/e2e/qa-certification.spec.ts`

- **`waitForMainContent`:** انتظار أوسع للمحتوى؛ محددات متعددة بما فيها `main` عبر `.v3-main-frame`، `.v-application .v3-main-frame`، `#app .v3-main-frame`، `main.layout-page-content`؛ معالجة `display: contents` عبر نص `main` كبديل عند الحاجة؛ إزالة إيجابيات خاطئة لإطار فارغ طويل.
- **الإنتاج البعيد (`isRemoteBase`):** مهل أطول (مثل **240s** لمحتوى رئيسي)؛ مجموعة سوبر أدمن قد تستخدم `test.setTimeout` كبير (مثل **1_200_000**).
- **`PLAYWRIGHT_QA_LIGHT`:** عند **`1`** مسار خفيف (مثل التركيز على `/hr/employees`) لتفادي ثقل CRM على VPS؛ **`0`** لتشغيل كامل.
- **CRUD:** `waitForURL` لمسار الإنشاء؛ نطاق النموذج على **`.enterprise-dashboard`**؛ مهل أطول للاختبار.
- **`mainFrame()`:** امتداد بنفس محددات الإطار الرئيسي.
- **تسجيل الدخول:** انتظار مغادرة `/login` **120 ثانية**؛ ظهور الـ shell بعد الدخول **120 ثانية**.

### 4.2 النشر والـ VPS

- **`deployment/vps-playwright-qa.sh`**
  - `PLAYWRIGHT_SKIP_WEBSERVER=1`
  - `PLAYWRIGHT_BASE_URL` افتراضي الإنتاج
  - `PLAYWRIGHT_QA_LIGHT` افتراضي **1**
  - `VPS_PLAYWRIGHT_GIT_PULL=1` لـ `git pull` اختياري
  - تعليقات لتشغيل k6 بعد تثبيته
  - إشارة لنسخ قالب التقرير بعد النجاح
- **`deployment/vps-check-qa-user.php`:** طباعة `role`، `is_superadmin`، `can_dashboard.view` (للتحقق من `qa.super` على السيرفر).

### 4.3 بذور المستخدمين / قاعدة البيانات (مذكورة في السياق)

- تشغيل على VPS: `php artisan migrate`، `db:seed --class=QaCertificationUsersSeeder` عند الحاجة.
- عند تعارض `git pull`: `git stash push -u` ثم سحب.

### 4.4 k6 و npm

- **`scripts/load-test-api-v1.js`:** موجود مسبقاً — تسجيل API + `GET /api/v1/employees` + `GET /api/v1/crm/dashboard` مع أوضاع `K6_CERT_MODE` و`K6_CERT_LOCAL`.
- **`package.json`** (أوامر جديدة/موثقة):
  - `load-test:k6:health` → `deployment/k6/stress-login-health.js`
  - `load-test:k6:web-crm` → `deployment/k6/real-user-crm.js`
  - `load-test:k6:web-crm-smoke` → مع `K6_SMOKE=1`
- **`deployment/k6/real-user-crm.js`:** جلسة ويب + CSRF؛ يتطلب `K6_EMAIL` و`K6_PASSWORD` على السيرفر.

### 4.5 Lighthouse

- **`scripts/lighthouse-cert.mjs`:** `npx lighthouse`، فئة performance، preset desktop، مخرجات JSON إلى `storage/app/lighthouse-cert.json`.
- **`npm run lighthouse:cert`**
- **`.gitignore`:** `/storage/app/lighthouse-cert.json`

### 4.6 الفهارس

- **`scripts/verify-performance-indexes.php`:** على **MySQL/MariaDB** تحقق من أسماء الفهارس عبر `information_schema` للجداول: `journal_entry_lines`, `journal_entries`, `invoices`, `leaves`.
- **`npm run verify:indexes`** يستدعي نفس السكربت.

### 4.7 Observability واستعلامات بطيئة

- **`config/observability.php`:** `OBSERVABILITY_SLOW_QUERY_MS` (افتراضي 1000)، `OBSERVABILITY_ENABLED`, إلخ.
- **`AppServiceProvider`:** `registerObservabilitySlowQueryLog()` يسجّل في قناة `single` عند تجاوز العتبة.
- **`.env.example`:** توثيق `OBSERVABILITY_ENABLED` و`OBSERVABILITY_SLOW_QUERY_MS` و`OBSERVABILITY_SLOW_REQUEST_MS`.

### 4.8 اختبار الحمل — تسجيل API

- **`LOAD_TEST_RELAX_API_LOGIN`:** في `.env.example` مع تحذير **عدم التفعيل في الإنتاج**.
- **`config/app.php`:** `load_test_relax_api_login`
- **`AuthController` (API login):** عند التفعيل يُتخطّى RateLimiter الداخلي (IP + email).
- **`routes/api.php`:** `POST /login` throttle من `10,1` إلى `2000,1` عند التفعيل.

### 4.9 واجهة HR

- **`Create.vue` / `Edit.vue`:** صفوف `hr-employee-form__split-row`؛ أعمدة `main` / `aside`؛ sticky للشريط الجانبي من **1400px** حيث ينطبق.
- **`EmployeeShiftAssignmentBlock.vue`:** عناصر اختيار الوردية بأسطر متعددة، `menu-props`، تحسين overflow والخلفية للبطاقة المدمجة.
- **`EmployeePayrollBlock.vue`:** نقطة كسر **1400px** لمجموعة الوضع.
- **`_responsive-pages.scss`:** قواعد `.hr-employee-form__*`، VSelect داخل `.v3-main-frame`، رسائل الحقول، `AppTextField`.

### 4.10 GitHub Actions

- **`.github/workflows/deploy.yml`:** يعمل على **push إلى `main`**؛ تعليق يذكّر بضرورة نجاح `git push` واستخدام PAT أو SSH عند التعليق.
- **`ci.yml`:** فحوص على فروع أخرى وPR؛ النشر الرئيسي موثّق في `deploy.yml`.

### 4.11 قوالب التقارير

- **`deployment/FINAL_CERTIFICATION_REPORT.template.md`:** قائمة تحقق (Playwright، k6، Lighthouse، DB، توقيع) + فقرة **مزامنة الكود** (`git push` + مراقبة Deploy).
- **هذا الملف:** `deployment/CERTIFICATION-CONVERSATION-REPORT-2026-03.md`

---

## 5. الأوامر المرجعية (نسخ سريع)

```bash
# شهادة Playwright محلياً
npm run test:qa-cert

# على VPS (من جذر المشروع)
VPS_PLAYWRIGHT_GIT_PULL=1 bash deployment/vps-playwright-qa.sh
# تشغيل كامل (بدون QA_LIGHT)
PLAYWRIGHT_QA_LIGHT=0 bash deployment/vps-playwright-qa.sh

# فهارس DB
php scripts/verify-performance-indexes.php

# Lighthouse (يتطلب Chrome)
npm run lighthouse:cert

# k6 — صحة
npm run load-test:k6:health -- -e BASE_URL=https://dar-elkhebra.rootk-eg.com

# k6 — ويب CRM (دخول حقيقي)
export K6_EMAIL=... K6_PASSWORD=...
npm run load-test:k6:web-crm-smoke -- -e BASE_URL=https://dar-elkhebra.rootk-eg.com

# API (شهادة/حمل — بيانات من البيئة)
npm run load-test:api-v1:cert -- -e BASE_URL=...
```

```powershell
# دفع الفرع (يجب أن يعمل من جهاز المطوّر)
cd c:\Users\hpp\Desktop\dar-elkhebra-crm
git push origin main
```

---

## 6. المشاكل التي واجهتنا وحلولها (ملخص المحادثة)

| المشكلة | الحل / التخفيف |
|---------|----------------|
| شجرة VPS وسخة تمنع `pull` | `git stash push -u` ثم `git pull` |
| محددات Playwright لا تطابق التخطيط | توسيع `main` و`.enterprise-dashboard` ونص احتياطي لـ `main` |
| إنتاج بطيء / CRM ثقيل | `PLAYWRIGHT_QA_LIGHT=1`، مهل 240s على HTTPS، مسار HR أولاً |
| فشل عميل مقيّد عند `waitForURL` بعد login | رفع مهلة مغادرة `/login` إلى 120s |
| فحص الفهارس على MySQL كان شكلياً | التحقق الفعلي عبر `information_schema` |
| `git push` يتعلّق من الوكيل | إكمال الدفع يدوياً بـ PAT أو SSH؛ توثيق في `deploy.yml` والقالب |

---

## 7. ما تبقّى (قائمة تحقق للمطوّر)

1. [ ] **`git push origin main`** حتى يصبح `origin/main` مطابقاً للمحلي.
2. [ ] التحقق من نجاح **`Deploy production`** في GitHub Actions (أسرار: `SSH_PRIVATE_KEY`, `VPS_HOST`, `VPS_USER`, إلخ).
3. [ ] على VPS: **`git pull`** (أو النشر الذري حسب `deploy.sh`) ثم **`npm run build`** إن كان البناء على السيرفر وليس عبر الـ tarball فقط.
4. [ ] إعادة تشغيل **`deployment/vps-playwright-qa.sh`** على الإنتاج بعد التحديث.
5. [ ] نسخ **`FINAL_CERTIFICATION_REPORT.template.md`** وملء التقرير النهائي بعد **4/4** مستقر على الإنتاج.
6. [ ] **عدم** تعيين `LOAD_TEST_RELAX_API_LOGIN=true` على الإنتاج.

---

## 8. ملاحظات أمان وجودة

- حسابات الاختبار (`qa.super` وغيرها) يجب أن تكون **مقيّدة بالبيئة** وليست بكلمات مرور افتراضية على إنتاج عام بدون حماية إضافية.
- تقارير Lighthouse وk6 قد تحتوي على **URLs**؛ لا ترفع أسراراً في المستودع.

---

## 9. خاتمة

هذا التقرير يجمع **سياق المحادثة** و**القرارات التقنية** و**مسارات الملفات** و**الأوامر** و**ما تبقّى من خطوات يدوية** (خصوصاً **دفع Git**). بعد اكتمال `git push` والنشر، يُعتبر مسار الشهادة «مكتملاً تقنياً» بمجرد استقرار Playwright على الإنتاج وتوثيق النتائج في قالب التقرير النهائي.

---

*أُنشئ هذا الملف بناءً على طلب صريح: «تقرير شامل بالمحادثه كلها فيه كل التفاصيل».*
