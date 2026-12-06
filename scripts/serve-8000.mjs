#!/usr/bin/env node
/**
 * تحرير المنافذ 5173, 8000, 8001 ثم تشغيل Laravel على المنفذ 8000.
 * الاستخدام: npm run serve:8000
 */
import { spawn } from 'child_process';
import { platform } from 'os';
import { resolve, dirname } from 'path';
import { fileURLToPath } from 'url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = resolve(__dirname, '..');

async function killPorts() {
  const ports = [5173, 8000, 8001, 8080];
  if (platform() === 'win32') {
    const { execSync } = await import('child_process');
    try {
      for (const port of ports) {
        const out = execSync(`netstat -ano | findstr :${port}`, { encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] });
        const lines = out.trim().split('\n').filter(Boolean);
        const pids = new Set();
        for (const line of lines) {
          const parts = line.trim().split(/\s+/);
          const pid = parts[parts.length - 1];
          if (pid && /^\d+$/.test(pid) && pid !== '0') pids.add(pid);
        }
        for (const pid of pids) {
          try {
            execSync(`taskkill /F /PID ${pid}`, { stdio: 'ignore' });
            console.log(`[serve:8000] أوقفت العملية ${pid} (المنفذ ${port})`);
          } catch (_) {}
        }
      }
    } catch (_) {
      // لا عمليات على المنافذ
    }
    return;
  }
  try {
    const { default: killPort } = await import('kill-port');
    for (const port of ports) {
      try {
        await killPort(port);
        console.log(`[serve:8000] تحرير المنفذ ${port}`);
      } catch (_) {}
    }
  } catch (_) {
    console.log('[serve:8000] تخطي تحرير المنافذ (ثم تشغيل السيرفر)');
  }
}

await killPorts();
console.log('[serve:8000] تشغيل Laravel على http://127.0.0.1:8000\n');
const child = spawn('php', ['artisan', 'serve', '--port=8000'], {
  cwd: root,
  stdio: 'inherit',
});
child.on('error', (err) => {
  console.error(err);
  process.exit(1);
});
child.on('exit', (code) => process.exit(code ?? 0));
