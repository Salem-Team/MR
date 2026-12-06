# إصلاح دائم لخطأ 500 — مشروع دار الخبرة

## السبب الجذري (من السجلات)

- **الرسالة:** `Class "Redis" not found` في `PhpRedisConnector.php`
- **المصدر:** 
  1. **طلبات الويب (PHP-FPM):** إذا كان Nginx يوجّه موقع دار الخبرة إلى **php8.2-fpm** دون تثبيت امتداد Redis لـ 8.2، يحدث 500.
  2. **عمال الطابور (Supervisor):** إذا كان `command=php artisan queue:work redis` يستدعي **php** الافتراضي (مثلاً 8.2) دون امتداد Redis في CLI، يفشل العامل ويُسجّل نفس الخطأ في `storage/logs/laravel.log`.

## الإصلاح الدائم (مطبّق)

### 1. Nginx — استخدام PHP الذي فيه Redis (8.4)

- تأكد أن موقع دار الخبرة فقط يستخدم **php8.4-fpm**:
  ```bash
  grep fastcgi_pass /etc/nginx/sites-enabled/dar-elkhebra
  # يجب: fastcgi_pass unix:/run/php/php8.4-fpm.sock;
  ```
- إذا ظهر `php8.2-fpm.sock`:
  ```bash
  sudo sed -i 's|php8.2-fpm.sock|php8.4-fpm.sock|g' /etc/nginx/sites-enabled/dar-elkhebra
  sudo systemctl reload nginx
  ```
- أو تثبيت redis لـ 8.2 واستمرار استخدام 8.2:
  ```bash
  sudo apt-get install -y php8.2-redis
  sudo systemctl restart php8.2-fpm
  ```

### 2. Supervisor — استدعاء php8.4 صراحةً لدار الخبرة

- في `/etc/supervisor/conf.d/laravel-worker.conf` (للمسار `/var/www/dar-elkhebra`):
  ```ini
  command=/usr/bin/php8.4 /var/www/dar-elkhebra/artisan queue:work redis --sleep=1 --tries=3 --max-time=3600
  ```
- ثم:
  ```bash
  sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl restart laravel-worker:*
  ```
- الملف في المستودع: `deployment/supervisor-laravel-worker-vps.conf` (محدّث بنفس الأمر).

### 3. التحقق

- **طلبات الويب (دار الخبرة فقط):**
  ```bash
  curl -sI -H 'Host: dar-elkhebra.rootk-eg.com' http://127.0.0.1/ping   # قد يكون 301 ثم HTTPS
  curl -sk -sI -H 'Host: dar-elkhebra.rootk-eg.com' https://127.0.0.1/ping  # يجب 200
  ```
- **عدة طلبات متتالية (مثلاً 20):**
  ```bash
  for i in $(seq 1 20); do curl -s -o /dev/null -w "%{http_code}\n" -H 'Host: dar-elkhebra.rootk-eg.com' -L http://127.0.0.1/ping; done
  ```
  المتوقع: 200 (أو 301 ثم 200 عند اتباع إعادة التوجيه).
- **السجل:** عدم ظهور "Class Redis not found" بعد الإصلاح:
  ```bash
  tail -50 /var/www/dar-elkhebra/storage/logs/laravel.log
  ```

## ملاحظة: HTTP vs HTTPS

- إذا كان Certbot يفعّل "تحويل HTTP → HTTPS" لدار الخبرة، فـ `curl http://127.0.0.1/ping` مع Host صحيح سيعيد **301** وليس 200.
- الرد **200** يظهر عند الطلب على **HTTPS** أو عند استخدام `curl -L` لاتباع إعادة التوجيه.
- لاختبار الحمل على الـ ping بدون إعادة توجيه، استخدم HTTPS في wrk أو اعتمد مساراً لا يُحوّل (إن وُجد في Nginx).
