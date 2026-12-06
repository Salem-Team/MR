import { test, expect } from '@playwright/test';

/**
 * يتحقق أن زر حذف الموظف يفتح حوار التأكيد (GlobalConfirmDialog) — بدون إتمام الحذف في DB.
 * اختبار الحذف الكامل: tests/Feature/FullAdminControlTest.php
 */
const email = process.env.PLAYWRIGHT_E2E_EMAIL?.trim() || 'qa.super@tenant.example.test';
const password = process.env.PLAYWRIGHT_E2E_PASSWORD?.trim() || 'QaSuper_Cert_2026!';

test.describe('HR Employees delete confirm UI', () => {
  test.beforeEach(async ({ context }) => {
    await context.addInitScript(() => {
      if (typeof navigator !== 'undefined' && navigator.serviceWorker?.getRegistrations)
        void navigator.serviceWorker.getRegistrations().then(rs => rs.forEach(r => r.unregister()))
    });
  });

  test('زر حذف يفتح حوار تأكيد الحذف ثم الإلغاء يغلقه (جدول)', async ({ page }) => {
    test.setTimeout(180_000);
    await page.setViewportSize({ width: 1280, height: 720 });

    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#auth-email')).toBeVisible({ timeout: 30_000 });
    await page.locator('#auth-email').fill(email);
    await page.locator('#auth-password').fill(password);
    await page.locator('button.auth-login__submit').click();
    await page.waitForURL(u => !u.pathname.includes('/login'), { timeout: 120_000 });

    await page.goto('/hr/employees?per_page=100', { waitUntil: 'networkidle', timeout: 120_000 });
    await expect(page).toHaveURL(/\/hr\/employees/);

    const search = page.locator('.employees-index-card .search-field input').first();
    await search.fill('qa.normal@tenant.example.test');
    await page.waitForTimeout(900);

    const row = page.locator('tbody tr').filter({ hasText: /qa\.normal@dar-elkhebra\.local/i }).first();
    await expect(row).toBeVisible({ timeout: 60_000 });

    await row.getByRole('button', { name: 'حذف' }).click();

    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toBeVisible({ timeout: 15_000 });
    await expect(dialog.getByText('تأكيد الحذف')).toBeVisible();

    await dialog.getByRole('button', { name: 'إلغاء' }).click();
    await expect(dialog).toBeHidden({ timeout: 10_000 });
    await expect(row).toBeVisible();
  });
});
