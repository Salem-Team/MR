# دليل قياس `wrk` — مسارات طبقة التطبيق (ما عدا `/api/health` الساكن)

**الغرض:** قياس **أداء PHP + Laravel** (قاعدة بيانات، كاش، RBAC، Sanctum) **بشكل منفصل** عن شهادة الحافة لـ **`/api/health`** في [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md).  
**التنفيذ:** يُفضّل على **VPS/staging** أو عبر **HTTPS** كما في الإنتاج؛ لا تشغّل ضغطاً عالياً على الإنتاج دون موافقة تشغيلية.

---

## 1) مستويات القياس (Tier)

| Tier | المسار (مثال) | ما يُقاس | ملاحظات |
|------|----------------|----------|---------|
| **A — حافة معتمدة** | `GET /api/health` | استجابة NGINX/كاش الحافة | موثّق في الشهادة (~80K RPS سيناريو معيّن). |
| **B — PHP خفيف** | `GET /api/health` (بدون preload حافة) أو `GET /api/health/detailed` | PHP + JSON؛ **detailed** يضرب DB + كاش فحص | `detailed` أثقل — مناسب لـ «هل يتحمل المكدس؟». |
| **C — مصادقة فقط** | `GET /api/v1/auth/user` + `Authorization: Bearer …` | Sanctum + تحميل مستخدم | منخفض التعقيد نسبياً؛ جاهز لمقارنة قبل/بعد تحسينات الجلسة/الكاش. |
| **D — أعمال CRM API** | `GET /api/v1/crm/dashboard` (أو `/api/crm/dashboard`) | RBAC + استعلامات لوحة | يتطلب صلاحية `finance.dashboard.view`؛ **مقيّد بـ throttle** (`120,1`) — توقّع **429** تحت ضغط عالٍ؛ استخدم `-c` منخفضاً أو رفع حد الاختبار على staging فقط. |

---

## 2) متطلبات

- `wrk` مثبّتاً على الجهاز الذي يشغّل الاختبار (غالباً نفس الـ VPS أو جهاز شبكة قريب).
- للـ **HTTPS**: استخدم عنوان الإنتاج أو staging كما في الشهادة (مثلاً `https://dar-elkhebra.rootk-eg.com`).
- متغيرات مثل `BASE` و`TOKEN` في الأمثلة أدناه — عوّضها بنفسك.

---

## 3) Tier B — بدون مصادقة

### 3.1 `detailed` (DB + cache checks)

```bash
export BASE="https://YOUR_DOMAIN"
wrk -t8 -c100 -d30s --latency "$BASE/api/health/detailed"
```

**تفسير سريع:** إذا ظهرت أخطاء 503 أو زمن استجابة مرتفع، راجع اتصال DB/Redis والحمل على PHP-FPM قبل إلقاء اللوم على RBAC.

### 3.2 `metrics` (ذاكرة العملية + حالة فرعية)

```bash
wrk -t8 -c100 -d30s --latency "$BASE/api/health/metrics"
```

---

## 4) Tier C — Sanctum (رمز ثابت لمدة الاختبار)

### 4.1 الحصول على `accessToken` (مرة واحدة — لا تُكرّر تحت الحمل)

تسجيل الدخول عبر API (JSON):

```bash
export BASE="https://YOUR_DOMAIN"
curl -sS -X POST "$BASE/api/v1/auth/login" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"email":"admin@demo.com","password":"admin"}' | jq -r '.accessToken'
```

احفظ الناتج في متغير (مثال):

```bash
export TOKEN="paste_plain_text_token_here"
```

> **أمان:** لا تلصق الرموز في تقارير عامة أو Git. استخدم حساباً تجريبياً على staging فقط.

### 4.2 `wrk` مع ترويسة Bearer

```bash
wrk -t8 -c100 -d30s --latency \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  "$BASE/api/v1/auth/user"
```

**قبل/بعد:** كرر نفس الأمر بعد نشر تحسينات RBAC/الكاش؛ ثبّت `BASE` و`TOKEN` و`-t/-c/-d` ليكون المقارنة عادلة.

---

## 5) Tier D — CRM (بحذر: throttle)

المسار محمي بـ `auth:sanctum` و`can:finance.dashboard.view` و`throttle:120,1`.

```bash
wrk -t4 -c20 -d30s --latency \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  "$BASE/api/v1/crm/dashboard"
```

إذا رأيت نسبة عالية من **429**، هذا **سلوك متوقع** من الـ throttle وليس بالضرورة «رgression» — راجع `config` أو بيئة staging لرفع الحد **للاختبار فقط**.

---

## 6) سكربت Lua اختياري (مسارات متعددة)

انظر [`performance-push/wrk-sanctum-mix.lua`](./performance-push/wrk-sanctum-mix.lua): عيّن `TOKEN` داخل الملف ثم:

```bash
wrk -t8 -c100 -d30s -s deployment/performance-push/wrk-sanctum-mix.lua "$BASE"
```

---

## 7) تسجيل النتائج (قالب موجز)

قالب جاهز للتعبئة (جدول + مكان لصق خام): **[`WRK-APP-LAYER-RESULTS-TEMPLATE.md`](./WRK-APP-LAYER-RESULTS-TEMPLATE.md)**

| التاريخ | المسار | wrk (t/c/d) | Req/s | أخطاء / 429 | ملاحظة (نشر/إصدار) |
|---------|--------|-------------|-------|-------------|---------------------|
| … | `/api/v1/auth/user` | 8/100/30s | … | … | … |

انسخ الصف إلى [`PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md) أو [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) (ملحق اختياري) عند توفر أرقام حقيقية.

---

## 8) روابط ذات صلة

- [`FINAL-PERFORMANCE-CERTIFICATION.md`](./FINAL-PERFORMANCE-CERTIFICATION.md) — شهادة `/api/health` و`/ping`.
- [`PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md`](./PERFORMANCE-SCALABILITY-ENHANCEMENT-REPORT.md) — تحسينات الطابور، الـ audit، RBAC.
- [`wrk-app-layer-benchmark.sh`](./wrk-app-layer-benchmark.sh) — تشغيل تلقائي لـ Tier B/C/D. **تشغيل من جذر المستودع:** `export BASE_URL=…` ثم `PHASE=tier-b bash deployment/wrk-app-layer-benchmark.sh` (لا يعتمد على `chmod +x`). بديل: `chmod +x deployment/wrk-app-layer-benchmark.sh` ثم `./deployment/wrk-app-layer-benchmark.sh`. لحفظ bit التنفيذ في Git بعد الاستنساخ: `git update-index --chmod=+x deployment/wrk-app-layer-benchmark.sh`.
- [`performance-push/README.md`](./performance-push/README.md) — سكربتات إضافية و`measure-and-report.php`.
