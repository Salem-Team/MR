# تقرير احترافي — CI/CD، أصول الواجهة (Vite/CSS)، وتوحيد البيئات

**المشروع:** Dar-Elkhebra CRM  
**المستودع:** `https://github.com/Salem-Team/dar-elkhebra`  
**التاريخ:** 2026-03-22  
**النطاق:** خط أنابيب GitHub Actions، تشخيص عدم تحميل CSS/JS محلياً، توافق Local / GitHub / VPS

---

## 0) تنبيه أمني (إلزامي)

- **لا تُرسل Personal Access Token (`ghp_…`) أو مفاتيح SSH في الدردشة أو تُلصقها في المستودع.**
- إن وُضِع توكن في محادثة: **ألغِه فوراً** من GitHub وأصدر توكنًا جديدًا بأقل صلاحيات، واحفظه في **GitHub → Settings → Secrets and variables → Actions** فقط.
- النشر يتم عبر **مفتاح SSH للنشر** (`SSH_PRIVATE_KEY` في Secrets) وليس عبر لصق التوكن في أوامر `git` على السيرفر.

---

## 1) ملخص تنفيذي

| البند | الحالة |
|--------|--------|
| **مصدر الحقيقة للكود** | فرع `main` على GitHub |
| **CI** | `.github/workflows/ci.yml` — اختبارات PHP + بناء `npm run build` + composer audit |
| **CD** | `.github/workflows/deploy.yml` — بعد نجاح CI على `main`، SSH إلى VPS وتشغيل `deploy.sh` |
| **سبب شائع لعدم تحميل CSS محلياً** | فتح التطبيق على `127.0.0.1:8000` بينما سكربتات Vite كانت تشير إلى `localhost:5173` (أصل مختلف + CSP/CORS) |
| **الإصلاح المطبق في الكود** | مطابقة أصل Vite مع `host` الطلب أو `VITE_DEV_ORIGIN` + Vite يستمع على كل الواجهات + CSP محلي يدعم المنفذين |

---

## 2) تشخيص جذري — لماذا «الـ CSS لا يعمل» محلياً؟

1. **`VITE_USE_BUILD=false` وعدم تشغيل `npm run dev`**  
   → لا يوجد `public/hot` ولا `public/build/manifest.json` صالح → الصفحة بدون حزم.

2. **`npm run dev` يعمل لكن المتصفح يفتح `http://127.0.0.1:8000`**  
   → الروابط القديمة كانت `http://localhost:5173/...` → المتصفح يعاملها كأصل مختلف؛ قد تُحظر من CSP أو تفشل الجلسة/HMR.

3. **لم يُنفَّذ `npm run build` على الإنتاج**  
   → `manifest.json` أو ملفات `public/build` ناقصة → Laravel لا يحقن الأصول.

4. **`APP_URL` لا يطابق الموقع الفعلي (http/https، دومين، منفذ)**  
   → روابط الأصول أو Ziggy/Inertia قد تختلف بين البيئات.

---

## 3) إصلاحات مُطبَّقة في المستودع (هذا الالتزام)

| الملف | التغيير |
|--------|----------|
| `vite.config.js` | `server.host`: الاستماع على كل الواجهات افتراضياً (`true`) ما لم يُضبط `VITE_DEV_SERVER_HOST=localhost`؛ ضبط `hmr` عبر `VITE_HMR_HOST` عند الحاجة. |
| `resources/views/app.blade.php` | في وضع التطوير بدون build/hot: أصل Vite = `VITE_DEV_ORIGIN` أو `scheme + host الطلب + :5173`؛ تصحيح `@@vite/client` لتفادي تعارض Blade مع `@vite`. |
| `app/Http/Middleware/SecurityHeaders.php` (local CSP) | السماح بـ `localhost:5173` **و** `127.0.0.1:5173` في `script-src` / `connect-src`. |
| `config/cors.php` | إضافة أصول Vite لكل من `127.0.0.1:5173` و`localhost:5173`. |
| `.env.example` | توثيق `VITE_USE_BUILD`، `VITE_DEV_ORIGIN`، `VITE_DEV_SERVER_HOST`، `VITE_HMR_HOST`. |
| `.github/workflows/ci.yml` | `workflow_dispatch` + `concurrency` لمنع تشغيلات CI متزاحمة. |

---

## 4) خط أنابيب CI/CD (الوضع الحالي)

### 4.1 CI (`ci.yml`)

**عند:** `push` / `pull_request` على `main` | `master` | `develop`، أو تشغيل يدوي.

1. Checkout  
2. PHP 8.2 + `composer install`  
3. `.env` من `.env.example` + `key:generate` + SQLite + `migrate` + `permissions:sync`  
4. **`php artisan test`**  
5. Job منفصل **build**: Node 20 + `npm ci` + **`npm run build`** (مع `VITE_USE_BUILD=true`)

### 4.2 Deploy (`deploy.yml`)

**عند:** اكتمال workflow **CI** بنجاح على `main`، أو `workflow_dispatch`.

**Secrets المطلوبة في GitHub:**

| Secret | المعنى |
|--------|--------|
| `REMOTE_HOST` | مثال: IP أو دومين السيرفر |
| `REMOTE_USER` | مستخدم SSH (يفضّل غير root لاحقاً) |
| `SSH_PRIVATE_KEY` | المفتاح الخاص لنشر آمن |

**على السيرفر:** المتغير `DEPLOY_PATH` في الـ workflow مضبوط على `/var/www/dar-elkhebra` — يجب أن يطابق مسار التطبيق الفعلي (على سيرفر مشترك: لا تلمس مشاريع أخرى).

**ما ينفّذه `deploy.sh` (ملخص):**  
`git fetch` + `reset --hard origin/main` → `composer install --no-dev` → `npm ci` → `npm run build` → `migrate` → `permissions:sync` → كاش Laravel → إعادة تحميل PHP-FPM/nginx → `production:verify` (إن وُجد).

---

## 5) تدفق العمل الموصى به لتوحيد Local = GitHub = VPS

### محلياً (مطور)

```bash
git status
git pull origin main
# للتطوير مع HMR:
# في .env: APP_ENV=local, VITE_USE_BUILD=false
npm install
npm run dev
# في طرفية أخرى:
php artisan serve --host=127.0.0.1 --port=8000
# افتح نفس الـ host في المتصفح (مثلاً http://127.0.0.1:8000)
```

أو بدون Vite (مثل الإنتاج):

```bash
VITE_USE_BUILD=true npm run build
php artisan serve --port=8000
```

### رفع إلى GitHub (بدون تسريب أسرار)

```bash
git add -A
git commit -m "fix: vite dev origin alignment + CI concurrency + CSP/cors for 127.0.0.1"
git push origin main
```

استخدم **SSH remote** (`git@github.com:Salem-Team/dar-elkhebra.git`) أو **Git Credential Manager** — لا تضع `ghp_` في عنوان remote.

### VPS

- لا تعدّل الكود يدوياً؛ النشر عبر **GitHub Actions** أو تشغيل `deploy.sh` بعد `git reset --hard origin/main` كما في السكربت.
- احتفظ بنسخة احتياطية من `.env` و`storage/app` قبل أي `reset`.

---

## 6) التحقق بعد النشر (الواجهة والأداء)

| فحص | توقع |
|-----|------|
| View Source / Network | طلبات `*.css` و`*.js` من `/build/assets/...` بنجاح 200 |
| `public/build/manifest.json` | موجود ومحدّث |
| Hard refresh | Ctrl+Shift+R لتفادي كاش قديم |
| `GET /api/health` | JSON سليم (حسب إعداداتكم) |

**أداء (k6):** نفّذ من السيرفر أو من CI staging ضد URL الإنتاج؛ سجّل `http_req_failed` وp95. (مسارات عينة تحت `deployment/k6/` إن وُجدت.)

---

## 7) النتيجة النهائية (المطلوب تحقيقها)

- **واجهة متسقة:** نفس مسار الأصول في التطوير (مع Vite) والإنتاج (build).  
- **CI/CD:** كل دمج إلى `main` يمرّ بالاختبار والبناء؛ النشر تلقائي بعد النجاح.  
- **لا انحراف:** السيرفر = `origin/main` + `.env` و`storage` فقط كحالة خاصة.

---

## 8) ما لم يُنفَّذ آلياً من الوكيل (قيود آمنة)

- لم يُنفَّذ **دفع Git** أو **SSH للإنتاج** من بيئة Cursor (أسرار المستخدم + سياسة عدم تنفيذ عمليات إنتاج بتوكنات مكشوفة).  
- يُكمِل المشغّل الخطوات أعلاه من جهازه بعد **إبطال أي توكن مُسرَّب** وضبط **Secrets** في GitHub.

---

*نهاية التقرير.*
