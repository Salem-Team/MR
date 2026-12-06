/**
 * التحقق الشامل من أن التطبيق يعمل على المنفذ 8000 ولا توجد أصول مكسورة.
 * تشغيل: npm run verify  أو  node scripts/verify-app-8000.mjs
 * يشترط أن يكون الخادم يعمل: php artisan serve --port=8000
 * عند وجود public/hot يُختبر أيضاً أن Vite (5173) يُجيب 200 على العميل و main.js.
 */
import { existsSync, readFileSync } from 'fs';
import { dirname, resolve } from 'path';
import { fileURLToPath } from 'url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = resolve(__dirname, '..');

const BASE = 'http://127.0.0.1:8000';
const FETCH_TIMEOUT_MS = 15000;

async function fetchWithTimeout(url, opts = {}) {
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), FETCH_TIMEOUT_MS);
  try {
    const res = await fetch(url, { ...opts, signal: ctrl.signal, redirect: 'manual' });
    clearTimeout(t);
    return res;
  } catch (e) {
    clearTimeout(t);
    throw e;
  }
}

async function fetchOk(url, opts = {}) {
  const res = await fetchWithTimeout(url, opts);
  return { url, status: res.status, ok: res.ok };
}

function logStep(num, msg) {
  console.log(`\n${num}) ${msg}`);
}

async function main() {
  const errors = [];
  const warnings = [];

  logStep(1, 'التحقق من وصول الخادم على المنفذ 8000...');
  let pageRes;
  try {
    pageRes = await fetch(BASE + '/', { redirect: 'follow', signal: AbortSignal.timeout(FETCH_TIMEOUT_MS) });
  } catch (e) {
    if (e.name === 'AbortError') {
      errors.push('انتهت مهلة الطلب. تأكد أن الخادم يعمل: php artisan serve --port=8000');
    } else if (e.cause?.code === 'ECONNREFUSED' || (e.message && e.message.includes('ECONNREFUSED'))) {
      errors.push('الخادم غير مشغّل على المنفذ 8000. شغّل: php artisan serve --port=8000');
    } else {
      errors.push('لا يمكن الاتصال بالخادم على ' + BASE + ' — تأكد من تشغيل: php artisan serve --port=8000');
    }
    if (e.message && e.name !== 'AbortError') errors.push('التفاصيل: ' + e.message);
    printResult(errors, warnings);
    process.exit(1);
  }

  const finalUrl = pageRes.url;
  const status = pageRes.status;
  if (status !== 200 && status !== 302) {
    errors.push(`الصفحة (${finalUrl}): تم استلام ${status} بدلاً من 200`);
  } else {
    console.log('   الاستجابة:', status, finalUrl.replace(BASE, ''));
  }

  let html = await pageRes.text();
  if (status === 302) {
    const loginUrl = pageRes.headers.get('location');
    const toFetch = loginUrl ? (loginUrl.startsWith('http') ? loginUrl : new URL(loginUrl, BASE).href) : BASE + '/login';
    const loginRes = await fetch(toFetch, { redirect: 'follow', signal: AbortSignal.timeout(FETCH_TIMEOUT_MS) });
    if (loginRes.status !== 200) errors.push(`صفحة تسجيل الدخول: ${loginRes.status} بدلاً من 200`);
    else html = await loginRes.text();
  }
  if (!html || html.length < 100) {
    errors.push('استجابة الصفحة فارغة أو قصيرة جداً');
  }

  logStep(2, 'التحقق من هيكل الصفحة (id="app", Inertia)...');
  const hasApp = html.includes('id="app"') || html.includes("id='app'");
  const hasInertia = html.includes('data-page') || html.includes('@inertia');
  if (!hasApp) errors.push('لم يُعثر على id="app" في الصفحة');
  if (!hasInertia) warnings.push('لم يُعثر على علامة Inertia (data-page) — قد تكون الصفحة غير تفاعلية');
  console.log('   id="app" =', hasApp, ', Inertia =', hasInertia);

  logStep('2b', 'التحقق من رابط CSS الشامل من /build/ (بدون Vite dev)...');
  const usesViteDevInPage = html.includes('localhost:5173') || html.includes('127.0.0.1:5173');
  const hasBuildStylesheet = /<link[^>]+rel=["']stylesheet["'][^>]+href=["'][^"']*\/build\/[^"']+\.css[^"']*["']/i.test(html);
  if (!usesViteDevInPage && !hasBuildStylesheet) {
    errors.push('لا يوجد <link rel="stylesheet"> لملف .css من /build/ — غالباً ستظهر الواجهة بلا تنسيق (تحقق من vite_global_stylesheet_href في app.blade).');
  } else if (hasBuildStylesheet) {
    console.log('   وُجد رابط stylesheet لملف CSS من البناء.');
  } else {
    console.log('   تخطي فحص CSS (وضع Vite dev 5173).');
  }

  const scriptSrcs = [...html.matchAll(/<script[^>]+src=["']([^"']+)["']/gi)].map((m) => m[1]);
  const linkHrefs = [...html.matchAll(/<link[^>]+href=["']([^"']+)["']/gi)].map((m) => m[1]);
  const buildScripts = scriptSrcs.filter((s) => s.includes('/build/') && (s.includes('.js') || s.includes('.css')));
  const buildLinks = linkHrefs.filter((s) => s.includes('/build/'));
  const allBuildAssets = [...new Set([...buildScripts, ...buildLinks])];

  logStep(3, 'التحقق من أصول البناء (' + allBuildAssets.length + ' رابط)...');
  let broken = 0;
  for (const src of allBuildAssets) {
    const url = src.startsWith('http') ? src : new URL(src, BASE).href;
    try {
      const r = await fetchOk(url);
      if (!r.ok && r.status !== 304) {
        errors.push(`أصل مكسور: ${url} => ${r.status}`);
        broken++;
      }
    } catch (e) {
      errors.push(`فشل جلب الأصل: ${url} — ${e.message || e}`);
      broken++;
    }
  }
  if (broken === 0) console.log('   تم التحقق من جميع الأصول بنجاح (لا توجد روابط مكسورة).');

  logStep('3b', 'التحقق من Vite (public/hot + طلبات 5173)...');
  const hotPath = resolve(PROJECT_ROOT, 'public/hot');
  let viteOrigin = null;
  if (existsSync(hotPath)) {
    try {
      const line = readFileSync(hotPath, 'utf8').trim().split(/\r?\n/)[0];
      if (/^https?:\/\//.test(line)) viteOrigin = line.replace(/\/$/, '');
    } catch (_) {}
  }
  if (viteOrigin) {
    const viteChecks = [
      [`${viteOrigin}/@vite/client`, 60_000],
      [`${viteOrigin}/resources/js/main.js`, 120_000],
    ];
    for (const [url, ms] of viteChecks) {
      try {
        const ctrl = new AbortController();
        const t = setTimeout(() => ctrl.abort(), ms);
        const r = await fetch(url, { signal: ctrl.signal, redirect: 'manual' });
        clearTimeout(t);
        if (!r.ok && r.status !== 304)
          errors.push(`Vite: ${url} => ${r.status} (توقّع 200 — إن كان 504 نفّذ npm run clear-cache:vite وأعد تشغيل npm run dev)`);
        else console.log('   Vite:', r.status, url.replace(viteOrigin, '') || '/');
      } catch (e) {
        errors.push(`Vite غير متاح: ${url} — ${e.name === 'AbortError' ? 'انتهت المهلة' : e.message || e}`);
      }
    }
  } else if (usesViteDevInPage) {
    warnings.push('الصفحة تشير إلى 5173 لكن public/hot غير موجود — قد يكون مسار التطوير غير متسق.');
  }

  logStep(4, 'التحقق من manifest.json...');
  let manifestOk = false;
  try {
    const manifestRes = await fetchWithTimeout(BASE + '/build/manifest.json', { redirect: 'follow' });
    if (!manifestRes.ok) {
      errors.push('manifest.json غير متوفر أو خطأ: ' + manifestRes.status);
    } else {
      const json = await manifestRes.json();
      if (json && typeof json === 'object') {
        manifestOk = true;
        console.log('   manifest.json صالح ويحتوي على مدخلات البناء.');
      } else {
        errors.push('manifest.json ليس كائناً JSON صالحاً');
      }
    }
  } catch (e) {
    errors.push('فشل جلب manifest.json: ' + (e.message || e));
  }

  if (html.includes('localhost:5173') || html.includes('127.0.0.1:5173')) {
    warnings.push('الصفحة تحتوي على مراجع لـ Vite dev (5173) — للتشغيل على 8000 يُفضّل استخدام الأصول المُبناة (npm run build).');
  }

  printResult(errors, warnings);
  if (errors.length > 0) process.exit(1);
  console.log('\nالنتيجة: التطبيق يعمل على المنفذ 8000 والتحقق تم بنجاح.\n');
}

function printResult(errors, warnings) {
  if (warnings.length) {
    console.log('\nتحذيرات:');
    warnings.forEach((w) => console.log(' -', w));
  }
  if (errors.length) {
    console.error('\nأخطاء:');
    errors.forEach((e) => console.error(' -', e));
  }
}

main().catch((err) => {
  console.error('فشل التحقق:', err.message);
  process.exit(1);
});
