# SSH — الوصول إلى VPS إنتاج دار الخبرة (Dar El Khebra)

> **تصنيف الوثيقة:** بيانات تشغيل **غير سرية** (عناوين، أسماء ملفات، أوامر).  
> **ممنوع** تخزين محتوى المفتاح الخاص (`id_ed25519` بدون `.pub`) داخل المستودع أو في تذاكر/شات.

| الحقل | القيمة المعتمدة |
|--------|------------------|
| **آخر تحقق يدوي** | 2026-04-08 |
| **مضيف SSH (اختصار)** | `dar-elkhebra-vps` (مقترح في `~/.ssh/config`) |
| **عنوان IP** | `62.72.23.5` |
| **مستخدم الدخول** | `root` |
| **مسار التطبيق على السيرفر** | `/var/www/dar-elkhebra` |
| **مفتاح الهوية الفعّال لـ VPS** | **`~/.ssh/id_ed25519`** (Windows: `%USERPROFILE%\.ssh\id_ed25519`) |
| **مفتاح غير فعّال حالياً لـ VPS** | `~/.ssh/id_ed25519_server` → يعطي `Permission denied (publickey)` ما لم يُضَف الـ `.pub` المقابل إلى `authorized_keys` على السيرفر |

---

## 1) لماذا نفس الملف لـ GitHub وVPS؟

على الجهاز المعني، خادم SSH للـ VPS يقبل المفتاح العام المقترن بـ **`id_ed25519`** (نفس المفتاح المستخدم غالباً مع `git@github.com` عندما يكون الـ `IdentityFile` مضبوطاً على `id_ed25519`).  
لا يوجد في هذه الوثيقة أي نسخ للمفتاح الخاص؛ يكفي أن يبقى الملف محلياً بصلاحيات مقيدة.

---

## 2) مقطع جاهز لـ `~/.ssh/config` (OpenSSH)

انسخه وعدّل اسم الـ `Host` إن رغبت. **لا** ترفع هذا الملف إلى Git إن كان يحتوي أسماء خوادم إضافية حساسة.

```sshconfig
# Dar El Khebra — production VPS (SSH)
Host dar-elkhebra-vps
  HostName 62.72.23.5
  User root
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes

# GitHub (مرجع — غالباً موجود لديك مسبقاً)
Host github.com
  HostName github.com
  User git
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes
```

**اتصال سريع بعد الحفظ:**

```bash
ssh dar-elkhebra-vps
```

---

## 3) أوامر صريحة (بدون الاعتماد على config)

### Windows (PowerShell)

```powershell
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" -o IdentitiesOnly=yes root@62.72.23.5
```

### تحقق غير تفاعلي (سكربتات / CI محلي)

```powershell
ssh -i "$env:USERPROFILE\.ssh\id_ed25519" -o BatchMode=yes -o ConnectTimeout=20 `
  root@62.72.23.5 "cd /var/www/dar-elkhebra && git rev-parse HEAD"
```

---

## 4) مسار ما بعد الدخول (مرجع نشر)

```bash
cd /var/www/dar-elkhebra
git pull origin main
composer install --no-dev --optimize-autoloader --no-interaction
npm run build
php artisan migrate --force
php artisan optimize:clear
```

تفاصيل أوسع: [`VPS-GITHUB-DEPLOY-RUNBOOK.md`](./VPS-GITHUB-DEPLOY-RUNBOOK.md).

---

## 5) استكشاف الأخطاء

| العرض | السبب المحتمل | الإجراء |
|--------|-----------------|---------|
| `Permission denied (publickey)` | مفتاح خاطئ أو المفتاح العام غير في `~/.ssh/authorized_keys` على السيرفر | استخدم **`id_ed25519`** كما فوق؛ أو أضف `id_ed25519_server.pub` للسيرفر إن أردت الاعتماد على المفتاح الثاني |
| يعمل GitHub ولا يعمل VPS | السيرفر لا يملك نفس المفتاح العام | انسخ السطر من **`id_ed25519.pub`** إلى `authorized_keys` للمستخدم `root` (أو المستخدم الذي تستخدمه للنشر) |
| `Connection timed out` | شبكة / جدار ناري / السيرفر متوقف | فحص الاتصال و`ping`/`mtr` خارج نطاق هذا المستند |

---

## 6) حوكمة للفريق والوكلاء (Cursor / أتمتة)

- **مصدر الحقيقة لهذه البيانات:** هذا الملف داخل `deployment/`.
- عند تغيير IP أو مستخدم النشر: حدّث الجدول في الأعلى والـ `HostName` في المقطع §2.
- **لا** تلصق مفاتيح خاصة أو `authorized_keys` كاملة في issues؛ استخدم مدير أسرار أو تذاكر داخلية آمنة.

---

## 7) سجل تغييرات مختصر

| التاريخ | ملاحظة |
|---------|--------|
| 2026-04-08 | توثيق أولي: VPS يقبل `id_ed25519`؛ `id_ed25519_server` غير مقبول في التحقق ذاته |
