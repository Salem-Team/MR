import { test, expect } from '@playwright/test';

/**
 * Login uses semantic email input (mobile keyboards, Safari autofill).
 */
test.describe('Login form', () => {
  test('email field is type=email with stable id', async ({ page }) => {
    const res = await page.goto('/login');
    expect(res?.ok()).toBeTruthy();
    const email = page.locator('#auth-email');
    await expect(email).toBeVisible();
    await expect(email).toHaveAttribute('type', 'email');
    await expect(email).toHaveAttribute('inputmode', 'email');
  });
});
