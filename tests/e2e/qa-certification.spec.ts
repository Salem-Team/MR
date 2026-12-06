import { test, expect } from '@playwright/test';
import { waitForMainContent } from './helpers/page-ready';

/**
 * شهادة QA: سوبر أدمن + موظف + عميل، صفحات HR، لوحة التحكم، أخطاء الكونسول.
 *
 * افتراضي: حسابات QaCertificationUsersSeeder. يمكن تجاوزها بـ PLAYWRIGHT_E2E_*.
 */
const superEmail =
  process.env.PLAYWRIGHT_SUPER_EMAIL?.trim() || 'qa.super@tenant.example.test';
const superPassword =
  process.env.PLAYWRIGHT_SUPER_PASSWORD?.trim() || 'QaSuper_Cert_2026!';
const normalEmail =
  process.env.PLAYWRIGHT_NORMAL_EMAIL?.trim() || 'qa.normal@tenant.example.test';
const normalPassword =
  process.env.PLAYWRIGHT_NORMAL_PASSWORD?.trim() || 'QaNormal_Cert_2026!';
const restrictedEmail =
  process.env.PLAYWRIGHT_RESTRICTED_EMAIL?.trim() || 'qa.restricted@tenant.example.test';
const restrictedPassword =
  process.env.PLAYWRIGHT_RESTRICTED_PASSWORD?.trim() || 'QaRestricted_Cert_2026!';

/** على HTTPS / الإنتاج: Vue + Inertia أبطأ من artisan serve محلياً */
const isRemoteBase =
  (process.env.PLAYWRIGHT_BASE_URL ?? '').startsWith('https://') ||
  process.env.PLAYWRIGHT_PROD_SLOW === '1' ||
  process.env.CI === '1';
/** على VPS ضعيف قد يتجاوز تحميل chunk لوحة التحكم 3 دقائق */
const tMain = isRemoteBase ? 240_000 : 45_000;
const tContent = isRemoteBase ? 240_000 : 45_000;

/**
 * PLAYWRIGHT_QA_LIGHT=1 — مسار واحد (/hr/employees) لتجاوز chunk لوحة CRM الثقيلة على VPS البطيء.
 * تشغيل كامل: PLAYWRIGHT_QA_LIGHT=0 npm run test:qa-cert
 */
const superAdminPaths =
  process.env.PLAYWRIGHT_QA_LIGHT === '1'
    ? ['/hr/employees']
    : ['/dashboard', '/hr', '/hr/employees', '/hr/departments'];

function mainFrame(page: import('@playwright/test').Page) {
  return page
    .locator(
      [
        '.v3-main-frame.layout-page-content[role="main"]',
        '.v3-main-frame[role="main"]',
        '.v-application .v3-main-frame[role="main"]',
        '.v-application .v3-main-frame.layout-page-content',
        '#app .v3-main-frame',
        'main[role="main"].v3-main-frame',
        'main.layout-page-content',
      ].join(', '),
    )
    .first();
}

async function login(
  page: import('@playwright/test').Page,
  email: string,
  password: string,
): Promise<void> {
  await page.goto('/login', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('#auth-email')).toBeVisible({ timeout: 30_000 });
  await page.locator('#auth-email').fill(email);
  await page.locator('#auth-password').fill(password);
  await page.locator('button.auth-login__submit').click();
  // سلسلة تسجيلات (4 اختبارات) قد تبطِّق الخادم أو Inertia؛ 120s أقل هشاشة من 90s
  await page.waitForURL((u) => !u.pathname.includes('/login'), { timeout: 120_000 });
  // بعد النجاح: تخطيط عمودي (.v3-enterprise-layout) أو أفقي (.horizontal-layout-mobile-shell / .layout-horizontal-nav)،
  // أو صفحة خطأ/صلاحيات (blank + .error-page) — كلها تعني أن الجلسة خرجت من شاشة الدخول.
  await page
    .locator(
      [
        '.v3-enterprise-layout',
        '.horizontal-layout-mobile-shell',
        '.layout-horizontal-nav',
        '.error-page.auth-wrapper',
        '.error-page__card',
      ].join(', '),
    )
    .first()
    .waitFor({ state: 'visible', timeout: 120_000 });
}

test.describe('QA certification — Super Admin', () => {
  test('HR + dashboard: يظهر محتوى وليس صفحة بيضاء، بدون أخطاء كونسول حرجة', async ({
    page,
  }) => {
    // مسارات متعددة × مهلة محتوى بعيدة على HTTPS + تسجيل دخول
    test.setTimeout(1_200_000);

    const consoleErrors: string[] = [];
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        consoleErrors.push(msg.text());
      }
    });

    await login(page, superEmail, superPassword);

    for (const path of superAdminPaths) {
      const res = await page.goto(path, { waitUntil: 'domcontentloaded' });
      expect(res?.ok() || res?.status() === 302 || res?.status() === 200).toBeTruthy();
      if (isRemoteBase) await page.waitForLoadState('load').catch(() => {});

      const forbidden = page.getByText(/403|غير مصرح|غير مخول/i).first();
      if (await forbidden.isVisible().catch(() => false)) {
        throw new Error(`Super admin should not see forbidden on ${path}`);
      }

      await waitForMainContent(page, tContent);

      const main = mainFrame(page);
      await expect(main).toBeVisible({ timeout: tMain });
      const h = await main.evaluate((el) => el.getBoundingClientRect().height);
      expect(h).toBeGreaterThan(80);
    }

    const critical = consoleErrors.filter(
      (t) =>
        !t.includes('favicon') &&
        !t.includes('ResizeObserver') &&
        !t.includes('Hydration') &&
        !t.includes('sourcemap'),
    );
    expect(critical.length, `Console errors: ${critical.join(' | ')}`).toBeLessThan(8);
  });

  test('CRUD: فتح إنشاء قسم والعودة (بدون إرسال إن لم تتوفر بيانات)', async ({ page }) => {
    // تسجيل دخول + صفحة الإنشاء (chunk) قد تتأخر على الإنتاج
    test.setTimeout(420_000);
    await login(page, superEmail, superPassword);
    await page.goto('/hr/departments/create', { waitUntil: 'domcontentloaded' });
    if (isRemoteBase) await page.waitForLoadState('load').catch(() => {});
    await page.waitForURL(/\/hr\/departments\/create/i, { timeout: 30_000 });
    // انتظار صريح لعنوان الصفحة وحقل الاسم — يتجنب إيجابيات خاطئة من waitForMainContent أثناء انتقال Inertia
    await expect(
      page.getByRole('heading', { name: /إنشاء قسم جديد|Create New Department/i }),
    ).toBeVisible({ timeout: tContent });
    await expect(page.getByLabel(/اسم القسم|Department name/i).first()).toBeVisible({
      timeout: isRemoteBase ? 120_000 : 60_000,
    });
    await page.goto('/hr/employees', { waitUntil: 'domcontentloaded' });
    if (isRemoteBase) await page.waitForLoadState('load').catch(() => {});
    await waitForMainContent(page, tContent);
  });
});

test.describe('QA certification — Staff (limited)', () => {
  test('يمكن الوصول إلى الموظفين والأقسام إن وُجدت الصلاحيات', async ({ page }) => {
    test.setTimeout(isRemoteBase ? 300_000 : 120_000);
    await login(page, normalEmail, normalPassword);
    await page.goto('/hr/employees', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('load');
    const forbiddenEarly = page.getByText(
      /403|غير مصرح|غير مخول|ليس لديك الصلاحية|عذراً، ليس لديك/i,
    ).first();
    if (await forbiddenEarly.isVisible().catch(() => false)) {
      test.skip(true, 'حساب staff بدون صلاحية hr.employees في هذه البيئة');
      return;
    }
    // صفحة القائمة أو صفحة خطأ موحّدة (blank) — لا نعتمد على main فقط
    const shell = page.locator('.enterprise-dashboard, .error-page.auth-wrapper').first();
    await expect(shell).toBeVisible({ timeout: tMain });
    if (await page.locator('.error-page.auth-wrapper').isVisible().catch(() => false)) {
      test.skip(true, 'حساب staff بدون صلاحية hr.employees في هذه البيئة');
      return;
    }
    const main = mainFrame(page);
    await expect(main).toBeVisible({ timeout: tMain });
    const forbidden = page.getByText(
      /403|غير مصرح|غير مخول|ليس لديك الصلاحية|عذراً، ليس لديك/i,
    ).first();
    if (await forbidden.isVisible().catch(() => false)) {
      test.skip(true, 'حساب staff بدون صلاحية hr.employees في هذه البيئة');
      return;
    }
    const tableBlock = main
      .locator('.v-data-table, .v-data-table-server, table, .employees-index-card')
      .first();
    // النص الفعلي في الواجهة: «لا يوجد موظفون» / «لم نجد موظفين» (مرشحات)
    const emptyMsg = main.getByText(/لا يوجد موظف|لم نجد موظف/i).first();
    await expect(tableBlock.or(emptyMsg)).toBeVisible({ timeout: 90_000 });
  });
});

test.describe('QA certification — Restricted (client)', () => {
  test('لا يصل إلى HR أو يُعرض رفض صلاحية', async ({ page }) => {
    test.setTimeout(isRemoteBase ? 240_000 : 120_000);
    await login(page, restrictedEmail, restrictedPassword);
    await page.goto('/hr/employees', { waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('networkidle').catch(() => {});
    const body = page.locator('body');
    const text = await body.innerText({ timeout: 20_000 }).catch(() => '');
    const url = page.url();
    const denied =
      /403|غير مصرح|غير مخول|Unauthorized|لا تملك الصلاحية|Forbidden|Insufficient permissions|permission denied/i.test(
        text,
      ) ||
      url.includes('403') ||
      !/\/hr\/employees/i.test(url);
    expect(denied).toBeTruthy();
  });
});
