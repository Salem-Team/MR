/**
 * تحقق من موقع الإنتاج (أصول البناء، الصفحة، manifest).
 * تشغيل: npm run verify:production
 * أو: PRODUCTION_URL=https://example.com node scripts/verify-production-site.mjs
 *
 * لا يرسل بيانات دخول — يفحص المسارات العامة والأصول المُستخرجة من HTML فقط.
 */
const BASE = (process.env.PRODUCTION_URL || 'https://dar-elkhebra.rootk-eg.com').replace(/\/+$/, '');
const FETCH_TIMEOUT_MS = 25000;

async function fetchWithTimeout(url, opts = {}) {
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), FETCH_TIMEOUT_MS);
  try {
    const res = await fetch(url, { redirect: 'manual', ...opts, signal: ctrl.signal });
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

async function main() {
  const errors = [];
  const warnings = [];

  logStep(1, `التحقق من الاستجابة: ${BASE}/`);
  let pageRes;
  try {
    pageRes = await fetch(BASE + '/', {
      redirect: 'follow',
      headers: { Accept: 'text/html,application/xhtml+xml' },
      signal: AbortSignal.timeout(FETCH_TIMEOUT_MS),
    });
  } catch (e) {
    if (e.name === 'AbortError') {
      errors.push('انتهت مهلة الطلب — تحقق من الشبكة أو جدار الحماية.');
    } else {
      errors.push('لا يمكن الاتصال بـ ' + BASE + ' — ' + (e.message || e));
    }
    printResult(errors, warnings);
    process.exit(1);
  }

  const status = pageRes.status;
  if (status !== 200 && status !== 302) {
    errors.push(`الصفحة الرئيسية: ${status} (متوقع 200 أو 302)`);
  } else {
    console.log('   الحالة:', status, pageRes.url);
  }

  let html = await pageRes.text();
  if (status === 302) {
    const loc = pageRes.headers.get('location');
    const toFetch = loc ? (loc.startsWith('http') ? loc : new URL(loc, BASE).href) : BASE + '/login';
    const follow = await fetch(toFetch, { redirect: 'follow', signal: AbortSignal.timeout(FETCH_TIMEOUT_MS) });
    if (follow.status !== 200) errors.push(`إعادة التوجيه: ${follow.status}`);
    else html = await follow.text();
  }

  if (!html || html.length < 80) {
    errors.push('HTML قصير جداً أو فارغ');
  }

  logStep(2, 'هيكل الصفحة (app / Inertia)...');
  const hasApp = html.includes('id="app"') || html.includes("id='app'");
  const hasInertia = html.includes('data-page') || html.includes('@inertia');
  if (!hasApp) warnings.push('لم يُعثر على id="app"');
  if (!hasInertia) warnings.push('لم تُعثر على علامات Inertia في HTML الأولي');
  console.log('   id="app" =', hasApp, ', Inertia =', hasInertia);

  const scriptSrcs = [...html.matchAll(/<script[^>]+src=["']([^"']+)["']/gi)].map((m) => m[1]);
  const linkHrefs = [...html.matchAll(/<link[^>]+href=["']([^"']+)["']/gi)].map((m) => m[1]);
  const buildScripts = scriptSrcs.filter((s) => s.includes('/build/') && (s.includes('.js') || s.includes('.css')));
  const buildLinks = linkHrefs.filter((s) => s.includes('/build/'));
  const allBuildAssets = [...new Set([...buildScripts, ...buildLinks])];

  logStep(3, 'أصول /build/ المذكورة في HTML (' + allBuildAssets.length + ')...');
  let broken = 0;
  for (const src of allBuildAssets) {
    const url = src.startsWith('http') ? src : new URL(src, BASE).href;
    try {
      const r = await fetchOk(url, { redirect: 'follow' });
      if (!r.ok && r.status !== 304) {
        errors.push(`أصل مكسور: ${url} => ${r.status}`);
        broken++;
      }
    } catch (e) {
      errors.push(`فشل جلب: ${url} — ${e.message || e}`);
      broken++;
    }
  }
  if (broken === 0 && allBuildAssets.length) {
    console.log('   جميع أصول HTML المُستخرجة تستجيب (200/304).');
  }

  logStep(4, 'manifest.json + جميع أصول الـ chunks...');
  /** يجمع كل ملفات JS/CSS من manifest (يشمل سلسلة imports) — يكتشف 404 بعد النشر */
  function collectManifestAssetPaths(manifest) {
    const paths = new Set();
    const seen = new Set();
    function walk(key) {
      if (!key || seen.has(key)) return;
      seen.add(key);
      const entry = manifest[key];
      if (!entry || typeof entry !== 'object') return;
      if (typeof entry.file === 'string') paths.add('/build/' + entry.file);
      if (Array.isArray(entry.css)) {
        entry.css.forEach((p) => {
          if (typeof p === 'string') paths.add('/build/' + p);
        });
      }
      if (Array.isArray(entry.imports)) {
        entry.imports.forEach((k) => walk(k));
      }
    }
    try {
      Object.keys(manifest).forEach((k) => walk(k));
    } catch (_) {}
    return [...paths];
  }

  try {
    const manifestRes = await fetchWithTimeout(BASE + '/build/manifest.json', { redirect: 'follow' });
    if (!manifestRes.ok) {
      warnings.push('manifest.json: ' + manifestRes.status + ' (قد يكون مخفياً في الإنتاج)');
    } else {
      const json = await manifestRes.json();
      if (json && typeof json === 'object') {
        console.log('   manifest.json: صالح،', Object.keys(json).length, 'مدخل');
        const assetPaths = collectManifestAssetPaths(json);
        console.log('   مسارات أصول مُشتقة:', assetPaths.length);
        let chunkBroken = 0;
        for (const p of assetPaths) {
          const url = new URL(p, BASE).href;
          try {
            const r = await fetchOk(url, { redirect: 'follow' });
            if (!r.ok && r.status !== 304) {
              errors.push(`ملف من الـ manifest غير متاح: ${url} => ${r.status}`);
              chunkBroken++;
              if (chunkBroken >= 12) {
                errors.push('… توقف بعد 12 ملفاً مكسوراً (راجع النشر والكاش)');
                break;
              }
            }
          } catch (e) {
            errors.push(`فشل جلب ملف manifest: ${url} — ${e.message || e}`);
            chunkBroken++;
            if (chunkBroken >= 12) break;
          }
        }
        if (chunkBroken === 0 && assetPaths.length) {
          console.log('   جميع ملفات الـ manifest المشتقة تستجيب.');
        }
      }
    }
  } catch (e) {
    warnings.push('manifest.json: ' + (e.message || e));
  }

  logStep(5, 'مسارات عامة إضافية...');
  try {
    const r = await fetchWithTimeout(BASE + '/login', { method: 'GET', redirect: 'follow' });
    console.log('   /login →', r.status);
    if (r.status !== 200 && r.status !== 302) {
      warnings.push(`/login: استجابة غير متوقعة ${r.status}`);
    }
  } catch (e) {
    warnings.push('/login: ' + (e.message || e));
  }
  try {
    const r = await fetchWithTimeout(BASE + '/sanctum/csrf-cookie', { method: 'GET', redirect: 'follow' });
    console.log('   /sanctum/csrf-cookie →', r.status);
  } catch (e) {
    warnings.push('/sanctum/csrf-cookie: ' + (e.message || e));
  }

  logStep(6, 'Smoke: مسارات رئيسية موسعة (هيكل Inertia — بدون جلسة قد تُوجَّه لـ /login)...');
  const smokePaths = [
    '/dashboard',
    '/branches',
    '/finance',
    '/finance/chart-of-accounts',
    '/finance/journal-entries',
    '/finance/fiscal-periods',
    '/finance/invoices',
    '/finance/government-invoices',
    '/finance/credit-notes',
    '/finance/payments',
    '/finance/bank-accounts',
    '/finance/reconciliations',
    '/finance/expenses',
    '/finance/petty-cash',
    '/finance/reports/trial-balance',
    '/finance/reports/balance-sheet',
    '/finance/reports/income-statement',
    '/finance/reports/accounts-receivable',
    '/finance/reports/accounts-payable',
    '/finance/reports/expense-report',
    '/finance/reports/project-profitability',
    '/finance/reports/custom',
    '/hr',
    '/hr/employees',
    '/hr/departments',
    '/hr/designations',
    '/hr/shifts',
    '/hr/salaries',
    '/hr/salaries/inventory',
    '/clients',
    '/custodies',
    '/account/settings',
  ];
  for (const p of smokePaths) {
    try {
      const r = await fetchWithTimeout(BASE + p, {
        redirect: 'follow',
        headers: { Accept: 'text/html,application/xhtml+xml' },
      });
      const text = (await r.text()).slice(0, 16000);
      const hasShell = text.includes('id="app"') || text.includes('data-page');
      if (r.ok && !hasShell) {
        warnings.push(`Smoke ${p}: استجابة 200 لكن بدون id="app" أو data-page`);
      }
      console.log('   ', p, '→', r.status, hasShell ? '(هيكل تطبيق OK)' : '(بدون هيكل — راجع)');
    } catch (e) {
      warnings.push(`Smoke ${p}: ${e.message || e}`);
    }
  }

  logStep(7, 'Service Worker / Offline cache policy checks...');
  try {
    const swRes = await fetchWithTimeout(BASE + '/sw-offline.js?v=15', { method: 'GET', redirect: 'follow' });
    const swText = await swRes.text();
    if (!swRes.ok) {
      warnings.push(`/sw-offline.js?v=15 returned ${swRes.status}`);
    } else {
      const hasPassthrough =
        swText.includes('build-assets-passthrough') ||
        (swText.includes('/build/') && swText.includes('pathname.startsWith'));
      if (!hasPassthrough) {
        warnings.push('SW policy may be stale: expected /build/ passthrough (no SW cache for Vite chunks).');
      } else {
        console.log('   sw-offline.js policy looks healthy (/build/ passthrough for Vite assets).');
      }
    }
  } catch (e) {
    warnings.push('/sw-offline.js check: ' + (e.message || e));
  }

  if (html.includes('localhost:5173') || html.includes('127.0.0.1:5173')) {
    warnings.push('HTML يشير إلى Vite dev (5173) — يجب npm run build للإنتاج.');
  }

  printResult(errors, warnings);
  if (errors.length > 0) process.exit(1);
  console.log('\nالنتيجة: التحقق من الإنتاج اكتمل بدون أخطاء حرجة.');
  console.log(
    'تذكير: بعد نشر غيّر فيه sw-offline أو أصول /build/، ننصح بتحديث قوي (Ctrl+Shift+R) أو إفراغ كاش الموقع لتفعيل Service Worker الجديد وتفادي خلط ملفات قديمة.\n',
  );
}

main().catch((err) => {
  console.error('فشل التحقق:', err.message);
  process.exit(1);
});
