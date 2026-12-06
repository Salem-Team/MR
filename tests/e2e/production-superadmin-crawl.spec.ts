import { test, expect } from '@playwright/test';
import { assertRenderableAfterNavigation } from './helpers/page-ready';

/**
 * زحف اختياري على مسارات الإنتاج بعد تسجيل الدخول.
 * لا يُشغّل في CI إلا عند تمرير بيانات الدخول:
 *
 *   PLAYWRIGHT_BASE_URL=https://dar-elkhebra.rootk-eg.com PLAYWRIGHT_SKIP_WEBSERVER=1 \
 *   PLAYWRIGHT_E2E_EMAIL=... PLAYWRIGHT_E2E_PASSWORD=... \
 *   npx playwright test tests/e2e/production-superadmin-crawl.spec.ts --project=chromium
 */
const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim();
const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim();

const baseUrl = process.env.PLAYWRIGHT_BASE_URL ?? '';
const isRemoteBase =
  baseUrl.startsWith('https://') ||
  process.env.PLAYWRIGHT_PROD_SLOW === '1' ||
  process.env.CI === '1';
const contentTimeoutMs = isRemoteBase ? 22_000 : 28_000;
const navigationTimeoutMs = isRemoteBase ? 45_000 : 90_000;

const PATHS = [
  '/branches',
  '/finance',
  '/finance/chart-of-accounts',
  '/finance/journal-entries',
  '/finance/fiscal-periods',
  '/finance/invoices',
  '/finance/government-invoices',
  '/finance/credit-notes',
  '/finance/payments',
  '/finance/bank-accounts',
  '/finance/reconciliations',
  '/finance/expenses',
  '/finance/petty-cash',
  '/finance/reports/trial-balance',
  '/finance/reports/balance-sheet',
  '/finance/reports/income-statement',
  '/finance/reports/accounts-receivable',
  '/finance/reports/accounts-payable',
  '/finance/reports/expense-report',
  '/finance/reports/project-profitability',
  '/finance/reports/custom',
  '/hr/employees',
  '/hr/departments',
  '/hr/designations',
  '/hr/shifts',
  '/hr/salaries',
  '/hr/salaries/inventory',
  '/hr/attendance?page=1&per_page=50',
];

async function login(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded', timeout: navigationTimeoutMs });
  await expect(page.locator('#auth-email')).toBeVisible({ timeout: 30_000 });
  await page.locator('#auth-email').fill(email!);
  await page.locator('#auth-password').fill(password!);
  await page.locator('button.auth-login__submit').click();
  await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 120_000 });
  /** يجب أن يظهر هيكل لوحة التحكم — بدون ذلك قد نكون ما زلنا على واجهة عامة أو فشل صامت */
  await expect(page.locator('.v3-enterprise-layout')).toBeVisible({ timeout: 120_000 });
}

test.describe('Production superadmin crawl (branches / finance / HR)', () => {
  test.skip(!email || !password, 'عيّن PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD');

  test(`تسجيل دخول ثم ${PATHS.length} مساراً بدون 5xx ومع محتوى مرئي`, async ({ page }) => {
    test.setTimeout(isRemoteBase ? 1_800_000 : 600_000);

    await login(page);

    for (const path of PATHS) {
      await test.step(path, async () => {
        const res = await page.goto(path, {
          waitUntil: 'domcontentloaded',
          timeout: navigationTimeoutMs,
        });
        await expect(page.locator('.v3-enterprise-layout')).toBeVisible({ timeout: 45_000 });
        const st = res?.status() ?? 0;
        expect(st, `HTTP status for ${path}`).toBeLessThan(500);

        const url = page.url();
        if (url.includes('/login')) {
          throw new Error(`أعيد التوجيه لتسجيل الدخول على ${path} — تحقق من الجلسة أو كلمة المرور`);
        }

        const forbidden = page.getByText(/غير مصرح|403|Not authorized|غير مخول/i).first();
        if (await forbidden.isVisible().catch(() => false)) {
          throw new Error(`Forbidden on ${path}`);
        }

        await assertRenderableAfterNavigation(page, path, contentTimeoutMs);
      });
    }
  });
});
