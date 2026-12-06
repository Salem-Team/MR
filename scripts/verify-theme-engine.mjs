#!/usr/bin/env node
/**
 * يتحقق أن محرك الثيم (CSS + TS) متطابق — بدون متصفح.
 * تشغيل: npm run verify:theme-engine
 */
import { readFileSync } from 'fs'
import { join } from 'path'

const ROOT = process.cwd()
const SCSS = join(ROOT, 'resources/assets/styles/enterprise-design-tokens.scss')
const CONFIG = join(ROOT, 'resources/js/@core/stores/config.ts')

function expectIn(file, label, re) {
  const raw = readFileSync(file, 'utf8')
  if (!re.test(raw)) {
    console.error(`FAIL: ${label} — pattern not found in ${file}`)
    process.exit(1)
  }
}

try {
  expectIn(SCSS, ':root --bg light', /--bg:\s*#ffffff/i)
  expectIn(SCSS, 'dark --bg', /--bg:\s*#0f172a/i)
  expectIn(SCSS, 'dark --text', /--text:\s*#f1f5f9/i)
  expectIn(SCSS, '.dark block', /--bg:\s*#0f172a/i)
  expectIn(CONFIG, 'THEME_SURFACES.dark.bg', /dark:\s*\{[^}]*bg:\s*['"]#0f172a['"]/s)
  expectIn(CONFIG, 'THEME_SURFACES.dark.chrome', /chrome:\s*['"]#1e293b['"]/)
  expectIn(CONFIG, 'THEME_SURFACES.light.bg', /light:\s*\{\s*bg:\s*['"]#ffffff['"]/)
  console.log('OK: theme engine tokens aligned (SCSS :root / dark + config.ts THEME_SURFACES).')
  process.exit(0)
} catch (e) {
  console.error(e)
  process.exit(1)
}
