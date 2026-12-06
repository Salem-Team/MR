#!/usr/bin/env node
/**
 * Superadmin module routes with PLAYWRIGHT_FAIL_ON_CONSOLE=1 (cross-platform).
 */
import { spawnSync } from 'node:child_process';

const env = { ...process.env, PLAYWRIGHT_FAIL_ON_CONSOLE: '1' };
const r = spawnSync(
  'npx',
  ['playwright', 'test', '--project=superadmin-modules', '--workers=1'],
  { env, stdio: 'inherit', shell: true },
);
process.exit(r.status ?? 1);
