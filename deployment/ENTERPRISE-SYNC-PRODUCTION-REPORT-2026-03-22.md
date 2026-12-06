# تقرير التزامن المؤسسي، النشر، والأداء — Dar El Khebra CRM  
**التاريخ:** 2026-03-22  
**الدور:** Principal DevOps / SRE / Release Management  
**المستودع:** `https://github.com/Salem-Team/dar-elkhebra`  
**الخادم الإنتاجي (مرجع):** `62.72.23.5` — مسار التطبيق: `/var/www/dar-elkhebra`

---

## تنبيه أمني إلزامي (قبل أي خطوة)

تم نشر **GitHub Personal Access Token** في قناة غير سرّية. يجب:

1. **إبطال الـ token فوراً** من GitHub (Settings → Developer settings → Personal access tokens).  
2. إنشاء token جديد وتخزينه في **GitHub Actions secrets** أو **Deploy keys** فقط — **لا** يُلصق في الدردشة أو في المستودع.  
3. تدوير أي أسرار ظهرت معه إن وُصِلَت لها صلاحيات واسعة.

هذا التقرير **لا يحتوي** على مفاتيح SSH أو tokens.

---

## 1. ملخص تنفيذي

| المحور | الحالة |
|--------|--------|
| تطابق Local = GitHub = VPS | **غير محقق** — يوجد انحراف (drift) واضح |
| نشر نظيف بدون تعديلات يدوية على السيرفر | **غير مكتمل** — على VPS توجد تعديلات محلية كثيرة؛ على الجهاز المحلي working tree غير نظيف و`main` أسبق من `origin/main` |
| Redis للجلسات | **على VPS (عينة سابقة):** `SESSION_DRIVER=redis`, `REDIS_CLIENT=phpredis` |
| اختبار k6 (50 / 75 مستخدم × 3 دقائق) | **لم يُنفَّذ من الوكيل** — يتطلب بيانات دخول آمنة على السيرفر + اتصال SSH مستقر |
| خطأ أقل من 5% | **بانتظار** تشغيل k6 وتعديل عتبات السكربت إن لزم (انظر قسم 8) |

**الخلاصة:** النظام **ليس** في حالة «مؤسساتية 100% متزامنة» حتى تُستكمل دورة: **تنظيف المحلي → دفع GitHub → سحب نظيف على VPS → بناء → كاش → تحقق → k6**.

---

## 2. Phase 0 — تدقيق البيئات (النتائج الفعلية)

### 2.1 الجهاز المحلي (`dar-elkhebra-crm`)

- **الفرع:** `main` — **أمام `origin/main` بثلاثة commits** (`[ahead 3]`).  
  - يعني: **GitHub أقل تحديثاً من الجهاز المحلي**؛ المصدر الوحيد للحقيقة يجب أن يصبح GitHub بعد `git push`.
- **آخر commit مسجل محلياً (عينة):** `61c0b0a` — `chore: nginx recovery script for Hostinger VPS`
- **Working tree:** **غير نظيف** — عشرات الملفات المعدّلة (`M`) وحزم ملفات جديدة (`??`) تشمل: `VerifySidebarRoutesCommand`, `SidebarNav*`, `config/sidebar_nav_paths.php`, هجرات، `deployment/k6/`, اختبارات، إلخ.

**الاستنتاج:** Phase 1 من طلبك («`git status` بدون تغييرات») **غير محقق** على المحلي.

### 2.2 GitHub (`origin`)

- **Remote المحلي:** `https://github.com/Salem-Team/dar-elkhebra.git`  
- بما أن `main` **ahead 3**، فـ **origin/main لا يساوي** آخر حالة على الجهاز حتى يُنفَّذ `git push`.

### 2.3 VPS (`/var/www/dar-elkhebra`) — آخر اتصال ناجح

- **الفرع:** `main` يتتبع `origin/main`.  
- **آخر commit على السيرفر (عينة):** `c1114ed` — `chore: sync app, CI deploy after tests...`  
  - **يختلف** عن آخر commit محلي `61c0b0a` → **انحراف تاريخ بين VPS والمحلي**.
- **Remote على VPS:** `git@github.com:Salem-Team/dar-elkhebra.git` (SSH) — جيد للسحب بدون لصق PAT في السيرفر.
- **تعديلات محلية غير مرفوعة:** ملفات Vue (PriceQuotes)، وعدد كبير من ملفات تحت `storage/` (خطوط، json، إلخ) — **هذا نمط خطير للانحراف** وغالباً يجب ألا يُحتفَظ به في git أو يُستثنى ب`.gitignore` ثم `reset` نظيف.

**الاستنتاج:** **STOP** قبل `git reset --hard origin/main` على الإنتاج حتى:

1. تحديد ما إذا كانت ملفات `storage/fonts` وغيرها **يجب** أن تكون متتبَّعة؛ إن لم تكن، أصلح المستودع و`.gitignore` ثم نظّف الفهرس.  
2. أخذ **نسخة احتياطية** من `.env` و`storage` (انظر Phase 2).

### 2.4 اتصال SSH

- تمت محاولة لاحقة: **timeout** — قد يكون مؤقتاً (جدار ناري، حد معدل، أو الشبكة). يُعاد الفحص يدوياً: `ssh -i ~/.ssh/id_ed25519 root@62.72.23.5`.

---

## 3. Phase 1 — مزامنة الكود (إجراءات مطلوبة يدوياً)

**الترتيب الموصى به (يحترم «GitHub = مصدر الحقيقة» بعد دفع المحلي):**

1. **محلياً:**  
   - مراجعة `git diff` و`git status`.  
   - دمج/تجاهل ما لا يجب نشره.  
   - `git add` + `commit` لكل ما يجب أن يكون في الإصدار.  
   - `git push origin main` (باستخدام بيانات اعتماد آمنة — **ليس** token منشور).
2. **على VPS (بعد نسخ احتياطي):**  
   ```bash
   cd /var/www/dar-elkhebra
   git fetch origin
   git reset --hard origin/main
   git clean -fd   # بحذر شديد — يحذف غير المتتبع؛ نفّذ فقط بعد التأكد
   ```
3. **ممنوع** تعديل الكود يدوياً على السيرفر بعد ذلك إلا عبر Git.

حتى اكتمال الخطوات أعلاه، **لا يمكن** التوقيع على «صفر انحراف».

---

## 4. Phase 2 — النسخ الاحتياطي (إلزامي قبل reset / composer)

على VPS (مثال):

```bash
TS=$(date +%Y%m%d-%H%M%S)
sudo mkdir -p /root/backups/dar-elkhebra-$TS
sudo cp /var/www/dar-elkhebra/.env /root/backups/dar-elkhebra-$TS/
sudo tar czf /root/backups/dar-elkhebra-$TS/storage.tgz -C /var/www/dar-elkhebra storage
sudo cp /etc/nginx/sites-enabled/dar-elkhebra /root/backups/dar-elkhebra-$TS/ 2>/dev/null || true
sudo cp /etc/php/8.4/fpm/pool.d/www.conf /root/backups/dar-elkhebra-$TS/ 2>/dev/null || true
```

---

## 5. Phase 3 — بناء الإنتاج

```bash
cd /var/www/dar-elkhebra
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
# عند الحاجة:
php artisan migrate --force
```

**تنبيه مشاريع مشتركة:** غالباً يوجد **pool واحد** لـ PHP-FPM (`www`) — `systemctl restart php8.4-fpm` يؤثر على **كل** المواقع. فضّل `reload` أو نافذة صيانة قصيرة.

---

## 6. Phase 4 — إعداد `.env` (أداء + اختبارات الحمل)

موصى به (مع مراجعة القيم الفعلية لديك):

```env
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
RESILIENCE_WEB_THROTTLE_TRUSTED_IPS=127.0.0.1,::1,62.72.23.5
RESILIENCE_WEB_THROTTLE_TRUSTED_GUEST_PER_MINUTE=20000
```

ثم `php artisan config:cache`.

**التحقق من IP:** سجّل `X-Forwarded-For` / `$remote_addr` في Nginx أو مسار تشخيصي على staging لمطابقة ما يراه `ThrottleWeb` للطلبات القادمة من k6 على نفس الـ VPS.

---

## 7. Phase 5–6 — Redis وحدود الطلبات

- **Redis:** `redis-cli PING` → `PONG` (تمت ملاحظته سابقاً على الخادم).  
- **الكود:** `config/resilience.php`, `app/Http/Middleware/ThrottleWeb.php`, `FortifyServiceProvider` — مسار ضيف / مسار login / IP موثوق.

بعد النشر من آخر `main`، شغّل (عند توفر الأمر في النسخة المنصورة):

```bash
php artisan production:verify
php artisan sidebar:verify-routes
```

---

## 8. Phase 8–9 — k6 والأداء وهدف &lt; 5%

**السكربت:** `deployment/k6/real-user-crm.js`  
**التشغيل من VPS فقط** مع:

```bash
export BASE_URL="https://dar-elkhebra.rootk-eg.com"
export K6_EMAIL="***"
export K6_PASSWORD="***"
export K6_VUS=50 K6_RAMP_TO=50 K6_DURATION=3m
k6 run --summary-export=summary-50.json deployment/k6/real-user-crm.js
# ثم 75
export K6_VUS=75 K6_RAMP_TO=75
k6 run --summary-export=summary-75.json deployment/k6/real-user-crm.js
```

**ملاحظة هندسية:** العتبات الحالية في السكربت تسمح بـ `http_req_failed` أعلى من 5% في الوضع غير smoke. لإثبات **&lt; 5%** عدّل العتبة إلى `rate<0.05` في فرع واضح ووثّق النتيجة.

### جدول النتائج (يُملأ بعد التشغيل)

| السيناريو | مدة | VUs | http_req_failed | p95 latency (مثال dashboard) | iterations |
|-----------|-----|-----|-----------------|------------------------------|------------|
| A | 3m | 50 | — | — | — |
| B | 3m | 75 | — | — | — |

---

## 9. Phase 7 — إعادة التشغيل الآمن

- `sudo nginx -t && sudo systemctl reload nginx`  
- `sudo systemctl reload php8.4-fpm` (إن وُجد دعم reload)  
- عمال الطابور: `supervisorctl restart` للمجموعة الخاصة بمشروع دار الخبرة فقط إن وُجدت؛ وإلا خطط لهيكل منفصل لاحقاً.

---

## 10. Phase 10 — مزامنة GitHub النهائية

- بعد نجاح الإنتاج: تأكد أن **`origin/main`** يحتوي كل commits الإصلاح.  
- **لا تدفع** أسرار `.env` أو tokens.  
- رسالة commit مثال: `chore(release): production deploy sync, resilience, k6 baselines`

---

## 11. Phase 11 — قائمة التحقق النهائية (No Drift)

- [ ] Token المسرب **مُبطَل**  
- [ ] محلي: لا تغييرات عالقة أو تم commit/push  
- [ ] GitHub: `main` يطابق آخر إصدار مرغوب  
- [ ] VPS: `git status` نظيف بعد `reset --hard origin/main`  
- [ ] `.env` مطابق للسياسة (Redis، trusted IPs)  
- [ ] `php artisan production:verify` ناجح  
- [ ] k6 50 و 75 منجزان ومُوثَّقان  
- [ ] جدول before/after مكتمل  

حتى اكتمال كل البنود: **لا يُوقَّع** على «صفر انحراف مؤكد».

---

## 12. الخلاصة للإدارة

المشروع يمتلك أساساً قوياً (Redis، k6 على الخادم، مرونة في `resilience`)، لكن **حالة التزامن الحالية** بين المحلي وGitHub وVPS **لا تسمح** بادعاء جاهزية مؤسساتية كاملة. المسار الصحيح: **توحيد Git أولاً**، ثم نشر مُؤتمت/منضبط، ثم قياس أداء حقيقي بـ k6 وتثبيت عتبة 5%، مع احترام **الخادم المشترك** في كل إعادة تشغيل.

---

**إعداد التقرير:** وكيل إصدار وSRE — بدون تنفيذ `git reset --hard` أو `k6` بكلمات مرور على الإنتاج من بيئة الوكيل، وبدون تخزين أسرار المستخدم.
