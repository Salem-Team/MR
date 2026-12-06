#!/usr/bin/env node
/**
 * التحقق من الفرونت: وضع التطوير (hot) ووضع البناء (manifest).
 * الاستخدام: node scripts/verify-frontend.mjs
 */
import { readFileSync, existsSync } from 'fs';
import { join, dirname, resolve } from 'path';
import { fileURLToPath } from 'url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const publicDir = resolve(root, 'public');
const hotPath = resolve(publicDir, 'hot');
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

console.log('التحقق من الفرونت (App CRM)\n');

// 1. وضع التطوير (hot)
const hasHot = existsSync(hotPath);
let hotUrl = null;
if (hasHot) {
  try {
    hotUrl = readFileSync(hotPath, 'utf8').trim();
  } catch (_) {}
}
check('ملف hot (وضع التطوير)', hasHot && hotUrl, hasHot ? `→ ${hotUrl}` : '— شغّل npm run dev');

// 2. وضع البناء
const hasManifest = existsSync(manifestPath);
let mainEntryExists = false;
if (hasManifest) {
  try {
    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const mainEntry = manifest['resources/js/main.js']?.file;
    if (mainEntry) {
      mainEntryExists = existsSync(join(publicDir, 'build', mainEntry));
    }
  } catch (_) {}
}
check('بناء الفرونت (public/build)', hasManifest && mainEntryExists, hasManifest && mainEntryExists ? 'manifest + مدخل رئيسي' : '— نفّذ npm run build');

console.log('');
if (fail === 0) {
  console.log('الفرونت جاهز: يمكن تحميل الأصول من', hasHot ? 'خادم Vite (dev)' : 'البناء (production).');
} else {
  console.log('لتشغيل الفرونت محلياً: npm run dev');
  console.log('للبناء للإنتاج: npm run build (بعد إصلاح node_modules إن لزم)');
}
process.exit(fail > 0 ? 1 : 0);
