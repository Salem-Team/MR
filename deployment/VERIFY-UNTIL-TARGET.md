# التحقق حتى الوصول للهدف (Verify Until Target)

**مرجع البرنامج الشامل (15 مرحلة — منفَّذ/جزئي/حوكمة):** [`MASTER-SAAS-PROGRAM-REPORT.md`](./MASTER-SAAS-PROGRAM-REPORT.md) · **فهرس `deployment/`:** [`README.md`](./README.md) · **الأداء أولاً:** [`PERFORMANCE-FIRST-SRE-CHARTER.md`](./PERFORMANCE-FIRST-SRE-CHARTER.md) · **المرونة:** [`RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](./RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md) · **فوضى آمنة / استقرار:** [`SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md`](./SAFE-CHAOS-AND-STABILITY-TESTING-RUNBOOK.md) · **شفاء ذاتي (اختياري):** [`SELF-HEALING-SYSTEM-REPORT.md`](./SELF-HEALING-SYSTEM-REPORT.md) (`php artisan self-healing:run`) · **تدقيق نظام شامل:** [`COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md`](./COMPLETE-SYSTEM-AUDIT-MASTER-REPORT.md) · **سوق مصر/استثمار:** [`EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md`](./EGYPT-MARKET-INVESTMENT-READINESS-AUDIT.md)

## الهدف

- **سيرفر واحد:** ≥1000 طلب/ثانية، ≥1500 مستخدم متزامن، 0% أخطاء.
- **نظام موزع:** ≥5000 طلب/ثانية، ≥5000 مستخدم متزامن، عدم توقف.

---

## الحلقة (كرر حتى الوصول للهدف)

### 1) تشغيل التحقق المحلي (بدون wrk)

```bash
bash deployment/verify-and-meet-target.sh local
```

يفعل:

- مسح الكاش ثم بناء route ثم config + view + event cache (ترتيب مهم بعد المسح).
- تشغيل **اختبارات الدخان** (قائمة ملفات ثابتة: صحة API، `/ping`، إلخ) — انظر `verify-and-meet-target.ps1` / `.sh`.  
  *(تمت إزالة مجموعة PHPUnit `Critical` لأنها كانت تكرر ملفات موجودة في `Unit`/`Feature` وتشغّل كل اختبار مرتين.)*
- تشغيل stress-test-local (50 طلب) والتأكد من عدم وجود 5xx.

إن فشل أي خطوة: **صحح الكود أو الإعداد ثم أعد التشغيل**.

على السيرفر بعد النشر شغّل أيضاً:  
`php artisan production:verify --strict-drivers`  
للتأكد من أن Redis مستخدم للكاش والجلسة والطابور.

---

### 2) على السيرفر — تحقق من الأداء (wrk)

```bash
# بعد النشر على السيرفر (Nginx + PHP-FPM + Redis)
bash deployment/verify-and-meet-target.sh server http://127.0.0.1
# أو ضد الدومين/الـ LB:
bash deployment/verify-and-meet-target.sh server https://your-domain.com
```

السكربت يشغل `wrk -t12 -c400 -d30s .../ping` ويطبع RPS و Non-2xx.

**مسارات طبقة التطبيق (PHP / DB / Sanctum)** — منفصلة عن ضغط `/ping` وعن شهادة حافة **`/api/health`:**  
راجع **[`WRK-APP-LAYER-BENCHMARK-GUIDE.md`](./WRK-APP-LAYER-BENCHMARK-GUIDE.md)**، ثم على الـ VPS (بعد `chmod +x`):

```bash
export BASE_URL="https://staging-or-approved-host"
PHASE=tier-b ./deployment/wrk-app-layer-benchmark.sh
```

سجّل الأرقام في **[`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md)** لمقارنة قبل/بعد النشر.

- إن **RPS ≥ 1000** و **Non-2xx = 0** → الهدف (سيرفر واحد) محقق.
- إن لم يكن: انتقل للخطوة 3.

---

### 3) تصحيح ثم إعادة القياس (كرر 2–3 مرات أو أكثر)

| النتيجة           | الإجراء |
|-------------------|---------|
| RPS < 1000        | زيادة عمال PHP-FPM (max_children)، أو تفعيل OPcache، أو إضافة سيرفرات تطبيق (موزع). |
| Non-2xx > 0       | مراجعة سجلات Nginx/PHP؛ تقليل التزامن أو زيادة المهلات. |
| أخطاء Redis/Cache | التأكد من CACHE_STORE=redis و SESSION_DRIVER=redis و تشغيل Redis. |
| مهلات (timeout)   | زيادة request_terminate_timeout و proxy_read_timeout وعدد العمال. |

بعد كل تصحيح:

1. أعد نشر التغييرات أو إعادة تحميل الخدمات.
2. أعد تشغيل:  
   `bash deployment/verify-and-meet-target.sh server <BASE_URL>`
3. كرر حتى **RPS ≥ 1000** و **0% أخطاء** (وللنظام الموزع استخدم `load-test-distributed.sh` حتى 5000 req/s).

---

### 4) النظام الموزع (5000 req/s)

- استخدم إعداد الـ Load Balancer وعدة سيرفرات تطبيق (انظر `deployment/distributed/README-DISTRIBUTED.md`).
- شغّل اختبار الحمل الموزع:

```bash
./deployment/distributed/load-test-distributed.sh http://your-loadbalancer-url
```

- إن النتيجة أقل من 5000 req/s: أضف سيرفرات تطبيق أو زد العمال/الاتصالات ثم كرر الاختبار حتى الوصول للهدف.

---

## إثبات الأداء ببيانات حقيقية (Runbook)

لتشغيل **اختبار حمل فعلي على السيرفر** وجمع **CPU/RAM** واكتشاف الاختناقات:

- **`deployment/PROVE-PERFORMANCE-RUNBOOK.md`** — Phase 1: أوامر wrk (t16, c500/1000/2000, 60s)، Phase 2: جمع المقاييس (htop)، Phase 3: اكتشاف الاختناق (CPU/RAM/Redis/DB)، Phase 4: معالجة بناءً على البيانات، ثم اختبار المسارات الحقيقية، اختبار الفشل، حلقة الأداء، التقرير النهائي.
- **`deployment/run-real-load-test.sh [SERVER_IP]`** — يشغّل أوامر wrk الثلاثة ويملأ قسماً جاهزاً للتقارير (RPS، أخطاء، وتذكير بملء CPU/RAM من htop).
- **`deployment/WRK-APP-LAYER-BENCHMARK-GUIDE.md`** + **`deployment/wrk-app-layer-benchmark.sh`** — wrk على **`/api/health/detailed`**، **`/api/v1/auth/user`**، **`/api/v1/crm/dashboard`** (مع قيود الـ throttle). قالب نتائج: **`WRK-APP-LAYER-RESULTS-TEMPLATE.md`**.

---

## دفع النظام للحد الأقصى (قياس حقيقي)

لقياس **فعلي** وضبط حتى **≥1000 طلب/ثانية** و**0% أخطاء**:

- استخدم مجلد **`deployment/performance-push/`**: اختبار حمل متقدم (60 ثانية)، محاكاة مستخدم حقيقي، مراقبة CPU/RAM، ضبط PHP-FPM، تحليل DB وRedis، حلقة أداء، اختبار استقرار، وتقرير نهائي.
- ابدأ بـ: **`./deployment/performance-push/load-test-advanced.sh`** ثم **`performance-loop.sh`** حتى الوصول للهدف.

---

## ملخص القاعدة

**لا تتوقف حتى:**

- اختبارات Critical تمر (بما فيها `/ping`).
- لا 5xx في stress-test-local.
- على السيرفر: **≥1000 req/s** و **0% أخطاء** (سيرفر واحد)، أو **≥5000 req/s** (نظام موزع).

**كرر: تحقق → صحح → تحقق** حتى تصل للهدف.

---

## قائمة تكرار (مرة، مرتين، ثلاث…)

في كل دورة:

1. [ ] تشغيل `verify-and-meet-target.sh local` أو `verify-and-meet-target.ps1` (محلياً).
2. [ ] إن فشلت الاختبارات أو الـ stress: إصلاح ثم العودة للخطوة 1.
3. [ ] على السيرفر: `php artisan production:verify --strict-drivers` ثم `verify-and-meet-target.sh server <URL>`.
4. [ ] إن RPS < 1000 أو Non-2xx > 0: ضبط PHP-FPM/Nginx/Redis/OPcache أو إضافة سيرفرات، ثم العودة للخطوة 3.
5. [ ] عند الوصول لـ ≥1000 req/s و 0% أخطاء: الهدف محقق. للنظام الموزع كرر مع `load-test-distributed.sh` حتى 5000 req/s.

---

## PHPUnit — وقت التنفيذ (Windows / PHP CLI)

على بعض الأنظمة يكون **`max_execution_time` الافتراضي لـ PHP CLI = 60** (أو حدّ منخفض)، فيتوقف **`php artisan test`** أثناء `migrate:fresh` أو اختبارات طويلة برسالة مثل *Maximum execution time exceeded* في `Connection.php` — هذا **ليس بالضرورة خطأ في الاختبارات**.

**موصى به للسويت الكامل أو الجهاز البطيء:**

```bash
php -d max_execution_time=0 artisan test
```

أو سويت محدد:

```bash
php -d max_execution_time=0 artisan test --testsuite=Feature
php -d max_execution_time=0 artisan test tests/Feature/Finance/AccountingWorkflowTest.php
```

**PowerShell:** سكربت `deployment\verify-and-meet-target.ps1` يشغّل اختبارات الدخان بهذا الشكل تلقائياً.  
**Bash:** `deployment/verify-and-meet-target.sh` يستخدم نفس `-d max_execution_time=0` لخطوة الدخان.

ملاحظة: `phpunit.xml` يضبط `max_execution_time` داخل عملية PHPUnit، لكن حدّ **عملية PHP كلها** ما زال يطبّق على الـ CLI ما لم ترفعه كما فوق.

**ترتيب السيدر (Feature tests):** شغّل `UserSeeder` **قبل** `RolesAndPermissionsSeeder` حتى تُملأ `user_role` من عمود `users.role`؛ إن عُكِس الترتيب يبقى المستخدم بلا أدوار في الـ pivot فيفشل `can:dashboard.view` ويظهر **302** بدل **200**. يُستحسن `Cache::forget('app_permission_slugs')` بعد السيدر (انظر `LoginFlowTest` / `CriticalPathTest` / `LoginTest`).
