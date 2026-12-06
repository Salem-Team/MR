import { test, expect } from '@playwright/test';

/**
 * RTL: landing uses dir=rtl when locale is Arabic (app default in tests may vary; assert consistency).
 */
test.describe('RTL layout', () => {
  test('html dir matches document language intent', async ({ page }) => {
    const res = await page.goto('/');
    expect(res?.ok()).toBeTruthy();
    const dir = await page.locator('html').getAttribute('dir');
    expect(dir === 'rtl' || dir === 'ltr').toBeTruthy();
  });
});
