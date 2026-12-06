# بيئة التشغيل: محلي فقط ↔ سيرفر فقط

**الغرض:** منع الخلط بين ما يُرفع إلى Git وما يبقى على الجهاز أو على VPS فقط — بما يدعم إصلاحات مثل **صلاحيات HR / صفحة الموظفين** (كاش قديم يُظهر سلوكاً خاطئاً بعد تحديث `Gate`).

---

## 1) مصدر الحقيقة (Git — ليس «سرياً»)

| الملف | من يستخدمه |
|--------|------------|
| [`.env.example`](../.env.example) | قالب **التطوير المحلي**؛ يُنسخ إلى `.env` على اللابتوب (لا يُرفع `.env`). |
| [`deployment/.env.production.example`](./.env.production.example) | قالب **الإنتاج** (Redis، `APP_DEBUG=false`، `VITE_USE_BUILD=true`، …)؛ يُنسخ إلى `.env` على VPS فقط. |

---

## 2) محلي فقط (لا تُرفع إلى Git)

| العنصر | ملاحظة |
|--------|--------|
| **`.env`** | أسرار وقاعدة بيانات محلية؛ مُدرج في `.gitignore`. |
| **`public/hot`** | Vite HMR؛ يظهر عند `npm run dev`. |
| **`node_modules/`** | تثبيت npm محلي. |
| **`storage/logs/`**، رفع المستخدمين تحت `storage/app/` | بيانات بيئة التشغيل. |

---

## 3) سيرفر فقط (لا يُنسخ من Git تلقائياً)

| العنصر | ملاحظة |
|--------|--------|
| **`.env` على VPS** | `APP_KEY`، كلمات مرور DB/Redis، `APP_URL` الحقيقي. **احتفظ بنسخة احتياطية مشفّرة خارج السيرفر.** |
| **`storage/` على الإنتاج** (ما عدا ما يُدار بسياسة النشر) | مرفقات، خطوط مولّدة، إلخ. |
| **إعدادات Nginx / PHP-FPM / Supervisor** | خارج مجلد المشروع غالباً (`/etc/...`). قوالب مرجعية تحت `deployment/`. |
| **`storage/app/private/webpush_vapid.json`** | مفاتيح VAPID للإشعارات؛ يُولَّد على الجهاز أو VPS بـ `php artisan webpush:generate-vapid-keys` — **لا يُرفع** إلى Git (مُدرَج في `.gitignore`). |
| **رفع ملفات كبيرة (عهد، مرفقات)** | إن ظهر **413 Request Entity Too Large**: زِد `client_max_body_size` في موقع Nginx (مثلاً `64M` — انظر `deployment/nginx-dar-elkhebra-production.conf` و`nginx-dar-elkhebra.conf`). وفي PHP-FPM اضبط `upload_max_filesize` و`post_max_size` (مثال جاهز: `deployment/php-fpm/conf.d/99-dar-elkhebra-uploads.ini`). محلياً (Windows): عدّل `php.ini` من مخرجات `php --ini` لنفس القيم. حد التحقق في Laravel: `config/uploads.php` و`MAX_UPLOAD_FILE_KB` في `.env`. |

**قاعدة:** كود التطبيق في `/var/www/dar-elkhebra` يجب أن يطابق **`origin/main`**؛ الانحراف اليدوي في ملفات PHP/Vue يُعيد مشاكل «يعمل محلياً ولا يعمل على الإنتاج».

### التحقق أن اللوكال = GitHub = السيرفر (نفس الـ commit)

على اللابتوب (بعد `git pull`):

```powershell
git rev-parse HEAD
git ls-remote origin refs/heads/main
```

على الـ VPS (انظر `SSH-VPS-PRODUCTION-ACCESS.md` لعنوان IP الحالي):

```bash
cd /var/www/dar-elkhebra && git rev-parse HEAD
```

الثلاثة يجب أن يعرضوا **نفس الـ SHA الكامل** لـ `main`. إن اختلف السيرفر: `git fetch origin main && git reset --hard origin/main` ثم `composer install …`, `npm ci && npm run build`, `php artisan migrate --force`, ومسح الكاش كما في القسم التالي.

---

## 4) بعد كل نشر (إلزامي عند تغيير صلاحيات / Gate / واجهة)

من جذر التطبيق على السيرفر:

```bash
php artisan optimize:clear && php artisan system:cache-clear --no-interaction
```

أو:

```bash
bash deployment/scripts/post-deploy-cache-clear.sh
```

`system:cache-clear` يفرّغ كاش **الصلاحيات / RBAC** وكاش **حِمَلات المستخدم** — ضروري بعد إصلاح `AuthServiceProvider` أو `User::hasFullUiAccess()`.

---

## 5) صفحة الموظفين (`/hr/employees`) — التحقق الجذري

- **الكود:** `Gate::before` يمنح من لديه `User::hasFullUiAccess()` (سوبر أدمن، أدمن، مدير عام `manager`, …) — انظر `app/Providers/AuthServiceProvider.php` و `app/Models/User.php`.
- **اختبارات:** `tests/Feature/HR/HrEmployeesAccessVerificationTest.php`.
- **إنتاج:** بعد السحب + الأوامر أعلاه؛ إن بقيت واجهة قديمة في المتصفح: تحديث قوي أو مسح تخزين الموقع للدومين.

---

## 6) مراجع

- [`SSH-VPS-PRODUCTION-ACCESS.md`](./SSH-VPS-PRODUCTION-ACCESS.md) — مسار التطبيق والمفتاح.
- [`VPS-GITHUB-DEPLOY-RUNBOOK.md`](./VPS-GITHUB-DEPLOY-RUNBOOK.md) — دورة النشر.
