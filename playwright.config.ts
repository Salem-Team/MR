import { defineConfig, devices } from '@playwright/test';

/**
 * Cross-browser smoke (Chromium / Firefox / WebKit).
 * Run: npx playwright install && npm run test:e2e
 *
 * يجب أن يطابق APP_URL خادم الاختبار (انظر webServer.env) وإلا يعيد Laravel التوجيه
 * إلى نطاق الإنتاج المعرّف في `.env` وتفشل الجلسة واختبارات Inertia.
 */
const playwrightBaseUrl = (() => {
  const raw = String(process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8000').trim();
  if (!raw) return 'http://127.0.0.1:8000';
  try {
    const u = new URL(raw);
    return u.href.replace(/\/$/, '');
  } catch {
    return 'http://127.0.0.1:8000';
  }
})();

/** فقط 1/true/yes — حتى لا يُعامل PLAYWRIGHT_SKIP_WEBSERVER=0 كتفعيل (كان يسبب عدم تشغيل الخادم). */
const playwrightSkipWebServer = ['1', 'true', 'yes'].includes(
  String(process.env.PLAYWRIGHT_SKIP_WEBSERVER ?? '').trim().toLowerCase(),
);

export default defineConfig({
  testDir: './tests/e2e',
  /** Serializes specs so `php artisan serve` is not hammered by hundreds of parallel workers. */
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 1,
  reporter: process.env.CI ? 'github' : 'list',
  ...(playwrightSkipWebServer
    ? {}
    : {
        webServer: {
          command: 'php artisan serve --host=127.0.0.1 --port=8000',
          url: 'http://127.0.0.1:8000/ping',
          /** إذا كان true يُستخدم `php artisan serve` يدوياً بلا APP_URL المطابق فيُعاد التوجيه لنطاق الإنتاج من `.env`. */
          reuseExistingServer: process.env.PLAYWRIGHT_REUSE_SERVER === '1',
          timeout: 180_000,
          env: {
            ...process.env,
            APP_URL: playwrightBaseUrl,
            ASSET_URL: playwrightBaseUrl,
            /** يمنع كوكيز الجلسة من الارتباط بنطاق الإنتاج من `.env` أثناء الاختبار المحلي */
            SESSION_DOMAIN: '',
          },
        },
      }),
  use: {
    baseURL: playwrightBaseUrl,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
    locale: 'ar-EG',
  },
  projects: [
    /** شهادة QA: Chromium فقط — تقليل الزمن مع تغطية كاملة للمسارات */
    {
      name: 'qa-cert',
      testMatch: /qa-certification\.spec\.ts$/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'chromium',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { ...devices['Desktop Chrome'] },
    },
    /** Microsoft Edge (Chromium) — install: npx playwright install msedge */
    {
      name: 'edge',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { channel: 'msedge' },
    },
    {
      name: 'firefox',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { ...devices['Desktop Firefox'] },
    },
    {
      name: 'webkit',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { ...devices['Desktop Safari'] },
    },
    {
      name: 'mobile-chrome',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { ...devices['Pixel 7'] },
    },
    {
      name: 'mobile-safari',
      testIgnore: /(qa-certification|superadmin-(module|parameterized)-routes|vue-pages-present|production-superadmin-crawl)\.spec\.ts$/,
      use: { ...devices['iPhone 14'] },
    },
    /** 110+ Inertia paths (superadmin); long run — per browser project */
    {
      name: 'superadmin-modules',
      testMatch: /superadmin-(module|parameterized)-routes\.spec\.ts$/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'superadmin-modules-firefox',
      testMatch: /superadmin-(module|parameterized)-routes\.spec\.ts$/,
      use: { ...devices['Desktop Firefox'] },
    },
    {
      name: 'superadmin-modules-edge',
      testMatch: /superadmin-(module|parameterized)-routes\.spec\.ts$/,
      use: { channel: 'msedge' },
    },
    /** One Playwright test per .vue file under resources/js/Pages (filesystem presence). */
    {
      name: 'vue-pages-catalog',
      testMatch: /vue-pages-present\.spec\.ts$/,
      use: { ...devices['Desktop Chrome'] },
    },
    /** يدوي: زحف إنتاج (فروع / مالية / HR) — PLAYWRIGHT_BASE_URL + PLAYWRIGHT_E2E_* */
    {
      name: 'production-crawl',
      testMatch: /production-superadmin-crawl\.spec\.ts$/,
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
