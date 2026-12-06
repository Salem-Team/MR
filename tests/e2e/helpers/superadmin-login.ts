import { expect } from '@playwright/test';

const superEmail =
  process.env.PLAYWRIGHT_SUPER_EMAIL?.trim() || 'qa.super@tenant.example.test';
const superPassword =
  process.env.PLAYWRIGHT_SUPER_PASSWORD?.trim() || 'QaSuper_Cert_2026!';

export async function loginAsQaSuperadmin(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('#auth-email')).toBeVisible({ timeout: 30_000 });
  await page.locator('#auth-email').fill(superEmail);
  await page.locator('#auth-password').fill(superPassword);
  await page.locator('button.auth-login__submit').click();
  await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 120_000 });
}

export { superEmail, superPassword };
