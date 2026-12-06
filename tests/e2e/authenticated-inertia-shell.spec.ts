import { test, expect } from '@playwright/test';

/**
 * يتطلب بيانات دخول حقيقية على نفس الـ baseURL (محلي أو staging):
 *   PLAYWRIGHT_E2E_EMAIL=... PLAYWRIGHT_E2E_PASSWORD=... npx playwright test tests/e2e/authenticated-inertia-shell.spec.ts
 *
 * الهدف: اكتشاف «شاشة بيضاء» عندما يفشل تحميل chunks أو Vue بعد الدخول.
 */
const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim();
const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim();

test.describe('Authenticated Inertia shell', () => {
  test.skip(!email || !password, 'عيّن PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD لتشغيل هذا الاختبار');

  test('منطقة المحتوى الرئيسي تظهر بعد الدخول (مصروفات)', async ({ page }) => {
    await page.goto('/login');
    await expect(page.locator('#auth-email')).toBeVisible();
    await page.locator('#auth-email').fill(email!);
    await page.locator('#auth-password').fill(password!);
    await page.locator('button.auth-login__submit').click();

    await page.waitForURL(
      (u) => !u.pathname.includes('/login'),
      { timeout: 45_000 },
    );

    const res = await page.goto('/finance/expenses');
    expect(res?.ok() || res?.status() === 302).toBeTruthy();

    const main = page.locator('.v3-main-frame[role="main"], [role="main"].v3-main-frame, main[role="main"]').first();
    await expect(main).toBeVisible({ timeout: 20_000 });

    await expect(
      main.locator('text=قائمة المصروفات').or(main.locator('text=إجمالي المصروفات')),
    ).toBeVisible({ timeout: 25_000 });
  });
});
