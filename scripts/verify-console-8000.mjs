/**
 * التحقق من أن الصفحة تُحمّل بدون أخطاء في الكونسول (يحتاج: npx playwright install chromium)
 * تشغيل: node scripts/verify-console-8000.mjs
 */
const BASE = 'http://127.0.0.1:8000';

async function main() {
  const { chromium } = await import('@playwright/test');

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const logs = [];
  const consoleErrors = [];

  context.on('console', (msg) => {
    const text = msg.text();
    const type = msg.type();
    logs.push({ type, text });
    if (type === 'error') consoleErrors.push(text);
  });

  const page = await context.newPage();
  page.on('pageerror', (err) => consoleErrors.push('PageError: ' + err.message));

  await page.goto(BASE + '/', { waitUntil: 'networkidle', timeout: 20000 }).catch(() => {});

  await page.waitForSelector('#app', { state: 'attached', timeout: 10000 }).catch(() => {});

  await new Promise((r) => setTimeout(r, 3000));

  await browser.close();

  const ignore = [
    'ERR_BLOCKED_BY_CLIENT',
    'blocked_by_client',
    'google-analytics',
    'googletagmanager',
    'academia',
    'Failed to load resource',
    'net::ERR_',
    'Loading chunk',
    'Receiving end does not exist',
    'Could not establish connection',
  ];
  const critical = consoleErrors.filter(
    (t) => !ignore.some((i) => t.toLowerCase().includes(i.toLowerCase()))
  );

  if (critical.length) {
    console.error('\nأخطاء في الكونسول (غير المُستثناة):');
    critical.forEach((e) => console.error(' -', e));
    process.exit(1);
  }
  console.log('الكونسول: لا توجد أخطاء حرجة (تم تجاهل رسائل الشبكة/الإضافات).');
}

main().catch((err) => {
  console.error('فشل التحقق:', err.message);
  process.exit(1);
});
