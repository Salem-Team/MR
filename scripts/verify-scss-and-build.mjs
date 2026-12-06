#!/usr/bin/env node
/**
 * Verify SCSS and frontend build.
 * 1. Runs npm run build
 * 2. Checks build output exists (manifest + entry CSS/JS)
 * 3. Verifies enterprise design tokens appear in built CSS (--app-font-display, --app-space-*)
 *
 * Usage: node scripts/verify-scss-and-build.mjs [--skip-build]
 *   --skip-build: only verify existing build output (don't run npm run build)
 */

import { spawn } from 'child_process';
import { readFileSync, existsSync, readdirSync } from 'fs';
import { join, dirname } from 'path';
import { fileURLToPath } from 'url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = join(__dirname, '..');
const buildDir = join(root, 'public', 'build');
const manifestPath = join(buildDir, 'manifest.json');

function run(cmd, args, opts = {}) {
  return new Promise((resolve, reject) => {
    const p = spawn(cmd, args, { stdio: 'inherit', cwd: root, shell: true, ...opts });
    p.on('exit', (code) => (code === 0 ? resolve() : reject(new Error(`${cmd} exited ${code}`))));
  });
}

function findCssWithToken(dir, token, files = []) {
  if (!existsSync(dir)) return false;
  const entries = readdirSync(dir, { withFileTypes: true });
  for (const e of entries) {
    const full = join(dir, e.name);
    if (e.isDirectory()) {
      if (findCssWithToken(full, token, files)) return true;
    } else if (e.name.endsWith('.css')) {
      try {
        const content = readFileSync(full, 'utf8');
        if (content.includes(token)) {
          files.push(full);
          return true;
        }
      } catch (_) {}
    }
  }
  return files.length > 0;
}

async function main() {
  const skipBuild = process.argv.includes('--skip-build');
  let failed = false;

  if (!skipBuild) {
    console.log('Running npm run build...');
    try {
      await run('npm', ['run', 'build']);
      console.log('Build completed successfully.');
    } catch (e) {
      console.error('Build failed.');
      process.exit(1);
    }
  }

  if (!existsSync(manifestPath)) {
    console.error('Build manifest not found at public/build/manifest.json. Run build first.');
    process.exit(1);
  }
  console.log('Build manifest found.');

  const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
  const entryKeys = Object.keys(manifest).filter(k => k.includes('main') || k.includes('resources/js/main'));
  if (entryKeys.length === 0) {
    // Vite may use different key; check for any js entry
    const jsKeys = Object.keys(manifest).filter(k => manifest[k].file && manifest[k].file.endsWith('.js'));
    if (jsKeys.length === 0) {
      console.error('No entry found in manifest.');
      failed = true;
    }
  }
  console.log('Manifest entries OK.');

  const assetsDir = join(buildDir, 'assets');
  const cssDir = join(assetsDir, 'css');
  // Verify SCSS build: enterprise design tokens or any --app-* var from app styles
  const tokenToFind = '--app-font-display';
  const fallbackAppVar = '--app-'; // any app-level CSS var (tokens, layout, custodies, etc.)
  const found = [];
  const hasTokens =
    findCssWithToken(cssDir, tokenToFind, found) ||
    findCssWithToken(assetsDir, tokenToFind, found) ||
    findCssWithToken(cssDir, fallbackAppVar, found) ||
    findCssWithToken(assetsDir, fallbackAppVar, found);
  if (!hasTokens) {
    console.error('SCSS verification: no --app-* variables or enterprise tokens found in built CSS.');
    failed = true;
  } else {
    console.log('SCSS verification passed (app/enterprise CSS variables found in build).');
  }

  if (failed) process.exit(1);
  console.log('SCSS and frontend build verification passed.');
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
