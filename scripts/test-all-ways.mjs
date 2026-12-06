#!/usr/bin/env node
/**
 * اختبار بكل الطرق: باك، فرونت، تشغيل على 8000 والتحقق من الاستجابة.
 * الاستخدام: node scripts/test-all-ways.mjs
 */
import { execSync } from 'child_process';
import { existsSync, readFileSync } from 'fs';
import { join, dirname, resolve } from 'path';
import { fileURLToPath } from 'url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const results = [];

function run(cmd, opts = {}) {
  try {
    return execSync(cmd, { encoding: 'utf8', cwd: root, timeout: opts.timeout || 60000, ...opts });
  } catch (e) {
    return null;
  }
}

function ok(name, condition, detail = '') {
  results.push({ name, ok: !!condition, detail });
  console.log(condition ? '  ✓' : '  ✗', name, detail);
}

console.log('=== اختبار بكل الطرق (فرونت + باك + بورت 8000) ===\n');

// --- 1) الباك ---
console.log('1) الباك (Laravel)');
ok('config:clear', run('php artisan config:clear 2>&1') !== null);
ok('route:list', run('php artisan route:list 2>&1')?.includes('GET'));
ok('landing:check', run('php artisan landing:check 2>&1')?.includes('✓') || run('php artisan landing:check 2>&1')?.includes('OK'));
ok('migrate:status', run('php artisan migrate:status 2>&1') !== null);

// --- 2) الفرونت (ملفات + بناء إن وُجد) ---
console.log('\n2) الفرونت');
ok('main.js', existsSync(join(root, 'resources/js/main.js')));
ok('vite.config.js', existsSync(join(root, 'vite.config.js')));
const manifestPath = join(root, 'public/build/manifest.json');
const hasManifest = existsSync(manifestPath);
ok('public/build (بناء)', hasManifest);
if (hasManifest) {
  try {
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const entry = manifest['resources/js/main.js']?.file;
    ok('ملف المدخل الرئيسي', entry && existsSync(join(root, 'public/build', entry)));
  } catch (_) {
    ok('ملف المدخل الرئيسي', false);
  }
}

// --- 3) التحقق من المنفذ 8000 (يُفترض أن السيرفر يعمل: php artisan serve --port=8000) ---
console.log('\n3) التحقق من الاستجابة على المنفذ 8000');
async function httpGet(url) {
  try {
    const ac = new AbortController();
    const t = setTimeout(() => ac.abort(), 8000);
    const res = await fetch(url, { signal: ac.signal });
    clearTimeout(t);
    return res.status;
  } catch (_) {
    return 0;
  }
}
const pingStatus = await httpGet('http://127.0.0.1:8000/ping');
const rootStatus = await httpGet('http://127.0.0.1:8000/');
ok('استجابة /ping (200)', pingStatus === 200, pingStatus ? `Status: ${pingStatus}` : '— شغّل السيرفر: php artisan serve --port=8000');
ok('استجابة / (200 أو 302)', rootStatus === 200 || rootStatus === 302, rootStatus ? `Status: ${rootStatus}` : '');

// --- النتيجة ---
const failed = results.filter(r => !r.ok);
console.log('\n=== النتيجة ===');
if (failed.length === 0) {
  console.log('جميع الاختبارات نجحت. المشروع يعمل (باك + فرونت) وعلى البورت 8000 بدون مشاكل.');
} else {
  console.log('فشل', failed.length, 'اختبار:', failed.map(f => f.name).join(', '));
}
process.exit(failed.length > 0 ? 1 : 0);
