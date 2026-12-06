# run-push-and-safe-deploy — تدفق احترافي (GitHub → نسخة احتياطية → آخر تحديث)

## ماذا يحدث بالضبط؟

1. **محليًا**
   - يتحقق أنك على الفرع المطلوب (افتراضيًا `main`) وأن `origin` مضبوط.
   - إن وُجدت تغييرات غير مُلتزَمة: مع `AUTO_COMMIT=1` (الافتراضي في `run-push-and-safe-deploy.bat`) يعمل `git add -A` و`git commit`.
   - **دفع إلى GitHub:** `git push -u origin <BRANCH>`.
   - **تحقق بعد الدفع:** `git fetch` ثم التأكد أن `HEAD` المحلي يطابق `origin/<BRANCH>` (ضمان أن آخر كوميت على GitHub هو نفسه عندك قبل نشر السيرفر).

2. **على السيرفر (عبر SSH)**
   - **نسخة احتياطية للداتا أولًا (إلزامي):**
     - يُفضَّل: `php artisan deploy:backup-database` → ملف تحت `storage/app/backups/`.
     - عند الفشل: نسخ احتياطي احتياطي عبر `mysqldump`/`mariadb-dump` أو نسخ ملف SQLite حسب `.env`.
     - لا يُكمل النشر إذا لم يُثبت وجود ملف backup صالح وغير فارغ.
   - **جلب آخر تحديث من GitHub:** `git fetch` ثم `git pull --ff-only origin <BRANCH>`.
   - **بناء التطبيق:** `composer install`, `npm ci`, `npm run build`.
   - **Laravel:** `php artisan about`, مسح كاش، `config:cache`, `route:cache`, `view:cache`, إلخ.
   - **الترحيلات:** بعد النسخ الاحتياطي والبناء يُشغَّل **`php artisan migrate --force`** افتراضيًا (`RUN_MIGRATIONS=1`) حتى لا تبقى الجداول ناقصة ويظهر خطأ «جداول قاعدة البيانات غير جاهزة». عطّلها بـ `RUN_MIGRATIONS=0` إن أردت نشر كود فقط.
   - **تحقق نهائي:** يُرجع السيرفر الـ SHA المُنشر؛ يجب أن يطابق الـ commit الذي دفعته من جهازك.

## التشغيل من Windows

- **CMD / double-click:** `run-push-and-safe-deploy.bat`
- **PowerShell:** `.\run-push-and-safe-deploy.ps1`
- **Git Bash مباشرة:**  
  `bash deployment/scripts/push-and-safe-deploy.sh`

## متغيرات مفيدة (قبل التشغيل)

| المتغير | الوصف | افتراضي |
|--------|--------|---------|
| `BRANCH` | فرع Git | `main` |
| `SERVER_USER` | مستخدم SSH | `root` |
| `SERVER_HOST` | عنوان السيرفر | `62.72.23.5` |
| `APP_DIR` | مسار التطبيق على السيرفر | `/var/www/dar-elkhebra` |
| `SSH_KEY` | مفتاح SSH | `~/.ssh/id_ed25519` |
| `AUTO_COMMIT` | `1` = التزام تلقائي للتغييرات | في الـ `.bat` يُضبط على `1` |
| `RUN_MIGRATIONS` | `1` = تشغيل `migrate --force` على السيرفر | `1` (في `.bat` / `.ps1` يُضبط صراحةً) |
| `DRY_RUN` | `1` = طباعة الخطوات فقط بدون تنفيذ | `0` (يُصفَّر في `.bat` لتفادي بقاء قيمة قديمة من الطرفية) |

مثال PowerShell:

```powershell
$env:SERVER_HOST = "203.0.113.10"
$env:APP_DIR = "/var/www/dar-elkhebra"
$env:RUN_MIGRATIONS = "0"   # نشر كود فقط بدون migrate
.\run-push-and-safe-deploy.ps1
```

## هل النشر «بوش على السيرفر»؟

لا يوجد `git push` مباشر إلى السيرفر. التدفق الصحيح هو: **دفع إلى GitHub** ثم على السيرفر **`git pull`** لجلب نفس الـ commit. هذا هو المعتاد مع VPS.

## استكشاف الأعطال

- **النسخ الاحتياطي لم يكن يعمل ثم يتوقف كل شيء:** كان السكربت يتحقق من وجود `composer` و`npm` *قبل* النسخ الاحتياطي؛ في جلسة SSH غير تفاعلية قد لا يكونا في `PATH` فيفشل السيرفر قبل أي backup. تم تعديل الترتيب: **نسخ احتياطي أولًا** (يتطلب `git` و`php` فقط)، ثم `git pull` ثم التحقق من `composer`/`npm` و`install`/`build`.
- **لا تظهر أخطاء واضحة:** مخرجات SSH تُدمج الآن مع `stderr` محليًا لعرض سبب الفشل.
- **SQLite:** أمر Artisan كان يكتب ملف `.sqlite` بمسار مختلف عن `--output` المنتهي بـ `.sql.gz`؛ تم توحيد المسار في PHP واكتشاف بديل في السكربت.

## ملاحظات احترافية

- `deploy-update.sh` / `deploy-update.ps1` أقدم وتستخدم `tar` عبر SSH؛ **يُفضَّل** مسار `push-and-safe-deploy` لأنه يربط النسخ الاحتياطي + `git pull` + تحقق الـ SHA.
- تأكد أن مفتاح SSH يعمل بـ **BatchMode** (بدون كلمة مرور تفاعلية) للتشغيل الآلي.

## الملفات

- `deployment/scripts/push-and-safe-deploy.sh` — المنطق الكامل
- `run-push-and-safe-deploy.bat` — تشغيل عبر Git Bash من Windows
- `run-push-and-safe-deploy.ps1` — نفس السلوك من PowerShell
