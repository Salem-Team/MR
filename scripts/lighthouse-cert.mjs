/**
 * Lighthouse — فئة الأداء فقط، وضع سطح المكتب (شهادة خفيفة).
 * يتطلب Chrome/Chromium على الجهاز. التشغيل: npm run lighthouse:cert
 *
 * متغيرات:
 *   LIGHTHOUSE_URL — افتراضي: PRODUCTION_URL أو https://dar-elkhebra.rootk-eg.com/login
 *   LIGHTHOUSE_OUT — مسار ملف JSON الناتج (افتراضي: storage/app/lighthouse-cert.json)
 */
import { spawnSync } from 'node:child_process';
import { mkdirSync, existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { platform } from 'node:os';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = resolve(__dirname, '..');
const url = (
  process.env.LIGHTHOUSE_URL ||
  process.env.PRODUCTION_URL ||
  'https://dar-elkhebra.rootk-eg.com/login'
).replace(/\/+$/, '');
const outPath = resolve(root, process.env.LIGHTHOUSE_OUT || 'storage/app/lighthouse-cert.json');
const outDir = dirname(outPath);
if (!existsSync(outDir)) {
  mkdirSync(outDir, { recursive: true });
}

const args = [
  '--yes',
  'lighthouse',
  url,
  '--only-categories=performance',
  '--preset=desktop',
  '--output=json',
  `--output-path=${outPath}`,
  '--quiet',
  '--chrome-flags=--headless=new --disable-gpu --no-sandbox',
];

const env = { ...process.env, npm_config_yes: 'true' };
const npxCmd = platform() === 'win32' ? 'npx.cmd' : 'npx';
const r = spawnSync(npxCmd, args, { cwd: root, stdio: 'inherit', env, shell: platform() === 'win32' });

if (r.error) {
  console.error(r.error.message || r.error);
  process.exit(1);
}

if (r.status !== 0) {
  console.error(
    '\nفشل Lighthouse. تأكد من تثبيت Chrome، أو جرّب: npm run verify:production\n',
  );
  process.exit(r.status ?? 1);
}

console.log('\nLighthouse JSON:', outPath);
