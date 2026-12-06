#!/usr/bin/env node
/**
 * Pre-dev: يُنفَّذ تلقائياً قبل `npm run dev` (عبر سكربت predev).
 * يمسح public/hot فقط افتراضياً. لا يُشغّل optimize:clear هنا حتى لا يتعارض مع
 * `php artisan serve` المُشغَّل بالتوازي (ويندوز: Access denied على bootstrap/cache).
 * كاش Laravel: npm run clear-cache قبل التشغيل أو PREDEV_OPTIMIZE_CLEAR=1 عند التشغيل المنفرد لـ Vite.
 * كاش deps داخل node_modules/.vite لا يُحذف افتراضياً
 * لأن حذفه عند كل تشغيل + فتح المتصفح بسرعة يسبب 504 Outdated Optimize Dep (تعارض ?v= hash).
 * لمسح deps عمداً: CLEAR_VITE_DEPS=1 npm run dev  أو npm run clear-cache:vite
 * Production: لا يُستدعى عند `npm run build`.
 */
import { rmSync, existsSync } from 'fs';
import { resolve, dirname } from 'path';
import { fileURLToPath } from 'url';
import { spawnSync } from 'child_process';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = resolve(__dirname, '..');

const viteCache = resolve(root, 'node_modules/.vite');
const hotFile = resolve(root, 'public/hot');
const clearViteDeps =
  process.env.CLEAR_VITE_DEPS === '1' || process.env.VITE_CLEAR_DEPS_CACHE === '1';
const runLaravelClear = process.env.PREDEV_OPTIMIZE_CLEAR === '1';

console.log('[predev] تنظيف بيئة التطوير...\n');

// 1) كاش Vite deps — اختياري فقط (الافتراضي: الإبقاء لتفادي 504 Outdated Optimize Dep)
if (clearViteDeps) {
  if (existsSync(viteCache)) {
    try {
      rmSync(viteCache, { recursive: true });
      console.log('[predev] ✓ تم حذف node_modules/.vite (CLEAR_VITE_DEPS=1)');
    } catch (e) {
      console.warn('[predev] تحذير: لم أستطع حذف .vite:', e.message);
    }
  } else {
    console.log('[predev] ✓ لا يوجد node_modules/.vite');
  }
} else {
  console.log('[predev] ✓ الإبقاء على كاش Vite deps (استخدم CLEAR_VITE_DEPS=1 أو npm run clear-cache:vite لمسحه)');
}

// 2) حذف ملف hot القديم (يُجنّب توجيه الأصول لسيرفر قديم)
// نمسح فقط — سيُعاد إنشاؤه بـ laravel-vite-plugin + ensure-hot-file plugin عند بدء الـ server
if (existsSync(hotFile)) {
  try {
    rmSync(hotFile);
    console.log('[predev] ✓ تم حذف public/hot (سيُعاد إنشاؤه تلقائياً عند بدء Vite)');
  } catch (e) {
    console.warn('[predev] تحذير: لم أستطع حذف public/hot:', e.message);
  }
}

// 3) مسح كاش Laravel — اختياري فقط (مع serve بالتوازي يسبب تعارض ملفات على ويندوز)
if (runLaravelClear) {
  const result = spawnSync('php', ['artisan', 'optimize:clear'], {
    cwd: root,
    stdio: 'inherit',
    shell: true,
  });
  if (result.status !== 0) {
    console.warn('[predev] تحذير: php artisan optimize:clear انتهى برمز غير صفري');
  } else {
    console.log('[predev] ✓ تم مسح كاش Laravel (PREDEV_OPTIMIZE_CLEAR=1)');
  }
} else {
  console.log('[predev] ✓ تخطي optimize:clear هنا — نفّذ عند الحاجة: npm run clear-cache');
}

console.log('\n[predev] جاهز. تشغيل Vite...');
console.log('[predev] انتظر حتى يظهر «VITE … ready» (قد يستغرق نحو 30s في أول تشغيل)، ثم افتح التطبيق من http://127.0.0.1:8000');
console.log('[predev] إن رأيت 504: أغلق كل تبويبات التطبيق → npm run kill-ports → npm run clear-cache:vite → npm run dev ثم افتح صفحة جديدة (أو Ctrl+Shift+R).\n');
