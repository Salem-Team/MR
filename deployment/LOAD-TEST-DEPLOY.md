# Load Test & Deploy Checklist

دليل تنفيذ اختبار الحمل ونشر الفرونت اند والإنتاج.

---

## 1. Frontend (Vue/Inertia/Vite)

### البناء للإنتاج
```bash
npm ci
npm run build
```
- المخرجات في `public/build/` (manifest + assets).
- تأكد أن `.env` يحتوي `VITE_USE_BUILD=true` في الإنتاج.

### أحجام الـ chunks (مرجع)
بعد `npm run build` راجع المخرجات:
- **main-*.js** — نقطة الدخول (يُفضّل <500 KB).
- **vendor-*.js** — كبير؛ يُحمّل عند الحاجة.
- **vuetify-*.js**, **charts-*.js**, **maps-*.js** — تُحمّل حسب الصفحة (lazy).

إذا ظهر تحذير `chunk size > 800 kB` يمكن:
- تقليل `chunkSizeWarningLimit` مؤقتاً أو
- تقسيم إضافي في `vite.config.js` → `manualChunks` أو استيراد ديناميكي للصفحات الثقيلة.

### التحقق بعد النشر
- فتح الموقع وتحميل صفحة تسجيل الدخول والـ dashboard.
- فتح أدوات المطور (Network): عدم وجود 404 لملفات `build/assets/*`.

---

## 2. Load Testing (اختبار الحمل)

### تثبيت الأدوات (Ubuntu)
```bash
# Apache Bench
sudo apt install -y apache2-utils

# wrk (موصى به)
sudo apt install -y wrk
```

### أوامر الاختبار
استبدل `https://your-domain.com` بعنوان الموقع الفعلي.

```bash
# 10 آلاف طلب، 1000 اتصال متزامن (Apache Bench)
ab -n 10000 -c 1000 https://your-domain.com/

# 12 خيط، 500 اتصال، 30 ثانية (wrk)
wrk -t12 -c500 -d30s https://your-domain.com/

# 12 خيط، 1000 اتصال، 30 ثانية
wrk -t12 -c1000 -d30s https://your-domain.com/
```

### ما يُقاس
- **Requests/sec** — عدد الطلبات في الثانية.
- **Latency** — متوسط/أقصى زمن استجابة (ms).
- **Non-2xx / Errors** — يجب أن تكون 0 أو قليلة جداً (مثلاً 429 عند تجاوز حد المعدل مقبول).

### معايير النجاح
- لا أخطاء 500.
- عدم ارتفاع زمن الاستجابة بشكل مستمر (مثلاً p95 < 1s أو حسب SLA).
- عدم تعطل الخادم أو إعادة تشغيل PHP-FPM/ Nginx.

---

## 3. اختبار محلي (بدون HTTP)
من جذر المشروع:
```bash
php deployment/stress-test-local.php 50
```
- يرسل طلبات عبر نواة Laravel مباشرة.
- 429 متوقعة بعد تجاوز حد الـ web throttle.
- الخروج 1 فقط عند وجود 5xx أو استثناء.

---

## 4. التحقق من النشر (على السيرفر)
```bash
cd /var/www/dar-elkhebra-crm
chmod +x deployment/verify-production.sh
./deployment/verify-production.sh https://your-domain.com
```
- يتحقق من: Nginx، PHP-FPM، Laravel cache، Redis، زمن الاستجابة، (wrk إن وُجد)، وسجلات الأخطاء.
- كود خروج 0 = نجاح الفحوصات الحرجة.

---

## 5. قائمة النشر السريعة

| الخطوة | الأمر / الإجراء |
|--------|------------------|
| 1 | `git pull` (أو نسخ الملفات) |
| 2 | `composer install --no-dev` |
| 3 | `npm ci && npm run build` |
| 4 | `php artisan migrate --force` (إن لزم) |
| 5 | `php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache` |
| 6 | إعادة تشغيل عمال الطابور: `sudo supervisorctl restart laravel-worker:*` |
| 7 | التحقق: `./deployment/verify-production.sh https://your-domain.com` |
| 8 | اختبار حمل: `wrk -t12 -c500 -d30s https://your-domain.com/` |

---

## 6. مراجع إضافية
- **توسيع الإنتاج:** `deployment/PRODUCTION-SCALING.md`
- **الطابور، المعدل، الاستثناءات، Supervisor:** `deployment/QUEUE-RATE-EXCEPTIONS-SUPERVISOR.md`
