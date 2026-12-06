#!/usr/bin/env node
/**
 * Runtime npm audit gate — blocks high/critical in production dependency scope.
 *
 * Command: npm audit --omit=dev --omit=optional --audit-level=high
 *
 * --omit=dev       Excludes devDependencies (Vite, ESLint, Playwright, etc.)
 * --omit=optional  Excludes optional peer links (e.g. vuetify → vite-plugin-vuetify → vite)
 * --audit-level=high  Blocks high and critical only
 *
 * Full npm audit (all scopes) is reported separately and is non-blocking.
 *
 * Usage: node scripts/ci/verify-npm-runtime-audit.mjs
 */
import { execSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { dirname, join } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const repoRoot = join(__dirname, '../..')

const RUNTIME_AUDIT_CMD = 'npm audit --omit=dev --omit=optional --audit-level=high'

function main() {
  try {
    execSync(RUNTIME_AUDIT_CMD, { cwd: repoRoot, stdio: 'inherit' })
    console.log(`Runtime npm audit: PASS (${RUNTIME_AUDIT_CMD})`)
    process.exit(0)
  }
  catch {
    console.error(`::error::Runtime npm audit: FAIL (${RUNTIME_AUDIT_CMD})`)
    console.error('High/critical vulnerability in production dependency scope.')
    process.exit(1)
  }
}

main()
