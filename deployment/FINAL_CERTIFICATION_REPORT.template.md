# تقرير الشهادة النهائية (قالب)

املأ هذا الملف بعد اكتمال الفحوصات واحفظ نسخة بتاريخ (مثلاً `FINAL_CERTIFICATION_REPORT-2026-03-28.md`).

**مزامنة الكود:** نفّذ `git push origin main` ثم راقب سير عمل **Deploy production** في GitHub Actions (إن وُجدت أسرار النشر) قبل اعتبار الإنتاج محدّثاً بالـ SHA المذكور أدناه.

## 1. البيئة

| الحقل | القيمة |
|--------|--------|
| التاريخ | |
| الموقع / BASE_URL | |
| إصدار التطبيق (git SHA) | |
| PHP / Laravel | |

## 2. Playwright — `qa-cert`

- الأمر: `PLAYWRIGHT_BASE_URL=… CI=1 npx playwright test --project=qa-cert --workers=1`
- على VPS: `bash deployment/vps-playwright-qa.sh` (اختياري: `PLAYWRIGHT_QA_LIGHT=0` لمسار كامل)
- النتيجة: ☐ نجاح 4/4 ☐ فشل (وصف مختصر)

## 3. تحميل k6 (اختياري)

- API: `npm run load-test:api-v1:cert` مع `BASE_URL` و`API_EMAIL` / `API_PASSWORD` المناسبين للبيئة
- صحة: `npm run load-test:k6:health -- -e BASE_URL=…`
- ويب CRM (دخول حقيقي): `K6_EMAIL=… K6_PASSWORD=… npm run load-test:k6:web-crm-smoke -- -e BASE_URL=…`
- النتيجة: ☐ تم ☐ لم يُنفَّذ

## 4. Lighthouse (اختياري)

- الأمر: `npm run lighthouse:cert` أو `LIGHTHOUSE_URL=… node scripts/lighthouse-cert.mjs`
- ملف JSON: `storage/app/lighthouse-cert.json`
- ملخص الأداء (من JSON أو من واجهة Lighthouse): Performance score ≈ ___

## 5. قاعدة البيانات

- `php scripts/verify-performance-indexes.php`: ☐ نجح
- استعلامات بطيئة: راجع `storage/logs/laravel.log` بحثاً عن `Slow query` عند `OBSERVABILITY_SLOW_QUERY_MS` (افتراضي 1000 ms). على MySQL يمكن تفعيل `slow_query_log` على الخادم لتحليل إضافي.

## 6. التوقيع

- المنفّذ: _______________
- الملاحظات: _______________
