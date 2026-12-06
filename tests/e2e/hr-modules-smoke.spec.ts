import { test, expect } from '@playwright/test';

/**
 * دخول مرة ثم جولة سريعة على مسارات HR واللوحة الرئيسية.
 * يتطلب PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD.
 */
const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim();
const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim();

async function login(page: import('@playwright/test').Page) {
  await page.goto('/login');
  await expect(page.locator('#auth-email')).toBeVisible();
  await page.locator('#auth-email').fill(email!);
  await page.locator('#auth-password').fill(password!);
  await page.locator('button.auth-login__submit').click();
  await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 45_000 });
}

function mainFrame(page: import('@playwright/test').Page) {
  return page.locator('.v3-main-frame[role="main"], [role="main"].v3-main-frame, main[role="main"]').first();
}

test.describe('HR modules smoke (Inertia)', () => {
  test.skip(!email || !password, 'عيّن PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD');

  const paths = ['/hr', '/hr/employees', '/hr/departments', '/hr/designations', '/dashboard'];

  for (const path of paths) {
    test(`مسار ${path}: الإطار الرئيسي له محتوى مرئي`, async ({ page }) => {
      await login(page);
      const res = await page.goto(path);
      expect(res?.ok() || res?.status() === 302).toBeTruthy();

      const main = mainFrame(page);
      await expect(main).toBeVisible({ timeout: 25_000 });

      const forbidden = page.getByText(/غير مصرح|403|Not authorized|غير مخول/i).first();
      if (await forbidden.isVisible().catch(() => false)) {
        test.skip(true, `لا صلاحية للوصول إلى ${path} بهذا الحساب`);
        return;
      }

      const box = await main.boundingBox();
      expect(box?.height ?? 0).toBeGreaterThan(120);

      const meaningful = main.locator(
        '.v-card, .enterprise-dashboard, .glass-morph, .v-data-table, table, .index-page-layout, .show-page-layout',
      );
      await expect(meaningful.first()).toBeVisible({ timeout: 30_000 });
    });
  }
});
