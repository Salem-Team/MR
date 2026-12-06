#!/usr/bin/env node
/**
 * التحقق الشامل: باك (Laravel) + فرونت (Vite/build) بعدة طرق.
 * الاستخدام:
 *   npm run verify-system        — فحص الباك + وجود ملفات الفرونت + وجود البناء
 *   npm run verify-system:build  — مثل أعلاه + تشغيل البناء مرتين والتحقق من نجاحه
 */
import { readFileSync, existsSync } from 'fs';
import { join, dirname, resolve } from 'path';
import { fileURLToPath } from 'url';
import { execSync } from 'child_process';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const publicDir = resolve(root, 'public');
const manifestPath = resolve(publicDir, 'build', 'manifest.json');

let ok = 0;
let fail = 0;

function check(name, condition, msg) {
  if (condition) {
    console.log('  ✓', name, msg || '');
    ok++;
    return true;
  }
  console.log('  ✗', name, msg || '');
  fail++;
  return false;
}

function run(cmd, opts = {}) {
  try {
    return execSync(cmd, { encoding: 'utf8', cwd: root, timeout: 60000, ...opts });
  } catch (e) {
    return null;
  }
}

console.log('=== التحقق الشامل من النظام (فرونت + باك) ===\n');

// --- باك ---
console.log('1) الباك (Laravel)');
check('مجلد المشروع', existsSync(join(root, 'artisan')), '');
check('ملف .env', existsSync(join(root, '.env')), '');
const phpConfig = run('php artisan config:clear 2>&1');
check('تهيئة Laravel (config:clear)', phpConfig !== null && !phpConfig.includes('Error'), '');
const routes = run('php artisan route:list 2>&1');
check('مسارات التطبيق (route:list)', routes !== null && routes.includes('GET'), '');
const landing = run('php artisan landing:check 2>&1');
check('جاهزية الصفحة الرئيسية (landing:check)', landing !== null && (landing.includes('OK') || landing.includes('✓')), '');

// --- فرونت: بناء ---
console.log('\n2) الفرونت (البناء)');
const hasManifest = existsSync(manifestPath);
let mainEntryExists = false;
if (hasManifest) {
  try {
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const mainEntry = manifest['resources/js/main.js']?.file;
    if (mainEntry) mainEntryExists = existsSync(join(publicDir, 'build', mainEntry));
  } catch (_) {}
}
check('public/build/manifest.json', hasManifest, '');
check('ملف المدخل الرئيسي للبناء', mainEntryExists, '');

// --- فرونت: نقطة الدخول ---
console.log('\n3) ملفات الفرونت الأساسية');
check('resources/js/main.js', existsSync(join(root, 'resources', 'js', 'main.js')), '');
check('vite.config.js', existsSync(join(root, 'vite.config.js')), '');
check('resources/views/app.blade.php', existsSync(join(root, 'resources', 'views', 'app.blade.php')), '');

// --- تشغيل البناء مرتين (إذا RUN_BUILD=1) ---
const runBuild = process.argv.includes('--build');
if (runBuild) {
  console.log('\n4) تشغيل البناء (مرة أولى)');
  const build1 = run('npx vite build 2>&1', { timeout: 600000 });
  const build1Ok = build1 !== null && build1.includes('built in') && !build1.includes('error during build');
  check('البناء الأول', build1Ok, build1Ok ? '' : '— راجع أعلاه أو نفّذ npm run build يدوياً');

  if (build1Ok) {
    console.log('\n5) تشغيل البناء (مرة ثانية للتحقق)');
    const build2 = run('npx vite build 2>&1', { timeout: 600000 });
    const build2Ok = build2 !== null && build2.includes('built in') && !build2.includes('error during build');
    check('البناء الثاني', build2Ok, build2Ok ? 'متسق' : '');
  }
}

// --- النتيجة ---
console.log('\n=== النتيجة ===');
if (fail === 0) {
  console.log('جميع الفحوصات نجحت. النظام جاهز (فرونت + باك).');
} else {
  console.log(`فشل ${fail} فحص. راجع الأعلى.`);
  if (!hasManifest) {
    console.log('\nلإصلاح البناء: أغلق Cursor والطرفيات ثم من PowerShell:');
    console.log('  Remove-Item -Recurse -Force node_modules');
    console.log('  npm install --legacy-peer-deps');
    console.log('  npm run build');
  }
}
process.exit(fail > 0 ? 1 : 0);
