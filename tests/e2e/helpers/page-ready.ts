/**
 * انتظار ظهور محتوى فعلي بعد Inertia (يقلّل إيجابيات كاذبة «صفحة بيضاء»).
 */
export async function waitForMainContent(
  page: import('@playwright/test').Page,
  timeout: number,
): Promise<void> {
  const selectors = [
    '.enterprise-dashboard',
    '.app-page-header',
    '.crm-dashboard-hero',
    '.crm-page-hero',
    '.employees-index-card',
    '.v3-main-frame .v-card',
    '.v3-main-frame table',
    '.layout-page-content .v-card',
    'main.layout-page-content .v-card',
    '.index-page-layout',
    '.show-page-layout',
    '.glass-morph.table-card',
  ];
  await page.waitForFunction(
    (sels: string[]) => {
      function sized(el: Element): boolean {
        const r = el.getBoundingClientRect();
        return r.width > 2 && r.height > 2;
      }
      for (const sel of sels) {
        const el = document.querySelector(sel);
        if (el && sized(el)) {
          return true;
        }
      }
      const main =
        document.querySelector('.v3-main-frame.layout-page-content[role="main"]') ||
        document.querySelector('.v3-main-frame[role="main"]') ||
        document.querySelector('.v3-main-frame.layout-page-content') ||
        document.querySelector('.v-application .v3-main-frame') ||
        document.querySelector('#app .v3-main-frame') ||
        document.querySelector('main.layout-page-content');
      if (!main) {
        return false;
      }
      const inner = main.querySelector(sels.join(', '));
      if (inner && sized(inner)) {
        return true;
      }
      for (const c of Array.from(main.children)) {
        if (sized(c)) {
          return true;
        }
      }
      const txt = (main.textContent || '').replace(/\s+/g, ' ').trim();
      return txt.length >= 48;
    },
    selectors,
    { timeout },
  );
}

/**
 * إن فشل انتظار المحتوى المعتاد، نتحقق من وجود إطار تطبيق أو صفحة خطأ مع نص واضح.
 */
export async function assertRenderableAfterNavigation(
  page: import('@playwright/test').Page,
  path: string,
  contentTimeoutMs: number,
): Promise<void> {
  const shellOk =
    (await page.locator('.v3-enterprise-layout, .error-page__card, .auth-wrapper, .horizontal-layout-mobile-shell').count()) > 0;
  if (!shellOk) {
    throw new Error(`No app shell after navigation: ${path}`);
  }
  try {
    await waitForMainContent(page, contentTimeoutMs);
  } catch {
    const fallback = await page.evaluate(() => {
      const frame = document.querySelector('.v3-main-frame, main.layout-page-content, .error-page__card');
      if (!frame) {
        return false;
      }
      const t = (document.body?.innerText || '').replace(/\s+/g, ' ').trim();
      return t.length >= 24;
    });
    if (!fallback) {
      throw new Error(`Blank or near-blank main area: ${path}`);
    }
  }
}
