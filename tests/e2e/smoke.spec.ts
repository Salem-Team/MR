import { test, expect } from '@playwright/test';

/**
 * Minimal smoke: HTTP success + document present (بدون انتظار تحميل كامل للـ Inertia/Vite — أسرع وأكثر ثباتاً عبر المتصفحات).
 * التفاعل الكامل للواجهات: superadmin-module-routes.spec.ts و qa-certification.spec.ts.
 */
test.describe('Public shell', () => {
  test.describe.configure({ timeout: 90_000 });

  test('landing responds and has document', async ({ page }) => {
    const res = await page.goto('/', { waitUntil: 'commit', timeout: 60_000 });
    expect(res).not.toBeNull();
    expect(res!.status()).toBeLessThan(500);
    await expect(page.locator('html')).toBeAttached();
  });

  test('login route responds', async ({ page }) => {
    const res = await page.goto('/login', { waitUntil: 'commit', timeout: 60_000 });
    expect(res).not.toBeNull();
    expect(res!.status()).toBeLessThan(500);
    await expect(page.locator('html')).toBeAttached();
  });
});
