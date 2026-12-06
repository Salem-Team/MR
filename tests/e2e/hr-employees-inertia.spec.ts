import { test, expect } from '@playwright/test';

/**
 * يتطلب PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD (نفس اختبار الصدفة المصدّقة).
 * يتحقق من أن صفحة الموظفين تعرض هيكل الصفحة وليست بيضاء فارغة.
 */
const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim();
const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim();

test.describe('HR Employees (Inertia)', () => {
  test.skip(!email || !password, 'عيّن PLAYWRIGHT_E2E_EMAIL و PLAYWRIGHT_E2E_PASSWORD');

  test.beforeEach(async ({ context }) => {
    await context.addInitScript(() => {
      if (typeof navigator !== 'undefined' && navigator.serviceWorker?.getRegistrations) {
        void navigator.serviceWorker.getRegistrations().then((rs) => rs.forEach((r) => r.unregister()));
      }
    });
  });

  test('صفحة الموظفين تعرض المحتوى بعد الدخول', async ({ page }) => {
    test.setTimeout(120_000);

    const browserErrors: string[] = [];
    page.on('pageerror', (err) => {
      browserErrors.push(`pageerror: ${err.message}`);
    });
    page.on('console', (msg) => {
      if (msg.type() === 'error') browserErrors.push(`console: ${msg.text()}`);
    });

    await page.goto('/login', { waitUntil: 'load' });
    await expect(page.locator('#auth-email')).toBeVisible();
    await page.locator('#auth-email').fill(email!);
    await page.locator('#auth-password').fill(password!);
    await page.locator('button.auth-login__submit').click();

    await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 45_000 });

    // انتظار الشبكة حتى تكتمل طلبات الـ chunks بعد الدخول؛ ثم الانتقال لصفحة الموظفين
    await page.goto('/hr/employees', { waitUntil: 'networkidle', timeout: 120_000 });
    await expect(page).toHaveURL(/\/hr\/employees/, { timeout: 15_000 });

    const host = new URL(page.url()).hostname;
    expect(
      host === '127.0.0.1' || host === 'localhost',
      `توقّع خادم الاختبار المحلي؛ المضيف الحالي: ${host} (تحقق من APP_URL وعدم PLAYWRIGHT_SKIP_WEBSERVER=1 بدون خادم). أخطاء المتصفح:\n${browserErrors.join('\n') || '(لا يوجد)'}`,
    ).toBeTruthy();

    const main = page.locator('.v3-main-frame[role="main"], [role="main"].v3-main-frame, main[role="main"]').first();
    await expect(main).toBeVisible({ timeout: 15_000 });

    await expect(page.locator('.employees-index-card')).toBeVisible({ timeout: 60_000 });
    await expect(main.getByRole('heading', { name: 'الموظفين' })).toBeVisible({ timeout: 15_000 });
  });
});
