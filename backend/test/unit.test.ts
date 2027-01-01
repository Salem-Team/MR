import 'reflect-metadata';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Prisma } from '@prisma/client';
import { meets, RequireAnyPermission, RequirePermission } from '../src/auth/auth.guard';
import { CurrentUser, UserFacts } from '../src/auth/current-user';
import { RateLimiter } from '../src/auth/rate-limiter';
import { normalizeLogin } from '../src/auth/sign-in.service';
import { currentStep, matchTotp, totp } from '../src/auth/totp';
import { formatDates, iso8601, plainRows, systemDateTime, wallClockNow } from '../src/common/dates';
import { pageWindow } from '../src/common/paginate';
import { depreciation } from '../src/modules/assets/assets.controller';
import { assertWhole } from '../src/modules/inventory/supply-orders.service';
import { contentOf } from '../src/modules/qr/content';
import { Env, loadEnv } from '../src/config/env';
import { isPushService } from '../src/common/push';
import { isDue } from '../src/jobs/jobs.service';
import { taxCode } from '../src/modules/finance/printed-papers.service';
import { lastPaidDay, monthsOf, withRequired } from '../src/tenancy/registry';
import { brandOf, panelColor } from '../src/web/brand';
import { isApi, isScreen } from '../src/legacy/gateway';
import { safeLink } from '../src/web/shared-props';
import { boqTotals, columnActions, columnsOf } from '../src/modules/clients/boq';
import { faqNode, limit, stripTags, wordsOf } from '../src/modules/site/seo';
import { slugOf } from '../src/modules/roles/job-titles';
import { phoneLogin } from '../src/modules/clients/records.service';
import { any } from '../src/modules/clients/client-scope';
import { currentStage } from '../src/modules/clients/stages';
import { freeCode } from '../src/modules/finance/chart.service';
import { quoteTotals } from '../src/modules/finance/quote-totals';
import { productKey } from '../src/modules/inventory/stock.service';
import { scopeArgs } from '../src/prisma/databases';
import { deniesPath, deniesPermission } from '../src/tenancy/tenancy';

const user = (facts: Partial<UserFacts>, modules?: string[]) => new CurrentUser(
  { id: 1n, role: '', email: 'a@b.test', tenantId: 1n, branchId: null, roles: [], restrictions: new Set(), permissions: new Set(), ...facts }, modules ? { slug: 'x', name: 'x', modules } : null, ['root@b.test']);

test('roles decide access as in Laravel', () => {
  assert.equal(user({ roles: ['employee'] }).can('branches.view'), false);
  assert.equal(user({ roles: ['employee'], restrictions: new Set(), permissions: new Set(['branches.view']) }).can('branches.view'), true);
  assert.equal(user({ roles: ['admin'] }).can('anything.at.all'), true);
  assert.equal(user({ roles: ['admin'] }).can('hr.employees.copy_credentials'), false);
  assert.equal(user({ roles: ['Super-Admin'] }).can('hr.employees.copy_credentials'), true);
  assert.equal(user({ email: 'Root@b.test' }).isSuperAdmin, true);
  assert.equal(user({ roles: ['client'] }).isPortalClient, true);
  assert.equal(user({ roles: ['branch-manager'], branchId: 7n }).branchScope, 7n);
});

test('a screen may ask for all of its permissions, or any of them', () => {
  const allowed = (rule: MethodDecorator & ClassDecorator, ...has: string[]) => {
    class Target {}
    rule(Target);
    return meets({ can: (slug) => has.includes(slug) }, Reflect.getMetadata('permission', Target) as string[][]);
  };
  const [both, either] = [RequirePermission('a', 'b'), RequireAnyPermission('a', 'b')];
  assert.deepEqual([allowed(both, 'a'), allowed(both, 'a', 'b'), allowed(either, 'b'), allowed(either, 'c')], [false, true, true, false]);
});

test('a module the company did not buy is closed, even for its super admin', () => {
  assert.equal(user({ roles: ['superadmin'] }, ['crm']).can('finance.invoices.view'), false);
  assert.equal(user({ roles: ['superadmin'] }, ['finance']).can('finance.invoices.view'), true);
  assert.equal(deniesPermission({ slug: 'x', name: 'x', modules: [] }, 'hr.employees.view'), false);
  assert.equal(deniesPermission({ slug: 'x', name: 'x', modules: [] }, 'hr.salaries.view'), true);
  assert.equal(deniesPath({ slug: 'x', name: 'x', modules: ['crm'] }, '/finance/ai-cfo'), true);
  assert.equal(deniesPath({ slug: 'x', name: 'x', modules: [] }, '/hr/employees/5'), false);
  assert.equal(deniesPath({ slug: 'x', name: 'x', modules: [] }, '/hr/salaries'), true);
  assert.equal(deniesPath(null, '/finance'), false);
});

test('every operation carries the tenant and skips deleted rows', () => {
  assert.deepEqual(scopeArgs('branches', 'findMany', { where: { tenant_id: 2n } }, 1n).where, { AND: [{ tenant_id: 2n }, { deleted_at: null }], tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'update', { where: { id: 5n }, data: {} }, 1n).where, { AND: [{ id: 5n }, { deleted_at: null }], id: 5n, tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'create', { data: { name: 'x', tenant_id: 2n } }, 1n).data, { name: 'x', tenant_id: 1n });
  assert.deepEqual(scopeArgs('branches', 'createMany', { data: [{ name: 'x' }] }, 1n).data, [{ name: 'x', tenant_id: 1n }]);
});

test('dates match the system format and the Cairo clock', () => {
  assert.equal(systemDateTime(new Date('2026-12-03T00:30:00Z')), '2026/12/3 12:30 ص');
  assert.equal(systemDateTime(new Date('2026-12-03T12:00:00Z')), '2026/12/3 12:00 م');
  assert.equal(wallClockNow('Africa/Cairo', new Date('2026-12-31T22:30:00Z')).toISOString(), '2027-01-01T00:30:00.000Z');
  assert.equal(wallClockNow('Africa/Cairo', new Date('2026-07-01T21:30:00Z')).toISOString(), '2026-07-02T00:30:00.000Z');
});

test('page window keeps both ends', () => {
  assert.equal(pageWindow(1, 13).length, 13);
  assert.deepEqual(pageWindow(20, 40), [1, 2, '...', 17, 18, 19, 20, 21, 22, 23, '...', 39, 40]);
});

test('only finished routes leave Laravel', () => {
  assert.equal(isApi('POST', '/api/v1/branches'), true);
  assert.equal(isApi('GET', '/api/v1/branches/5'), true);
  assert.equal(isApi('DELETE', '/api/v1/branches/5/x'), false);
  assert.equal(isApi('GET', '/api/v1/clients'), true);
  for (const [method, path] of [['POST', '/roles/dashboard'], ['PATCH', '/permissions'], ['GET', '/hr/files/download/hr/leaves/a.pdf'], ['DELETE', '/hr/files/hr/leaves/a.pdf'], ['POST', '/hr/files/upload'], ['POST', '/hr/salaries/bulk-approve'], ['PUT', '/hr/shifts/5/assignments/6']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});

test('rate limit refuses after the quota and resets each minute', () => {
  const limiter = new RateLimiter({ rateLimit: 2 } as Env);
  assert.deepEqual([limiter.hit('a', 2, 0), limiter.hit('a', 2, 1), limiter.hit('a', 2, 2), limiter.hit('b', 2, 3), limiter.hit('a', 2, 59_999), limiter.hit('a', 2, 60_000)], [1, 0, -1, 1, -2, 1]);
  // The minute begins with the first request, not with the clock's.
  assert.deepEqual([limiter.hit('c', 2, 119_000), limiter.hit('c', 2, 119_001), limiter.hit('c', 2, 121_000)], [1, 0, -1]);
});

test('refuses to start where it would drop a protection Laravel has on', () => {
  process.env.SECURITY_ADAPTIVE_ENABLED = 'true';
  assert.throws(loadEnv, /SECURITY_ADAPTIVE_ENABLED/);
  delete process.env.SECURITY_ADAPTIVE_ENABLED;
});

test('screens that moved, and nothing beside them', () => {
  for (const [method, path] of [['GET', '/login'], ['PUT', '/roles/5'], ['POST', '/roles/5/assign-user'], ['POST', '/permissions/matrix/toggle'], ['PUT', '/leads/5'], ['GET', '/leads/5/boq'], ['GET', '/crm/deals']] as const) assert.ok(isScreen(method, path), path);
  for (const [method, path] of [['POST', '/forgot-password'], ['POST', '/leads/import'], ['GET', '/leads/export'], ['GET', '/leads/5/export']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/roles/abc'], ['GET', '/login/x'], ['DELETE', '/roles'], ['DELETE', '/leads/5/x'], ['GET', '/user-profile/push/test']] as const) assert.ok(!isScreen(method, path), `${method} ${path}`);
});

test('phone numbers sign in however they are typed', () => {
  const cases = { ' Me@X.com ': 'me@x.com', '01000000001': '01000000001', '٠١٠٠٠٠٠٠٠٠١': '01000000001', '+20 100 000 0001': '01000000001', '00966512345678': '+966512345678', '1000000001': '01000000001', '12': '12', '': '' };
  for (const [typed, stored] of Object.entries(cases)) assert.equal(normalizeLogin(typed), stored, typed);
});

test('two-step codes follow RFC 6238 and work once', () => {
  const secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
  assert.equal(totp(secret, currentStep(59_000)), '287082');
  const now = currentStep(1_111_111_109_000);
  assert.equal(totp(secret, now), '081804');
  assert.equal(matchTotp(secret, '081804', null, now + 1), now);
  assert.equal(matchTotp(secret, '081804', null, now + 2), null);
  assert.equal(matchTotp(secret, '081804', now, now), null);
  for (const bad of ['', '81804', '08180a', '0818041']) assert.equal(matchTotp(secret, bad, null, now), null);
});

test('stored links cannot lead out of the system', () => {
  assert.deepEqual(['/roles', 'https://erp.test/x', '//evil.test', '/\\evil.test', 'javascript:alert(1)', 'https://evil.test', 'https://erp.test@evil.test', 5].map((link) => safeLink(link, 'erp.test')),
    ['/roles', 'https://erp.test/x', null, null, null, null, null, null]);
});

test('times keep their moment on the way to the screen', () => {
  const winter = new Date('2026-12-30T10:15:00Z');
  assert.equal(iso8601('Africa/Cairo', winter), '2026-12-30T10:15:00+02:00');
  assert.equal(iso8601('Africa/Cairo', new Date('2026-07-01T10:15:00Z')), '2026-07-01T10:15:00+03:00');
  assert.deepEqual(plainRows('Africa/Cairo', { id: 5n, at: winter }), { id: 5, at: '2026-12-30T08:15:00.000000Z' });
  assert.deepEqual(formatDates('Africa/Cairo', { at: '2026-12-30T10:15:00+02:00', day: '2026-12-30', text: '2026' }, true), { at: systemDateTime(winter), day: '2026-12-30', text: '2026' });
});

test('a client signs in with one form of their phone number', () => {
  for (const typed of ['01001234567', '+20 100 123 4567', '00201001234567', '٠١٠٠١٢٣٤٥٦٧']) assert.equal(phoneLogin(typed), '01001234567', typed);
  assert.equal(phoneLogin('+971 50 123 4567'), '+971501234567');
  for (const wrong of [null, '', '123', '1234567890123456']) assert.equal(phoneLogin(wrong), null);
});

test('a bill of quantities adds the fee, then VAT on both, then takes the discount', () => {
  const line = (group_no: number, qty: unknown, unit_price: unknown) => ({ group_no, group_name: `g${group_no}`, qty, unit_price });
  const totals = boqTotals({ admin_pct: 10, vat_pct: '14.00', discount: 50 }, [line(1, 2, 100), line(2, '1.5', '200'), line(1, 1, 100)]);
  assert.deepEqual([totals.subtotal, totals.admin, totals.vat, totals.discount, totals.total], [600, 60, 92.4, 50, 702.4]);
  assert.deepEqual(totals.groups.map(({ total, pct }) => [total, pct]), [[300, 50], [300, 50]]);
  assert.equal(boqTotals({ admin_pct: 10, vat_pct: 14, discount: 0 }, []).total, 0);
});

test('changing the columns asks for the right to that change only', () => {
  const now = columnsOf('boq', null);
  const mine = { ...now[0]!, key: 'c_mine', label: 'x', system: false };
  assert.deepEqual(columnActions(now, now), []);
  assert.deepEqual(columnActions(now, [...now, mine]), ['add']);
  assert.deepEqual(columnActions([...now, mine], now), ['delete']);
  assert.deepEqual(columnActions(now, [...now].reverse()), ['edit']);
  assert.deepEqual(columnActions(now, now.map((column, i) => (i ? column : { ...column, label: 'y' }))), ['edit']);
});

test('a journey ends only with a sent offer or a finished last stage', () => {
  const row = (id: bigint, stage: string, closed: boolean, meta: unknown = null) => ({ id, stage, completed_at: closed ? new Date() : null, meta });
  assert.equal(currentStage([]), null);
  assert.equal(currentStage([row(2n, 'visit', false), row(1n, 'data', true)]), 'visit');
  assert.equal(currentStage([row(3n, 'offer', true, { sent_to_client: true })]), 'done');
  assert.equal(currentStage([row(3n, 'offer', true)]), null);
  assert.equal(currentStage([row(3n, 'c_extra', true, { finished: true })]), 'done');
});

test('a product is the same whatever the case and spaces of its name, but not in another unit', () => {
  assert.equal(productKey('  Steel   Bar ', ' TON '), productKey('steel bar', 'ton'));
  assert.notEqual(productKey('أسمنت', 'طن'), productKey('أسمنت', 'شيكارة'));
});

test('a new account gets the first free code of its own range', () => {
  assert.equal(freeCode('expenses', '5200', ['5200', '5210']), '5220');
  assert.equal(freeCode('expenses', '5210', ['5210', '5211']), '5212');
  assert.equal(freeCode('expenses', '5211', ['5211', '52111']), '52112');
  assert.ok(!['1100', '1200'].includes(freeCode('assets', null, ['1100', '1200'])));
});

test('a price quote is added up by its columns and its kind of tax', () => {
  const old = quoteTotals(null, [{ quantity: 3, rate: 33.335, amount: 1 }, { quantity: '2', rate: '10' }], 'document', 14, 2);
  assert.deepEqual([old.items.map((line) => line.amount), old.subtotal, old.tax_amount, old.total], [[100.01, 20], 120.01, 16.8, 136.81]);
  const columns = [['q', 'qty'], ['p', 'unit_price'], ['vat', 'line_tax'], ['sum', 'line_total']].map(([key, role]) => ({ key: key!, label: key!, kind: 'number', role: role! }));
  const own = quoteTotals(columns, [{ q: 2, p: 10, vat: 14 }, { q: 1, p: 5, vat: 5 }], 'per_line', 99, 2);
  assert.deepEqual([own.items.map((line) => line.sum), own.tax_amount, own.total], [[20, 5], 3.05, 28.05]);
  assert.equal(quoteTotals(columns, [{ q: 2, p: 10, vat: 14 }], 'none', 14, 2).total, 20);
});

test('a title becomes the short name of its role as Laravel writes it', () => {
  // Expected values printed by Str::slug($name, '_').
  for (const [name, slug] of [
    ['مهندس موقع', 'mhnds_mokaa'], ['مدير-مشروع @ الفرع', 'mdyr_mshroaa_at_alfraa'], ['رسّام أوّل', 'rsam_aol'], ['محاسب ١٢', 'mhasb_12'], ['Señor Größe Æ', 'senor_grosse_ae'], ['Site Engineer (A)', 'site_engineer_a'],
    ['مُشرِف  عام', 'mshrf_aaam'], ['Dev/Ops & QA', 'devops_qa'], ['؟؟', ''], ['ش ث ذ خ غ ظ ض', 'sh_th_th_kh_gh_th_d'],
  ] as const) assert.equal(slugOf(name), slug);
  assert.deepEqual(['حي الدقي_1', 'Nasr  City', '؟؟'].map((name) => slugOf(name, '-')), ['hy-aldky-1', 'nasr-city', '']);
});

test('screens of projects and tasks are open, and what stays in Laravel is not', () => {
  for (const [method, path] of [['GET', '/projects'], ['GET', '/projects/create'], ['GET', '/projects/costs'], ['GET', '/projects/5/edit'], ['PATCH', '/projects/5/status'], ['PUT', '/projects/5/design/design_2d'], ['POST', '/projects/5/boq/freeze'], ['PUT', '/work/tasks/5'], ['GET', '/work/tasks/kanban'], ['POST', '/api/tasks/5/subtasks/6/toggle'], ['POST', '/api/tasks/5/comments']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/projects'], ['PUT', '/projects/5'], ['GET', '/projects/export'], ['GET', '/projects/5/chat/messages'], ['POST', '/projects/5/design/design_2d/files'], ['GET', '/work/tasks/export'], ['PUT', '/api/tasks/5/subtasks/6'], ['DELETE', '/api/tasks/5/comments/6'], ['GET', '/api/tasks/5/attachments/6/view']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});
test('website: its screens are ours', () => {
  for (const [method, path] of [['GET', '/site/contact-infos'], ['PUT', '/site/services/5'], ['GET', '/site/resource-articles/5/edit'], ['DELETE', '/site/article-leads/5'], ['PUT', '/site/blog-settings'], ['GET', '/landing/content'], ['GET', '/landing/contacts/5'], ['PUT', '/landing/trust/heading'], ['POST', '/landing/about/process'], ['PUT', '/landing/stats/section'], ['DELETE', '/landing/stats/items/5']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/site/resource-articles'], ['PUT', '/site/resource-articles/5'], ['DELETE', '/site/resource-articles/5'], ['POST', '/landing/trust/partners'], ['PUT', '/landing/trust/partners/5'], ['DELETE', '/landing/trust/partners/5']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/landing/about/other']] as const) assert.ok(!isScreen(method, path), `${method} ${path}`);
});
test('timesheets and roadmaps: what the screens call is ours', () => {
  for (const [method, path] of [['GET', '/work/timesheet'], ['POST', '/work/timesheet'], ['GET', '/work/timesheet/5/edit'], ['PUT', '/work/timesheet/5'], ['POST', '/work/timesheet/5/approve'], ['GET', '/work/roadmap/create'], ['DELETE', '/work/roadmap/5'], ['POST', '/work/roadmap/5/phases'], ['PUT', '/work/roadmap/5/tasks/6'], ['DELETE', '/work/roadmap/5/phases/6']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/work/timesheet/export'], ['POST', '/work/roadmap/5/tasks/6/assign'], ['DELETE', '/work/roadmap/5/tasks/6/unassign/7']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});
test('contracts: the pages, forms and papers are ours', () => {
  for (const [method, path] of [['GET', '/work/contracts'], ['GET', '/work/contracts/create'], ['GET', '/work/contracts/5/edit'], ['DELETE', '/work/contracts/5'], ['POST', '/work/contracts/5/activate'], ['PUT', '/work/contracts/5/payment-schedule'], ['PUT', '/work/contracts/5/boq-document/template'], ['POST', '/work/boq-contract/5'], ['POST', '/finance/price-quotes/5/convert-to-contract']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/work/contracts'], ['PUT', '/work/contracts/5'], ['GET', '/work/contracts/export'], ['GET', '/work/contracts/5/print'], ['POST', '/work/contracts/5/attachments'], ['GET', '/work/contracts/5/boq-document/pdf'], ['POST', '/work/contracts/5/send-email']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});

test('texts for search engines are cut and cleaned as PHP does it', () => {
  assert.equal(limit('اب ج', 3), 'اب'); assert.equal(limit('abc', 3, '…'), 'abc'); assert.equal(limit('abcd', 3, '…'), 'abc…');
  assert.equal(limit('日本語', 4), '日本'); assert.equal(limit('a😀b', 2), 'a');
  assert.equal(stripTags('<p class="a > b">x</p> 5 < 6 <!-- <b>no</b> -->y<br/><i'), 'x 5 < 6 y'); assert.equal(wordsOf('<p>a</p>\n\t b '), 'a b'); assert.equal(wordsOf(null), '');
  assert.equal(faqNode([{ question: 'q', answer: '' }]), null); assert.equal(faqNode(null), null);
});

test('visitors reach the public pages, and only those', () => {
  for (const path of ['/', '/services', '/services/tax-returns', '/locations/a/b', '/resources/one', '/sitemap.xml', '/robots.txt']) assert.equal(isScreen('GET', path), true, path);
  assert.equal(isScreen('POST', '/landing/contact'), true); assert.equal(isScreen('POST', '/resources/one/register'), true);
  for (const path of ['/services/Bad', '/services/a/b', '/resources/-a', '/ping', '/landing']) assert.equal(isScreen('GET', path), false, path);
  assert.equal(isScreen('POST', '/'), false);
});

test('tickets, indicators and notifications are ours', () => {
  for (const [method, path] of [['GET', '/notifications'], ['GET', '/notifications/history'], ['POST', '/notifications/read-all'], ['DELETE', '/notifications/ab-1'], ['GET', '/tickets/5/edit'], ['PATCH', '/tickets/5/assign'], ['POST', '/tickets/5/reply'], ['GET', '/kpis/5/report'], ['DELETE', '/kpis/5/measurements/6'], ['PUT', '/kpis/5/tasks/6']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/tickets/export']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['PATCH', '/tickets/5'], ['POST', '/kpis/5'], ['GET', '/notifications/5']] as const) assert.ok(!isScreen(method, path), `${method} ${path}`);
});

test('an asset wears off in equal parts or by double the rate, never below its scrap value', () => {
  const asset = { method: 'straight_line', months: 12, cost: 1300, scrap: 100, posted: 0, times: 0 };
  assert.equal(depreciation(asset), 100);
  assert.equal(depreciation({ ...asset, posted: 1100, times: 11 }), 100, 'the last month takes what is left');
  assert.equal(depreciation({ ...asset, posted: 1200, times: 12 }), 0);
  assert.equal(depreciation({ ...asset, method: 'declining_balance' }), 216.67);
  assert.equal(depreciation({ ...asset, method: 'declining_balance', posted: 1100, times: 5 }), 33.33);
});
test('assets, the log and the trash are ours', () => {
  for (const [method, path] of [['GET', '/assets'], ['PUT', '/assets/5'], ['POST', '/assets/depreciate'], ['GET', '/system-log'], ['GET', '/system/trash'], ['POST', '/system/trash/clients/5/restore']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/assets/export'], ['POST', '/assets/import']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});
test('the technical office is ours', () => {
  for (const [method, path] of [['GET', '/technical-office'], ['GET', '/technical-office/5'], ['POST', '/technical-office/5/materials'], ['PATCH', '/technical-office/supply-orders/5'], ['PATCH', '/finance/supply-orders/5/receive'], ['POST', '/technical-office/5/complete'], ['DELETE', '/leads/5']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/technical-office/export'], ['GET', '/technical-office/5/template'], ['POST', '/technical-office/shortages/import']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});
test('the stock takes whole units only', () => {
  assert.throws(() => assertWhole('رخام', 1.5, 'status'));
  assert.doesNotThrow(() => assertWhole('رخام', 10.5 - 0.5, 'status'));
});
test('a scanned code says what its type means', () => {
  assert.equal(contentOf('location', '{"latitude":"30.05","longitude":31.2}'), 'https://www.google.com/maps?q=30.05,31.2');
  assert.equal(contentOf('sms', '{"phone":"010 1","message":"a b&c~"}'), 'sms:0101?body=a+b%26c%7E');
  assert.equal(contentOf('url', 'example.com/a'), 'https://example.com/a');
  for (const [type, content] of [['url', 'not an address'], ['url', 'x.com/\r\nSet-Cookie: a'], ['phone', 'abc'], ['wifi', '{}'], ['wifi', 'x'], ['email', '{"email":"x"}'], ['location', '{"latitude":95,"longitude":0}']] as const) assert.throws(() => contentOf(type, content), `${type} ${content}`);
});
test('the QR codes are ours', () => {
  for (const [method, path] of [['GET', '/qr'], ['POST', '/qr/5/meeting'], ['GET', '/qr/5/scan'], ['POST', '/qr/cleanup']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['GET', '/qr/export'], ['GET', '/qr/5/download']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
});
test('custodies are ours', () => {
  for (const [method, path] of [['GET', '/custodies'], ['GET', '/custodies/mine'], ['GET', '/custodies/reports/employee-file/5'], ['PUT', '/custodies/5'], ['POST', '/custodies/5/approve-admin'], ['POST', '/custodies/5/settle'], ['PUT', '/custodies/5/expenses/6'], ['POST', '/custodies/5/expenses/6/void']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/custodies/5/add-expense'], ['DELETE', '/custodies/5/expenses/6']] as const) assert.ok(isScreen(method, path), `${method} ${path}`);
  for (const [method, path] of [['POST', '/custodies/5'], ['GET', '/custodies/export']] as const) assert.ok(!isScreen(method, path), `${method} ${path}`);
});
test('a browser that waits for messages is reached at a push service only', () => {
  for (const address of ['https://fcm.googleapis.com/fcm/send/x', 'https://updates.push.services.mozilla.com/wpush/v2/x']) assert.ok(isPushService(address), address);
  for (const address of ['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://[::1]/x', 'https://localhost/x', 'https://db.internal/x', 'https://push.example.com:8443/x', 'https://2130706433/x', 'nothing']) assert.ok(!isPushService(address), address);
});
test('a job runs at its time, or every so many minutes', () => {
  assert.ok(isDue('02:30', '02:30')); assert.ok(!isDue('02:30', '02:31'));
  for (const [time, due] of [['00:00', true], ['10:15', true], ['10:16', false]] as const) assert.equal(isDue(15, time), due, time);
});
test('the code of a tax invoice holds each value with its length in bytes', () => {
  const sum = (value: string) => ({ toFixed: () => value }) as never; const day = new Date('2026-12-31T10:20:30Z');
  const bytes = Buffer.from(taxCode({ seller: { name: 'شركة', vat_number: '300' }, invoice_date: day, created_at: day, total: sum('115.00'), tax_amount: sum('15.00') }), 'base64');
  const values: string[] = [];
  for (let at = 0; at < bytes.length; at += 2 + bytes[at + 1]!) { assert.equal(bytes[at], values.length + 1); values.push(bytes.subarray(at + 2, at + 2 + bytes[at + 1]!).toString()); }
  assert.deepEqual(values, ['شركة', '300', '2026-12-31T10:20:30Z', '115.00', '15.00']);
});
test('a subscription ends on its last paid day', () => {
  for (const [start, months, end] of [['2027-01-31', 1, '2027-02-27'], ['2028-01-31', 1, '2028-02-28'], ['2027-01-01', 12, '2027-12-31'], ['2026-12-15', 2, '2027-02-14'], ['2027-01-01', null, null]] as const) assert.equal(lastPaidDay(start, months), end, `${start} + ${months}`);
  assert.deepEqual(['lifetime', 'monthly', 'yearly', 'custom'].map((plan) => monthsOf(plan, 7)), [null, 1, 12, 7]);
  assert.deepEqual(withRequired(['ai']), ['crm', 'finance', 'ai']);
});
test('a company shows its own look only, and white words stay readable', () => {
  const brand = brandOf('/nowhere', { company: { name: 'أ & ب', slug: 'ab', domain: null, logo_path: null, primary_color: '#ffffff', secondary_color: '#ffffff', accent_color: '#000000' }, host: 'ab.test' });
  assert.equal(brand.displayName, 'أ & ب'); assert.match(brand.logoLightUrl, /^data:image\/svg\+xml;base64,/);
  assert.notEqual(panelColor('#ffffff'), '#ffffff'); assert.equal(panelColor('#001a5c'), '#001a5c');
});

test('the wall clock follows the zone through both changes of the hour', () => {
  const read = (zone: string, at: Date) => at.toLocaleString('sv-SE', { timeZone: zone });
  // Cairo moves its clocks in April and October; Nepal stands at a quarter.
  for (const zone of ['Africa/Cairo', 'Asia/Kathmandu', 'UTC']) for (const start of ['2026-04-23T20:00:00Z', '2026-10-29T19:00:00Z', '2027-01-01T10:59:59.999Z']) {
    for (let minutes = 0; minutes < 300; minutes += 7) {
      const at = new Date(Date.parse(start) + minutes * 60_000);
      assert.equal(wallClockNow(zone, at).toISOString().slice(0, 19).replace('T', ' '), read(zone, at));
    }
  }
});

test('an "or" stays in brackets beside a condition written by hand', () => {
  assert.equal(Prisma.sql`x and ${any(Prisma.sql`a`, Prisma.sql`b`)} and y`.sql, 'x and ((a) or (b)) and y');
});
