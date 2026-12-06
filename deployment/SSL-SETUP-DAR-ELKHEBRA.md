# تأمين الدومين — https://dar-elkhebra.rootk-eg.com

## الهدف
- تشغيل الموقع على **HTTPS** فقط مع شهادة موثوقة (Let's Encrypt).
- إضافة رؤوس أمان (HSTS، Referrer-Policy، إلخ).
- إعادة توجيه HTTP → HTTPS.

---

## 1. تثبيت الشهادة (مرة واحدة)

على السيرفر (مشروع دار الخبرة فقط):

```bash
sudo certbot --nginx -d dar-elkhebra.rootk-eg.com --non-interactive --agree-tos --email admin@dar-elkhebra.rootk-eg.com
```

سيقوم Certbot بـ:
- إصدار شهادة Let's Encrypt للدومين.
- إضافة بلوك `listen 443 ssl` في Nginx.
- إعداد إعادة التوجيه من HTTP إلى HTTPS للدومين.

---

## 2. رؤوس الأمان (HSTS + أخرى)

نسخ المقطع إلى السيرفر ثم تضمينه في بلوك 443:

```bash
# نسخ الملف (من المستودع أو إنشاؤه):
sudo cp /var/www/dar-elkhebra/deployment/nginx-snippets-ssl-security.conf /etc/nginx/snippets/ssl-security-headers.conf

# إضافة السطر التالي داخل بلوك server الذي فيه listen 443 (بعد سطر ssl_dhparam):
#     include /etc/nginx/snippets/ssl-security-headers.conf;

# مثال بإدخال السطر بعد السطر 49 (عدّل الرقم حسب الملف):
sudo sed -i '49a\    include /etc/nginx/snippets/ssl-security-headers.conf;' /etc/nginx/sites-enabled/dar-elkhebra

sudo nginx -t && sudo systemctl reload nginx
```

المقطع يضيف:
- **Strict-Transport-Security (HSTS):** فرض استخدام HTTPS لمدة سنة مع دعم preload.
- **Referrer-Policy:** تقليل تسريب الـ Referrer.
- **X-Frame-Options:** تقليل خطر الـ clickjacking.
- **X-Content-Type-Options:** منع MIME sniffing.

---

## 3. التحقق

```bash
# إعادة التوجيه HTTP → HTTPS
curl -sI http://dar-elkhebra.rootk-eg.com/ | head -5
# متوقع: 301 ثم Location: https://...

# HTTPS يعمل ورؤوس الأمان موجودة
curl -sI https://dar-elkhebra.rootk-eg.com/ | grep -E "HTTP|Strict-Transport|Referrer"
# متوقع: HTTP/2 200 و Strict-Transport-Security و Referrer-Policy
```

أو من المتصفح:
- فتح https://dar-elkhebra.rootk-eg.com
- التأكد من ظهور القفل (شهادة صالدة).
- في أدوات المطور → Network → اختيار الطلب الأول → Headers: التحقق من وجود `Strict-Transport-Security`.

---

## 4. التجديد التلقائي

Certbot يضيف عادةً timer/systemd لتجديد الشهادة. التحقق:

```bash
sudo certbot renew --dry-run
```

إذا نجح، الشهادة ستُجدَّد تلقائياً قبل انتهاء صلاحيتها.

---

## 5. حالة الشهادات

```bash
sudo certbot certificates
```

ابحث عن `dar-elkhebra.rootk-eg.com` وتأكد من:
- **Expiry Date** مستقبلي.
- **Certificate Path** يشير إلى الملفات الصحيحة.

بعد تطبيق الخطوات أعلاه يكون الدومين **متأمناً** ويعمل على **HTTPS** مع الشهادات ورؤوس الأمان المطلوبة.
