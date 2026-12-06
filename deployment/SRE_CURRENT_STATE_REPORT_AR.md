# تقرير الحالة الحالية — جاهزية الإنتاج SaaS (SRE / DevOps)

**التاريخ:** 2026-04-12  
**المشروع:** dar-elkhebra-crm (Laravel)  
**الغرض:** توثيق ما هو **مُنفَّذ في الكود** مقابل ما يبقى **ضبطاً على الخادم (VPS)** وقياساً على بيئة حقيقية (Nginx + PHP-FPM).

---

## 1. ملخص تنفيذي

| البند | الحالة في المستودع | ملاحظة |
|--------|---------------------|--------|
| مسار قراءة لوحة التحكم (snapshot v2) | **مُنفَّذ** | تسلسل: ذاكرة الطلب → Redis → صف DB → كاش التطبيق → حساب (مع قفل) |
| إعادة التحقق غير المتزامنة (stale-while-revalidate) | **مُنفَّذ** | وظيفة خلفية بعد الاستجابة عند تجاوز العمر |
| فصل Redis (كاش/جلسات vs طوابير) | **إعدادات** | عبر `config/database.php` + متغيرات البيئة |
| تقوية البنية (FPM / MySQL / Redis) | **وثائق + أمثلة** | لا تُطبَّق تلقائياً على VPS — راجع ملفات `deployment/` |
| نشر بدون توقف | **سكربت** | `deployment/scripts/deploy-zero-downtime.sh` |
| مراقبة وصحة `/api/health` | **مُنفَّذ** | وضع إنتاج افتراضي: `{ "status": "ok" }`؛ التوسيع اختياري |
| تنبيهات (Prometheus) | **مثال** | `deployment/monitoring/prometheus-alerts.example.yml` |
| اختبار حمل k6 (200→500→1000) | **سكربت جاهز** | النتائج تعتمد على **خادم الإنتاج/الستيجينغ** وليس `php artisan serve` |

**هدف الأداء (&lt;50ms لمسار snapshot ساخن):** ممكن نظرياً عند ضرب **Redis أو الذاكرة داخل الطلب** مع شبكة محلية سريعة؛ الرقم النهائي يُقاس بـ k6 على **PHP-FPM متعدد العمال** وليس خادم التطوير أحادي الخيط.

---

## 2. المرحلة 1 — كاش لقطات لوحة التحكم على مستويين (سريع جداً)

### ما المطلوب؟
`طلب → ذاكرة (نفس الطلب) → Redis → قاعدة البيانات → حساب`

### ما المُنفَّذ؟

1. **ذاكرة داخل الطلب (Request memo)**  
   - الصنف: `App\Services\Dashboard\DashboardFullSnapshotTieredCache`  
   - المفتاح: `dashboard_full_v2_memo.{sha256(cacheKey)}` على `Request::$attributes`  
   - يمنع تكرار قراءة Redis/DB لنفس المفتاح **ضمن طلب HTTP واحد**.

2. **Redis (مخزن مخصص)**  
   - متجر الكاش: `dashboard_snapshot` في `config/cache.php`  
   - مفتاح Redis: `dsnap_v2:{sha256(cacheKey)}` مع حمولة `{ payload, stored_at }`  
   - TTL: `DASHBOARD_SNAPSHOT_TIER_TTL` (افتراضي 45 ثانية في الإعدادات).

3. **قاعدة البيانات**  
   - `DashboardSnapshotService::findSnapshotRow()` — الصف المخزَّن كمصدر حقيقة بعد انتهاء TTL الطبقة القصيرة.

4. **تسلسل القراءة في `DashboardService::getDashboardData()`**  
   - أولاً: الطبقة (memo + Redis) لـ **full v2** فقط.  
   - ثانياً: صف DB إن وُجد payload كامل v2.  
   - ثالثاً: لقطات قديمة جزئياً (سلوك legacy).  
   - رابعاً: `Cache::get` ثم قفل/حساب عند الفقدان.

**الملفات المرجعية:**  
`app/Services/Dashboard/DashboardFullSnapshotTieredCache.php`، `app/Services/DashboardService.php`، `config/dashboard.php`.

---

## 3. المرحلة 2 — السماح ببيانات «عتيقة قليلاً» + إعادة بناء غير متزامنة

### المطلوب؟
تقليل ذروات البرد (cold-start) دون إضافة حساب متزامن ثقيل على الطلب.

### المُنفَّذ؟

- **الإعداد:** `DASHBOARD_SNAPSHOT_SOFT_REVALIDATE_AFTER` (افتراضي **90** ثانية في `config/dashboard.php`).  
- **السلوك:** إذا عُرضت لقطة **قديمة** (حسب `computed_at` في DB أو `stored_at` في Redis) وتجاوزت العمر الحد، يُرسَل `RevalidateDashboardSnapshotJob` عبر **`afterResponse()`** — أي لا يؤخر استجابة المستخدم.  
- **التحديث المباشر (live):** ما زال عبر `RefreshDashboardLivePayloadJob` بعد الاستجابة عند تفعيل `DASHBOARD_SNAPSHOT_ASYNC_LIVE`.

**الملفات:** `app/Jobs/RevalidateDashboardSnapshotJob.php`، `maybeDispatchSoftRevalidate()` في `DashboardService`.

---

## 4. المرحلة 3 — فصل أدوار Redis

### المطلوب؟
Redis A: كاش + جلسات | Redis B: طوابير

### المُنفَّذ في الإعدادات؟

- في Laravel 11+: **`CACHE_STORE`** (وليس اسم `CACHE_DRIVER` فقط في القالب) — راجع `.env.example`.  
- **`SESSION_DRIVER=redis`** مع اختيار اتصال الجلسة: `SESSION_CONNECTION` يمكن أن يشير إلى اتصال `session` في `config/database.php`.  
- **`QUEUE_CONNECTION=redis`** يستخدم اتصال `queue` (`REDIS_QUEUE_CONNECTION` الافتراضي `queue`) منفصل منطقياً عن `cache`.

**متغيرات البيئة (موثّقة في `.env.example`):**  
`REDIS_CACHE_HOST`، `REDIS_QUEUE_HOST`، `REDIS_CACHE_DB`، `REDIS_QUEUE_DB`، واختياري `SESSION_CONNECTION` + `REDIS_SESSION_*`.

**ملاحظة تشغيلية:** يمكن تشغيل كل شيء على نفس العقدة مع **فهارس DB مختلفة**؛ لفصل الضغط الحقيقي استخدم **مثيل Redis ثانٍ** لـ `REDIS_QUEUE_HOST`.

---

## 5. المرحلة 4 — تقوية البنية (خارج التطبيق)

| المكوّن | أين التوجيه؟ | الحالة |
|---------|----------------|--------|
| PHP-FPM | `deployment/php-fpm/`، `deployment/scaling/php-fpm-three-pools.example.conf` | أمثلة — تُطبَّق يدوياً على VPS |
| MySQL | `deployment/performance/mysql.cnf`، `SRE_SAAS_RUNBOOK.md` | `slow_query_log`، `max_connections` — يدوي |
| Redis | نفس الدفتر | `maxmemory` + سياسة الإخلاء (مثل `volatile-lru` حسب المفاتيح) — يدوي |

لا يوجد في المستودع «تطبيق تلقائي» لهذه القيم على الخادم؛ ذلك مقصود (البنية تختلف حسب RAM والنوى).

---

## 6. المرحلة 5 — نشر شبه ذري مع إعادة تحميل لطيفة

**السكربت:** `deployment/scripts/deploy-zero-downtime.sh`

**الترتيب:**  
`git pull` → `composer install --no-dev` → `php artisan migrate --force` → `config:cache` + `route:cache` + `view:cache` → **`systemctl reload php-fpm`** → **`nginx -t` + reload nginx**.

**الاتساق:** بعد النشر، قد يختصر TTL الكاش اختلافاً قصيراً؛ لزيادة التحكم يُذكر في الدفتر استخدام `CacheKeyRegistry::dashboardVersion()` عند الحاجة.

---

## 7. المرحلة 6 — المراقبة والصحة

### مقاييس وطلبات بطيئة
- وسيط `ObservabilityRequestMetrics`، `LogSlowRequests`، إعدادات `config/observability.php` و `config/performance.php`.  
- خدمة `ObservabilityService` لتجميع أحداث وبطء الطلبات (حيث الجداول متوفرة).

### `/api/health`
- **في الإنتاج** وعند **`OBSERVABILITY_HEALTH_INDEX_EXTENDED=false`:** استجابة **مصغّرة** `{ "status": "ok" }` — مناسبة للموازنات والفحص السريع دون تسريب تفاصيل.  
- عند **`OBSERVABILITY_HEALTH_INDEX_EXTENDED=true`:** يمكن إرجاع حقول إضافية بما فيها `metrics` (عمق الطابور، ذاكرة Redis، اتصالات MySQL حيث ينطبق).

**ملف:** `app/Http/Controllers/Api/HealthController.php`

---

## 8. المرحلة 7 — التنبيهات

- جدول التعريفات في `deployment/SRE_SAAS_RUNBOOK.md`.  
- مثال قواعد Prometheus: `deployment/monitoring/prometheus-alerts.example.yml` (يحتاج تطابق أسماء المقاييس مع مُصدّرك).

---

## 9. المرحلة 8 — اختبار الحمل النهائي (k6)

**السكربت الرئيسي:** `deployment/k6/post-login-bottleneck-ramp.js`  
مراحل تصل إلى **1000 VU** مع طلبات محمية بـ `API_TOKEN` للوحة CRM.

**تحذير مهم:** تشغيل k6 ضد **`php artisan serve`** يعطي نتائج **غير صالحة للسعة** (خادم أحادي الخيط). القياس الصحيح: **Nginx + PHP-FPM + Redis + MySQL** كما في الإنتاج.

---

## 10. المرحلة 9 — استراتيجية التوسّع

موثّقة في:
- `deployment/SRE_SAAS_RUNBOOK.md` (قسم Phase 9)  
- `deployment/scaling/MULTI_INSTANCE_VPS.md`  
- `deployment/scaling/env.multi-instance.snippet`

تشمل: عدة عقد PHP خلف LB، Redis مركزي/مقسوم، نسخ قراءة MySQL (`DB_READ_HOSTS`).

---

## 11. المرحلة 10 — جدول التقرير النهائي (يُملأ من القياس)

| الحقل | القيمة الحالية في المستودع |
|--------|----------------------------|
| **سعة النظام (مستخدمون / طلب/ث)** | **غير مُقاسة هنا** — تُستخرج من k6 على الستيجينغ/الإنتاج |
| **الزمن p50 / p95 / p99** | **غير مُقاسة هنا** — من `http_req_duration` في k6 |
| **الاختناق** | يُحدد بعد القياس (غالباً FPM، MySQL، أو Redis تحت حمل مصدق) |
| **تغييرات البنية** | تُوثَّق بعد تطبيق ملفات FPM/MySQL/Redis على VPS |
| **الحالة النهائية** | **جاهزية برمجية عالية** + **تحقق تشغيلي** = قياس k6 + ضبط الخادم |

---

## 12. الخلاصة — مستوى الجاهزية

- **الطبقة التطبيقية:** مسار اللوحة يحترم التصميم الحالي (عدادات O(1)، سلاسل زمنية، لقطات v2، تحديثات حية غير متزامنة، hot users، LB متعدد العقد عبر الإعدادات).  
- **الطبقة التشغيلية:** تعتمد على تفعيل Redis في الإنتاج، فصل طوابير العمال، ضبط FPM/MySQL/Redis، وتشغيل k6 على بيئة مطابقة للإنتاج.

**التوصية:** بعد ضبط `.env` على VPS، شغّل:

```bash
BASE_URL=https://your-domain API_TOKEN=xxx k6 run deployment/k6/post-login-bottleneck-ramp.js
```

واملأ القسم 11 أرقاماً حقيقية، ثم راجع التنبيهات مقابل خط الأساس.

---

## 13. مراجع سريعة للملفات

| الموضوع | المسار |
|---------|--------|
| كاش الطبقات | `app/Services/Dashboard/DashboardFullSnapshotTieredCache.php` |
| منطق القراءة | `app/Services/DashboardService.php` |
| إعدادات اللوحة | `config/dashboard.php` |
| متجر كاش اللقطة | `config/cache.php` (`dashboard_snapshot`) |
| Redis | `config/database.php` |
| الصحة | `app/Http/Controllers/Api/HealthController.php` |
| النشر | `deployment/scripts/deploy-zero-downtime.sh` |
| دفتر SRE (إنجليزي) | `deployment/SRE_SAAS_RUNBOOK.md` |
