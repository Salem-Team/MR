#!/usr/bin/env node
/**
 * Enterprise validation script: runs tests and optional health check.
 * Usage: node scripts/validate-enterprise.mjs [--health] [--skip-tests]
 */

import { spawn } from 'child_process';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = join(__dirname, '..');

function run(cmd, args, opts = {}) {
  return new Promise((resolve, reject) => {
    const p = spawn(cmd, args, { stdio: 'inherit', cwd: root, shell: true, ...opts });
    p.on('exit', (code) => (code === 0 ? resolve() : reject(new Error(`${cmd} exited ${code}`))));
  });
}

async function main() {
  const args = process.argv.slice(2);
  const skipTests = args.includes('--skip-tests');
  const health = args.includes('--health');

  let failed = false;

  if (!skipTests) {
    try {
      console.log('Running PHP tests...');
      await run('php', ['artisan', 'test']);
    } catch (e) {
      console.error('Tests failed.');
      failed = true;
    }
  }

  if (health) {
    try {
      const base = process.env.APP_URL || 'http://127.0.0.1:8000';
      const res = await fetch(`${base.replace(/\/$/, '')}/api/health`);
      const data = await res.json();
      if (data.status !== 'ok') {
        console.error('Health check failed:', data);
        failed = true;
      } else {
        console.log('Health check OK:', data);
      }
    } catch (e) {
      console.error('Health check request failed:', e.message);
      failed = true;
    }
  }

  process.exit(failed ? 1 : 0);
}

main();
