# Production Checklist — دار الخبرة CRM

## محاذاة المحيطات: محلي = GitHub = السيرفر (الكود)

| المصدر | ما يُتتبَّع في Git | ما لا يُرفَع أبداً |
|--------|---------------------|---------------------|
| المستودع (`main`) | التطبيق، الـ migrations، `package*.json`، `.env.example`، سكربتات النشر | — |
| الجهاز المحلي / السيرفر | نسخة من `.env.example` → ملف **`.env`** خاص بكل بيئة | **`.env`**, **`.env.production`** (أسرار، مضمون `.gitignore`) |

- **بعد كل `git pull` على السيرفر** نفّذ نفس سلسلة النشر (مثال): `composer install --no-dev`, `npm ci`, `npm run build`, `php artisan migrate --force`, ثم كاش Laravel — انظر `deploy-update.sh`.
- **الكاش المؤقت** (`storage/framework/*`, `bootstrap/cache/*.php` المُولَّد): يُمسَح بـ `php artisan optimize:clear`؛ لا تُعدَّل يدوياً للمطابقة بين البيئات.
- **الهدف**: نفس الـ commit على المحلي وعلى GitHub وعلى السيرفر؛ الاختلاف الوحيد المقصود هو **قيم `.env`** (APP_URL، DB، Redis، إلخ).

## ✅ ممنوع في الإنتاج

- **لا نفق SSH** لـ MySQL — استخدم اتصالاً مباشراً (`DB_HOST=62.72.23.5`, `DB_PORT=3306`).
- **لا خادم Vite للتطوير** — لا تشغّل `npm run dev`؛ استخدم `public/build` فقط مع `VITE_USE_BUILD=true`.
- **لا وضع تصحيح** — `APP_DEBUG=false`, `LOG_LEVEL=warning` أو `error`.

## 1. Frontend

- وجود مجلد `public/build/` (تنفيذ `npm run build` على السيرفر أو في CI).
- في `.env`: `VITE_USE_BUILD=true`.

## 2. قاعدة البيانات

- اتصال مباشر:
  - `DB_HOST=62.72.23.5`
  - `DB_PORT=3306`
- التأكد من أن MySQL يسمح بالاتصال عن بُعد (`bind-address` و firewall).

## 3. Laravel بعد النشر

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 4. الأداء (Redis)

- كاش وجلسات وطابور عبر Redis:
  - `CACHE_STORE=redis`
  - `SESSION_DRIVER=redis`
  - `QUEUE_CONNECTION=redis`
- تشغيل عامل الطابور: `php artisan queue:work redis --tries=3`

## 5. السيرفر

- nginx + php-fpm (انظر `deploy/` و `deployment/`).
- صلاحيات كتابة على `storage/` و `bootstrap/cache/`.

## التحقق من الصحة

- HTTP 200 على الصفحة الرئيسية.
- عدم ظهور أخطاء أصول (لا طلبات لـ 5173).
- اتصال قاعدة البيانات يعمل بدون نفق.
- مسارات فحص التطبيق (مثلاً `/health`, `/health/db`) — انظر [`deployment/RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md`](deployment/RESILIENCE-AND-FAILURE-PREVENTION-REPORT.md).
- شهادة أداء الحافة و`wrk` وميثاق الأداء أولاً: [`deployment/FINAL-PERFORMANCE-CERTIFICATION.md`](deployment/FINAL-PERFORMANCE-CERTIFICATION.md) · [`deployment/PERFORMANCE-FIRST-SRE-CHARTER.md`](deployment/PERFORMANCE-FIRST-SRE-CHARTER.md).
