# دليل النشر الآمن — VPS + GitHub (دار الخبرة)

## تنبيه أمني (إلزامي)

إذا ظهر **Personal Access Token** (`ghp_...`) في محادثة أو لقطة شاشة:

1. اذهب إلى GitHub → **Settings** → **Developer settings** → **Personal access tokens** → **Revoke** فوراً.
2. أنشئ token جديداً و**لا** تلصقه في شات أو في الكود.
3. للدفع من جهازك استخدم **SSH** أو **Git Credential Manager** فقط.

---

## 1) ما الذي ينشر؟ (Laravel — ليس Node على 3000)

التطبيق **Laravel + Inertia + Vite**. الإنتاج الصحيح:

- **PHP-FPM** + **Nginx** (عكس بروكسي إلى `public/index.php`)
- بناء الأصول: `npm ci && npm run build` على السيرفر ضمن `deploy.sh`
- **لا** تشغّل التطبيق الرئيسي بـ PM2 على المنفذ 3000. (يمكن لاحقاً استخدام Supervisor/PM2 **فقط** لخدمات مثل Reverb إن لزم.)

---

## 2) رفع الكود إلى GitHub بدون تسريب Token

### أ) الطريقة الموصى بها: SSH

1. على Windows، تأكد أن المفتاح موجود: `C:\Users\hpp\.ssh\id_ed25519` و`.pub`.
2. انسخ **المحتوى العام** من `id_ed25519.pub` إلى GitHub → **Settings** → **SSH and GPG keys** → New SSH key.
3. اختبر:

```powershell
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" -o IdentitiesOnly=yes -T git@github.com
```

4. ضبط الريموت والدفع:

```powershell
$env:GIT_SSH_COMMAND = 'ssh -i C:/Users/hpp/.ssh/id_ed25519 -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new'
git -C "C:\Users\hpp\Desktop\dar-elkhebra-crm" remote set-url origin "git@github.com:Salem-Team/dar-elkhebra.git"
git -C "C:\Users\hpp\Desktop\dar-elkhebra-crm" push -u origin main
```

إذا ظهر `Permission denied (publickey)` فالمفتاح **غير** مضاف لحساب GitHub الصحيح، أو تستخدم حساباً آخر.

**الوصول إلى VPS إنتاج (أي مفتاح SSH، IP، `config`):** راجع [`SSH-VPS-PRODUCTION-ACCESS.md`](./SSH-VPS-PRODUCTION-ACCESS.md) — مصدر واحد منظم وغير سري.

### ج) إن كان `remote` الآن `https://github.com/...`

Git سيستخدم بيانات HTTPS وليس المفتاح. الحل:

```powershell
.\deployment\scripts\git-remote-ssh.ps1
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" -o IdentitiesOnly=yes -T git@github.com
```

ثم ادفع (بعد **commit** أي تغييرات تريد رفعها):

```powershell
$env:GIT_SSH_COMMAND = 'ssh -i C:/Users/hpp/.ssh/id_ed25519 -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new'
& "C:\Program Files\Git\bin\git.exe" -C "C:\Users\hpp\Desktop\dar-elkhebra-crm" status
& "C:\Program Files\Git\bin\git.exe" -C "C:\Users\hpp\Desktop\dar-elkhebra-crm" push -u origin main
```

**ملاحظة:** إذا ظهر `ahead N` ومعه ملفات معدّلة، لن يُرفع الجديد حتى:

```powershell
git add -A
git commit -m "وصف التغييرات"
git push -u origin main
```

### ب) Deploy Key (للسيرفر فقط — لا يدفع من اللابتوب)

في مستودع `Salem-Team/dar-elkhebra` → **Settings** → **Deploy keys** → أضف المفتاح **العام** للسيرفر مع صلاحية read (أو read/write إن احتجت push من السيرفر).

---

## 3) إعداد السيرفر (مرة واحدة — لا تلمس مشاريع أخرى)

- مسار هذا المشروع فقط: **`/var/www/dar-elkhebra`**
- مشاريع أخرى تحت `/var/www/...` تبقى كما هي إذا لم تغيّر إعدادات Nginx الافتراضية للدومين.

### أوامر تقريبية (Ubuntu/Debian)

```bash
sudo apt update
sudo apt install -y git nginx ufw certbot python3-certbot-nginx php-cli php-fpm php-xml php-mbstring php-curl php-zip php-bcmath php-sqlite3 php-mysql unzip
# Node LTS (للبناء فقط)
curl -fsSL https://deb.nodesource.com/setup_lts.x | sudo -E bash -
sudo apt install -y nodejs
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw --force enable
sudo mkdir -p /var/www/dar-elkhebra
sudo chown -R "$USER:www-data" /var/www/dar-elkhebra
```

استنساخ المستودع (بمفتاح SSH للسيرفر):

```bash
cd /var/www
sudo rm -rf dar-elkhebra.bak 2>/dev/null || true
# إن كان المجلد فارغاً أو جديداً:
sudo git clone git@github.com:Salem-Team/dar-elkhebra.git dar-elkhebra
```

انسخ `.env` الإنتاجي (يدوياً — لا ترفع `.env` إلى GitHub):

```bash
cd /var/www/dar-elkhebra
cp deployment/.env.production.example .env   # ثم عدّل القيم الحقيقية
php artisan key:generate --force
chmod +x deploy.sh
```

اضبط **Nginx** من القوالب في `deployment/nginx-dar-elkhebra-production.conf` (عدّل `server_name` والمسار). ثم:

```bash
sudo certbot --nginx -d your-domain.com
sudo nginx -t && sudo systemctl reload nginx
```

---

## 4) GitHub Actions — النشر التلقائي

الملف: `.github/workflows/deploy.yml`

أضف **Secrets** في المستودع:

| Secret | مثال |
|--------|--------|
| `REMOTE_HOST` | `62.72.23.5` |
| `REMOTE_USER` | `root` أو مستخدم نشر |
| `SSH_PRIVATE_KEY` | محتوى **كامل** `id_ed25519` الخاص (سطر متعدد) |

بعد نجاح **CI** على `main`، يُشغَّل النشر. يمكنك أيضاً تشغيل **Deploy to VPS** يدوياً من تبويب Actions → **Run workflow**.

---

## 5) سكربت النشر على السيرفر

الجذر: `deploy.sh` — ينفَّذ داخل `/var/www/dar-elkhebra`:

- `git fetch` + `reset --hard origin/main`
- `composer install --no-dev`
- `npm ci` + `npm run build`
- `php artisan migrate --force`
- كاش الإعدادات وإعادة تحميل PHP-FPM/Nginx

---

## 6) اختبار سريع بعد النشر

على الـ VPS:

```bash
cd /var/www/dar-elkhebra
chmod +x deployment/scripts/post-deploy-smoke.sh
BASE_URL=https://your-domain.com ./deployment/scripts/post-deploy-smoke.sh
```

---

## 7) «كم طلب في الثانية؟» — قياس حقيقي

الرقم يعتمد على **CPU/RAM/VPS**، **PHP-FPM workers**، **Nginx**، و**قاعدة البيانات**. لا يوجد رقم ثابت بدون تشغيل أداة على نفس السيرفر.

استخدم (على السيرفر أو من جهاز يصل للدومين):

- `deployment/wrk-app-layer-benchmark.sh` أو الوثائق في `deployment/WRK-APP-LAYER-BENCHMARK-GUIDE.md`

مثال مبسط (إن وُجد `ab`):

```bash
ab -n 2000 -c 50 https://your-domain.com/ping
```

راقب **معدل الأخطاء** و**زمن الاستجابة**؛ ارفع `pm.max_children` تدريجياً حسب الذاكرة (انظر `PRODUCTION-SERVER-SETUP.md`).

---

## 8) ما لا يفعله هذا المستودع تلقائياً

- فتح جدار ناري لمنفذ غير 22/80/443 دون قصد.
- تخزين كلمات مرور أو tokens في Git.
- الاتصال بـ VPS من بيئة CI غير GitHub Actions (يحتاج أنت ضبط الـ Secrets).

---

**ملخص:** ألغِ أي `ghp_` مُسرَّب، اربط مفتاح SSH بحساب GitHub، ادفع بـ `git@github.com:...`، ثم اضبط Secrets وشغّل النشر. للاختبار الحقيقي للـ RPS استخدم `wrk`/`ab` على نفس الـ VPS كما في `deployment/`.
