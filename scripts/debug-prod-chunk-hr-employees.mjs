/**
 * Production chunk / Inertia page debug for /hr/employees
 *
 * Focus: failed dynamic imports (404 MIME, SW cache), console errors, empty .inertia-page-root.
 *
 * Usage:
 *   PROD_EMAIL=... PROD_PASSWORD=... node scripts/debug-prod-chunk-hr-employees.mjs
 *   PROD_URL=https://dar-elkhebra.rootk-eg.com PROD_EMAIL=... PROD_PASSWORD=... node scripts/debug-prod-chunk-hr-employees.mjs
 *
 * Optional: DEBUG_UNREGISTER_SW=1 — unregister all service workers before navigation (isolates sw-offline.js caching issues)
 */
import { chromium } from 'playwright'

const base = (process.env.PROD_URL || 'https://dar-elkhebra.rootk-eg.com').replace(/\/$/, '')
const email = process.env.PROD_EMAIL || process.env.PLAYWRIGHT_E2E_EMAIL
const password = process.env.PROD_PASSWORD || process.env.PLAYWRIGHT_E2E_PASSWORD
const unregisterSw = process.env.DEBUG_UNREGISTER_SW === '1' || process.env.DEBUG_UNREGISTER_SW === 'true'

if (!email || !password) {
  console.error('Set PROD_EMAIL and PROD_PASSWORD (or PLAYWRIGHT_E2E_EMAIL / PLAYWRIGHT_E2E_PASSWORD)')
  process.exit(1)
}

const consoleLines = []
const failedRequests = []
const buildAssetResponses = []

const browser = await chromium.launch({ headless: true })
const context = await browser.newContext()
const page = await context.newPage()

page.on('console', (msg) => {
  const t = msg.type()
  const text = msg.text()
  consoleLines.push({ type: t, text })
})

page.on('pageerror', (err) => {
  consoleLines.push({ type: 'pageerror', text: err.message + '\n' + (err.stack || '') })
})

page.on('requestfailed', (req) => {
  const f = req.failure()
  failedRequests.push({
    url: req.url(),
    method: req.method(),
    error: f?.errorText || String(f),
  })
})

page.on('response', async (res) => {
  const url = res.url()
  if (!url.includes('/build/')) return
  const status = res.status()
  const ct = res.headers()['content-type'] || ''
  if (url.includes('.js') || url.includes('.css') || url.includes('manifest.json')) {
    buildAssetResponses.push({ url, status, contentType: ct.slice(0, 80) })
  }
})

await page.goto(`${base}/login`, { waitUntil: 'domcontentloaded', timeout: 120_000 })
await page.locator('#auth-email').fill(email)
await page.locator('#auth-password').fill(password)
await page.locator('button.auth-login__submit').click()
await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 120_000 })

if (unregisterSw) {
  await page.evaluate(async () => {
    if (!('serviceWorker' in navigator)) return
    const regs = await navigator.serviceWorker.getRegistrations()
    await Promise.all(regs.map((r) => r.unregister()))
  })
  console.log('[debug] Unregistered all service workers (DEBUG_UNREGISTER_SW=1)\n')
}

await page.goto(`${base}/hr/employees`, { waitUntil: 'load', timeout: 120_000 })
await page.waitForTimeout(3000)

const snapshot = await page.evaluate(async () => {
  const root = document.querySelector('.inertia-page-root')
  const dash = document.querySelector('.enterprise-dashboard')
  const card = document.querySelector('.employees-index-card')
  let swUrls = []
  try {
    if ('serviceWorker' in navigator) {
      const regs = await navigator.serviceWorker.getRegistrations()
      swUrls = regs.map((x) => x.active?.scriptURL || x.installing?.scriptURL || '')
    }
  } catch (_) {}
  return {
    inertiaPageRootLen: root?.innerHTML?.length ?? 0,
    inertiaPageRootPreview: (root?.innerHTML || '').replace(/\s+/g, ' ').slice(0, 400),
    hasEnterpriseDashboard: !!dash,
    hasEmployeesIndexCard: !!card,
    swUrls,
  }
})

console.log('=== /hr/employees chunk + Inertia debug ===')
console.log('URL:', page.url())
console.log('')
console.log('--- DOM ---')
console.log('.inertia-page-root innerHTML length:', snapshot.inertiaPageRootLen)
console.log('.enterprise-dashboard present:', snapshot.hasEnterpriseDashboard)
console.log('.employees-index-card present:', snapshot.hasEmployeesIndexCard)
console.log('preview:', snapshot.inertiaPageRootPreview)
console.log('')
console.log('--- Service workers ---')
;(snapshot.swUrls || []).forEach((u) => console.log(' ', u || '(pending)'))
console.log('')

const badBuild = buildAssetResponses.filter((r) => r.status >= 400 || r.status === 0)
console.log('--- /build asset responses (sample; non-2xx highlighted) ---')
if (badBuild.length) {
  badBuild.slice(0, 30).forEach((r) => console.log(' FAIL', r.status, r.url.slice(-120)))
} else {
  console.log(' (no /build requests with status >= 400 in captured responses)')
}
buildAssetResponses
  .filter((r) => r.status >= 200 && r.status < 300)
  .slice(-15)
  .forEach((r) => console.log(' OK  ', r.status, r.url.split('/').pop()?.slice(0, 60)))

console.log('')
console.log('--- requestfailed (Playwright) ---')
if (failedRequests.length === 0) console.log(' (none)')
else failedRequests.slice(0, 40).forEach((r) => console.log(r.error, r.url.slice(-100)))

console.log('')
console.log('--- console / pageerror (errors + chunk keywords) ---')
const keywords = /error|fail|chunk|import|inertia|vue|syntax|refused|csp|mime|404/i
const interesting = consoleLines.filter((l) => l.type === 'error' || l.type === 'pageerror' || keywords.test(l.text))
if (interesting.length === 0) console.log(' (no matching lines; total lines:', consoleLines.length + ')')
else interesting.slice(0, 50).forEach((l) => console.log(`[${l.type}]`, l.text.slice(0, 500)))

console.log('')
console.log('--- Interpretation ---')
if (!snapshot.hasEnterpriseDashboard && badBuild.length) {
  console.log('LIKELY: One or more /build assets returned non-OK → dynamic import for HR/Employees/Index failed.')
}
if (!snapshot.hasEnterpriseDashboard && failedRequests.some((r) => r.url.includes('/build/'))) {
  console.log('LIKELY: Network failure loading a /build chunk (see requestfailed).')
}
if (!snapshot.hasEnterpriseDashboard && badBuild.length === 0 && failedRequests.length === 0) {
  console.log('If DOM is still empty: open DevTools Console manually (filter may hide errors), or run with DEBUG_UNREGISTER_SW=1 to rule out sw-offline.js.')
}

await browser.close()
