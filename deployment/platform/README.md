# منصة المستأجرين

كود واحد على السيرفر، وقاعدة بيانات لكل مستأجر. المستأجر يُعرف من الدومين. النسخة الأصلية تبقى كما هي على `APP_URL`.

## التفعيل (مرة واحدة)

1. **DNS**: سجل A باسم `*` على الدومين الرئيسي يشير إلى IP السيرفر.
2. **MySQL** (بحساب root؛ غيّر `rootk_mr` لو `DB_DATABASE` مختلف):
   ```sql
   GRANT ALL PRIVILEGES ON `rootk\_mr\_%`.* TO 'mr_user'@'localhost';
   ```
3. **`.env`**: `PLATFORM_ADMIN_DOMAIN` و`PLATFORM_APEX` و`PLATFORM_SERVER_IP`، وأي دومين آخر للنسخة الأصلية في `PLATFORM_DEFAULT_HOSTS`. ثم أعد بناء كاش الإعدادات والمسارات.
4. `php artisan platform:install` ينشئ سجل المستأجرين وحساب الأدمن. خارج البيئة المحلية يُطلب تغيير كلمة المرور عند أول دخول.
5. **cron**:
   ```cron
   # www-data
   * * * * * cd /var/www/mr && php artisan schedule:run >/dev/null 2>&1
   # root
   */2 * * * * SERVER_IP=<IP> /var/www/mr/deployment/platform/sync-domains.sh >>/var/log/rootk-tenants.log 2>&1
   ```
6. `queue:work` واحد يكفي كل المستأجرين (كل مهمة تحمل رقم مستأجرها).

## التحديثات

سكربتات النشر تشغّل `php artisan tenants:update` بعد الـ migrations: تحدّث قاعدة كل مستأجر أياً كان اشتراكه أو حالته، وتكمل لو فشل واحد وتطبع اسمه.

## أوامر

- `PLATFORM_TENANT=slug php artisan <أمر>` يشغّل أي أمر داخل مستأجر (ممنوع `config:cache`).
- `php artisan tenants:hosts` يعرض كل الدومينات.

حد Let's Encrypt هو 50 شهادة أسبوعياً للدومين الرئيسي الواحد؛ فوق ذلك استخدم شهادة wildcard.
