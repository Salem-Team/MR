#!/usr/bin/env node
/**
 * CI guard: fail fast if Vite build output is missing or empty.
 * Expects public/build/manifest.json (Laravel Vite plugin).
 */
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.dirname(fileURLToPath(import.meta.url))
const cwd = path.resolve(root, '../..')
const buildDir = path.join(cwd, 'public', 'build')
const manifestPath = path.join(buildDir, 'manifest.json')

function fail(msg) {
  console.error(`::error::${msg}`)
  process.exit(1)
}

if (!fs.existsSync(manifestPath)) {
  fail(`Missing ${path.relative(cwd, manifestPath)} — run npm run build`)
}

let manifest
try {
  manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'))
} catch (e) {
  fail(`Invalid JSON in manifest: ${e?.message || e}`)
}

const keys = Object.keys(manifest)
if (keys.length < 2) {
  fail(`manifest.json has too few entries (${keys.length})`)
}

const hasMain = keys.some(
  (k) =>
    k.replace(/\\/g, '/').includes('main.js')
    || k.replace(/\\/g, '/').includes('main.ts'),
)
if (!hasMain) {
  fail('manifest.json has no resources/js/main entry')
}

const sample = keys.slice(0, 5).map((k) => {
  const ent = manifest[k]
  const file = ent && typeof ent === 'object' ? ent.file || ent.src : null
  return file ? `${k} → ${file}` : k
})
console.log(`OK: Vite manifest valid (${keys.length} entries). Sample: ${sample.join('; ')}`)
