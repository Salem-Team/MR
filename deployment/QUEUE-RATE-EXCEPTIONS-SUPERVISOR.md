# Queue, Rate Limiting, Exception Handler, Supervisor

مرجع سريع لتكوين الطابور، تحديد المعدل، معالج الاستثناءات، وSupervisor.

---

## 1. Queue (الطابور)

### التكوين الحالي
- **الافتراضي:** `QUEUE_CONNECTION=sync` (التشغيل داخل الطلب).
- **للإنتاج:** ضع في `.env`:
  ```env
  QUEUE_CONNECTION=redis
  ```
  أو `QUEUE_CONNECTION=database` إذا لم يكن Redis متاحاً.

### الجداول
- `jobs` و `job_batches` و `failed_jobs` من migration: `0001_01_01_000002_create_jobs_table.php`.
- تشغيل الهجرات: `php artisan migrate`.

### ما يستخدم الطابور (ShouldQueue)
- **Listeners:** CreateInvoiceEntry, UpdateAccountBalances, CreateExpenseEntry, CreateCustodyEntry, CreatePayrollEntry, CreatePaymentEntry, CreateTripEntry, BroadcastNotificationSent.
- **Notifications:** SystemNotification, VerifyEmailNotification.
- **Mail:** ClientDebtMail, ContractMail.
- **Jobs:** NotifyUsersWithPermissionJob.

مع `QUEUE_CONNECTION=redis` (أو database) يجب تشغيل العمال:
```bash
php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
```
أو استخدام Supervisor (انظر القسم 4).

### فشل المهام
- السجلات في جدول `failed_jobs`.
- مراجعة: `php artisan queue:failed`
- إعادة محاولة: `php artisan queue:retry all` أو `queue:retry <id>`

---

## 2. Rate Limiting (تحديد المعدل)

### Web (ThrottleWeb)
- **الملف:** `app/Http/Middleware/ThrottleWeb.php`
- **الإعداد:** `config('resilience.web_throttle_per_minute', 120)` — طلب/دقيقة لكل IP.
- **تعديل من .env:** `RESILIENCE_WEB_THROTTLE_PER_MINUTE=600` (مثلاً للإنتاج).
- **استثناءات:** `/ping`, `/up`, `/health*` لا تُحتسب.

### API
- **الملف:** `app/Providers/AppServiceProvider.php` — `RateLimiter::for('api', ...)`
- **الحد:** `config('performance.api_rate_limit_per_minute', 300)` — طلب/دقيقة لكل user أو IP.
- **تعديل من .env:** `API_RATE_LIMIT_PER_MINUTE=300`
- **استخدام في المسارات:** `middleware('throttle:api')` في `routes/api.php`.

### Login (Fortify)
- **الملف:** `app/Providers/FortifyServiceProvider.php` — `RateLimiter::for('login', ...)`
- **الحد:** 20 محاولة/دقيقة لكل (بريد + IP).

### ملخص .env (اختياري)
```env
RESILIENCE_WEB_THROTTLE_PER_MINUTE=600
API_RATE_LIMIT_PER_MINUTE=300
```
مع `CACHE_STORE=redis` يتم تخزين العدّادات في Redis (مشترك بين العمال).

---

## 3. Exception Handler (معالج الاستثناءات)

**الموقع:** `bootstrap/app.php` → `withExceptions(...)`.

### ما يغطيه
- **استجابة ليست فارغة أبداً:** في النهاية فحص `getContent()` وإرجاع HTML ثابت إذا كان الجسم فارغاً.
- **Fallback نهائي:** أي فشل داخل المعالج → `System Error - Please contact support` (500).
- **APP_KEY مفقود:** 503 + صفحة HTML مع تعليمات `php artisan key:generate`.
- **رفض اتصال DB:** 503 + صفحة قاعدة البيانات + تسجيل في circuit breaker.
- **SQLite تالف:** معالجة خاصة + إصلاح تلقائي (Windows) إن وُجد.
- **POST /login يعيد 500:** إعادة توجيه إلى `/login` بدون كسر الجلسة.
- **Inertia:** 404/500 → `UnifiedErrorPage` أو HTML بسيط عند فشل Inertia.
- **500 غير Inertia:** صفحة HTML ثابتة «حدث خطأ في الخادم» مع روابط الرئيسية وتسجيل الدخول.
- **تسجيل آمن:** استدعاءات السجل لا تستخدم DB/Auth/Cache حتى لا تكسر الاستجابة.

لا حاجة لتعديل إضافي للمعالج؛ السلوك الحالي يمنع استجابة فارغة ويعطي رسائل آمنة.

---

## 4. Supervisor (تشغيل عمال الطابور)

### التثبيت (Ubuntu)
```bash
sudo apt update && sudo apt install -y supervisor
sudo systemctl enable supervisor
sudo systemctl start supervisor
```

### تفعيل عمال Laravel
1. انسخ الملف إلى conf.d:
   ```bash
   sudo cp /var/www/dar-elkhebra-crm/deployment/supervisor-laravel-worker.conf /etc/supervisor/conf.d/laravel-worker.conf
   ```
2. عدّل المسارات في الملف إذا كان مشروعك في مسار آخر (مثلاً `command` و `stdout_logfile`).
3. إعادة تحميل وتشغيل:
   ```bash
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl start laravel-worker:*
   ```

### أوامر مفيدة
```bash
sudo supervisorctl status
sudo supervisorctl restart laravel-worker:*
sudo supervisorctl stop laravel-worker:*
```

### سكربت تثبيت جاهز
من جذر المشروع (على السيرفر):
```bash
chmod +x deployment/supervisor-install.sh
./deployment/supervisor-install.sh
```
(يُفترض أن المسار في السكربت يطابق مسار التطبيق على السيرفر.)

---

## 5. التحقق السريع

| العنصر | الأمر / الفحص |
|--------|----------------|
| Queue | `QUEUE_CONNECTION` في `.env` = `redis` أو `database`؛ تشغيل `php artisan queue:work` أو Supervisor |
| Rate limit | طلب كثير من نفس IP → 429 مع `Retry-After` |
| Exception | أي 500 يعيد HTML أو JSON وليس استجابة فارغة |
| Supervisor | `supervisorctl status` يعرض `laravel-worker:*` RUNNING |
