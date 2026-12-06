import * as fs from 'node:fs'
import * as path from 'node:path'
import { test, expect } from '@playwright/test'
import type { Page } from '@playwright/test'

const THEME_KEY = 'app-ui-theme-v1'

/** تطبيع قنوات Vuetify — قد تُرجَع بفواصل أو بدون */
function assertLightOnSurface(channels: string) {
  const n = channels.replace(/,/g, ' ').replace(/\s+/g, ' ').trim()
  expect(n).toMatch(/249\s+250\s+251/)
}

/**
 * تحقق ذكي: الوضع الداكن لا يُنتج شاشة سوداء — تباين + نصوص ظاهرة + لقطات شاشة في ‎test-results/theme-dark-capture/‎
 * مع PLAYWRIGHT_E2E_EMAIL / PASSWORD: لوحة بعد الدخول + لقطة للوضع الداكن.
 *
 *   npx playwright test tests/e2e/theme-dark-mode-verification.spec.ts --project=chromium
 */
test.describe.configure({ retries: 2 })

test.describe('Theme — dark mode visibility (no black screen)', () => {
  const captureDir = path.join(process.cwd(), 'test-results', 'theme-dark-capture')

  test.beforeAll(() => {
    fs.mkdirSync(captureDir, { recursive: true })
  })

  async function gotoLoginDark(page: Page) {
    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await page.evaluate((key) => {
      try {
        localStorage.setItem(key, 'dark')
      } catch (_) {}
    }, THEME_KEY)
    await page.reload({ waitUntil: 'domcontentloaded' })
    await page.waitForSelector('#auth-email', { state: 'visible', timeout: 90_000 })
  }

  test('login page: dark preference exposes --bg/--text + form visible', async ({ page }, testInfo) => {
    await gotoLoginDark(page)

    const vars = await page.evaluate(() => {
      const root = document.documentElement
      const bg =
        root.style.getPropertyValue('--bg').trim()
        || getComputedStyle(root).getPropertyValue('--bg').trim()
      const text =
        root.style.getPropertyValue('--text').trim()
        || getComputedStyle(root).getPropertyValue('--text').trim()
      return { bg, text }
    })

    expect(vars.bg.toLowerCase()).toMatch(/0f172a/)
    expect(vars.text.toLowerCase()).toMatch(/f1f5f9/)

    const email = page.locator('#auth-email')
    await expect(email).toBeVisible()
    await expect(email).toBeEditable()

    const shot = path.join(captureDir, `01-login-dark-${testInfo.project.name}.png`)
    await page.screenshot({ path: shot, fullPage: true })
    await testInfo.attach('login-dark-fullpage', {
      path: shot,
      contentType: 'image/png',
    })
  })

  test('dark document: .v-application exposes light on-surface channels', async ({ page }, testInfo) => {
    await gotoLoginDark(page)
    await page.waitForSelector('.v-application', { state: 'attached', timeout: 30_000 })
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark', { timeout: 20_000 })

    const onSurface = await page.evaluate(() => {
      const app = document.querySelector('.v-application')
      if (!app) return ''
      return getComputedStyle(app).getPropertyValue('--v-theme-on-surface').trim()
    })
    assertLightOnSurface(onSurface)

    const shot = path.join(captureDir, `02-vapp-channels-${testInfo.project.name}.png`)
    await page.screenshot({ path: shot, fullPage: true })
    await testInfo.attach('vapp-channels', { path: shot, contentType: 'image/png' })
  })

  test('dark login: sample text has readable contrast on .auth-login__card', async ({ page }, testInfo) => {
    await gotoLoginDark(page)
    const ratio = await page.evaluate(() => {
      function lum(r: number, g: number, b: number): number {
        const lin = [r, g, b].map((v) => {
          const x = v / 255
          return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4
        })
        return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]
      }
      function cr(l1: number, l2: number): number {
        const lighter = Math.max(l1, l2)
        const darker = Math.min(l1, l2)
        return (lighter + 0.05) / (darker + 0.05)
      }
      const card = document.querySelector('.auth-login__card')
      if (!card) return 0
      const cs = getComputedStyle(card)
      const bg = cs.backgroundColor
      const fg = cs.color
      const m = /rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/.exec(bg)
      const m2 = /rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/.exec(fg)
      if (!m || !m2) return 0
      return cr(lum(+m[1], +m[2], +m[3]), lum(+m2[1], +m2[2], +m2[3]))
    })
    expect(ratio).toBeGreaterThan(2.0)

    const shot = path.join(captureDir, `03-login-card-contrast-${testInfo.project.name}.png`)
    await page.screenshot({ path: shot, fullPage: true })
    await testInfo.attach('login-card-contrast', { path: shot, contentType: 'image/png' })
  })

  const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim()
  const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim()

  test('authenticated shell: main frame has text after dark + screenshot', async ({ page }, testInfo) => {
    test.skip(!email || !password, 'PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD')

    await page.goto('/login', { waitUntil: 'domcontentloaded' })
    await page.evaluate((key) => {
      try {
        localStorage.setItem(key, 'dark')
      } catch (_) {}
    }, THEME_KEY)
    await page.reload({ waitUntil: 'domcontentloaded' })
    await page.waitForSelector('#auth-email', { state: 'visible', timeout: 90_000 })
    await page.locator('#auth-email').fill(email!)
    await page.locator('#auth-password').fill(password!)
    await page.locator('button.auth-login__submit').click()
    await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 45_000 })

    await page.goto('/dashboard', { waitUntil: 'domcontentloaded' })
    await page.waitForLoadState('networkidle', { timeout: 60_000 }).catch(() => {})

    await expect
      .poll(async () => page.locator('html').getAttribute('data-theme'), { timeout: 20_000 })
      .toBe('dark')

    const main = page.locator('.v3-main-frame[role="main"], .inertia-page-root').first()
    await expect(main).toBeVisible({ timeout: 30_000 })

    const onSurface = await page.evaluate(() => {
      const app = document.querySelector('.v-application')
      if (!app) return ''
      return getComputedStyle(app).getPropertyValue('--v-theme-on-surface').trim()
    })
    assertLightOnSurface(onSurface)

    const ratio = await page.evaluate(() => {
      function lum(r: number, g: number, b: number): number {
        const lin = [r, g, b].map((v) => {
          const x = v / 255
          return x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4
        })
        return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]
      }
      function cr(l1: number, l2: number): number {
        const lighter = Math.max(l1, l2)
        const darker = Math.min(l1, l2)
        return (lighter + 0.05) / (darker + 0.05)
      }
      const app = document.querySelector('.v-application') as HTMLElement | null
      if (!app) return 0
      const cs = getComputedStyle(app)
      const m = /rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/.exec(cs.backgroundColor)
      const m2 = /rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)/.exec(cs.color)
      if (!m || !m2) return 0
      return cr(lum(+m[1], +m[2], +m[3]), lum(+m2[1], +m2[2], +m2[3]))
    })
    expect(ratio).toBeGreaterThan(2.2)

    const textLen = await main.evaluate((el) => (el.innerText || '').trim().length)
    expect(textLen).toBeGreaterThan(10)

    const shot = path.join(captureDir, `04-dashboard-dark-${testInfo.project.name}.png`)
    await page.screenshot({ path: shot, fullPage: true })
    await testInfo.attach('dashboard-dark-fullpage', {
      path: shot,
      contentType: 'image/png',
    })
  })
})
