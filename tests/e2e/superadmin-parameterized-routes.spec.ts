import { test, expect } from '@playwright/test';
import { readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { assertRenderableAfterNavigation } from './helpers/page-ready';
import { loginAsQaSuperadmin } from './helpers/superadmin-login';

/**
 * مسارات GET تتطلب معرّفات من قاعدة البيانات.
 * توليد القائمة: php artisan qa:export-e2e-parameterized-paths
 * (بعد migrate + seed على نفس البيئة التي يختبرها Playwright).
 */
const dataFile = join(process.cwd(), 'tests/e2e/data/superadmin-parameterized-paths.json');
const paramPaths: string[] = existsSync(dataFile)
  ? (JSON.parse(readFileSync(dataFile, 'utf8')) as string[])
  : [];

const baseUrl = process.env.PLAYWRIGHT_BASE_URL ?? '';
const isRemoteBase =
  baseUrl.startsWith('https://') ||
  process.env.PLAYWRIGHT_PROD_SLOW === '1' ||
  process.env.CI === '1';
const contentTimeoutMs = isRemoteBase ? 18_000 : 28_000;
const navigationTimeoutMs = isRemoteBase ? 40_000 : 90_000;
const skipContentWait = process.env.PLAYWRIGHT_SUPERADMIN_SKIP_CONTENT_WAIT === '1';

test.describe('Superadmin parameterized routes (DB-resolved IDs)', () => {
  test(`navigate ${paramPaths.length} parameterized paths`, async ({ page }) => {
    test.setTimeout(isRemoteBase ? 14_400_000 : 3_600_000);

    if (paramPaths.length === 0) {
      test.skip(
        true,
        'No paths in tests/e2e/data/superadmin-parameterized-paths.json — run: php artisan qa:export-e2e-parameterized-paths',
      );
    }

    const strictConsole = process.env.PLAYWRIGHT_FAIL_ON_CONSOLE === '1';
    const consoleErrors: string[] = [];
    const ignoreConsole = (text: string) =>
      /favicon|ResizeObserver|Hydration|Failed to load resource.*\.map($| )/i.test(text);

    page.on('console', (msg) => {
      if (msg.type() !== 'error') {
        return;
      }
      const t = msg.text();
      if (!ignoreConsole(t)) {
        consoleErrors.push(`${t} @ ${msg.location().url ?? ''}`);
      }
    });
    page.on('pageerror', (err) => {
      consoleErrors.push(`pageerror: ${err.message}`);
    });

    await loginAsQaSuperadmin(page);

    for (const path of paramPaths) {
      await test.step(path, async () => {
        const res = await page.goto(path, {
          waitUntil: 'domcontentloaded',
          timeout: navigationTimeoutMs,
        });
        const st = res?.status() ?? 0;
        expect(st, `HTTP status for ${path}`).toBeLessThan(500);
        await expect(page.locator('body')).toBeVisible();
        if (skipContentWait) {
          const hasShell =
            (await page.locator('.v3-enterprise-layout, .error-page__card, .auth-wrapper').count()) > 0;
          expect(hasShell, `layout or error shell for ${path}`).toBeTruthy();
        } else {
          await assertRenderableAfterNavigation(page, path, contentTimeoutMs);
        }
      });
    }

    if (strictConsole && consoleErrors.length > 0) {
      expect(consoleErrors, 'browser console errors').toEqual([]);
    }
  });
});
