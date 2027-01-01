// The rest of HR: titles, awards, penalties, leave types, insurance, salary templates, training, recruitment, settings, reports and the overview. Needs seed-hr-rest.sql.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { both, NOTIFICATIONS, part, sameRows, visits, written } from './steps.mjs';
import { createRequire } from 'node:module';
import { FILES, idOf, NEST_DB, same, signIn, sql } from './visitors.mjs';

const { CFB } = createRequire(import.meta.url)('xlsx');

const { people, enter, view, step, allow } = visits({
  // Laravel's award pages hold every column of the people in them. Ours hold the name and the code.
  hidden: [/^\.body\.props\.(appreciations?|awards)\.(data\.\d+\.|\d+\.)?(user|awarded_by|awardedBy)\.\w+(\.\w+)*$/, /^\.body\.props\.(translations|current_language|direction|is_rtl)/, /^\.body\.props\.data\.(shifts|workSites\.sites)\.\d+\.deleted_at$/, /^\.body\.appreciation\.(user|awarded_by|awardedBy)\.\w+(\.\w+)*$/],
  // Laravel's links in the reports lead to the front page, it has no words for one rule, and it names two things wrong with a file that is no file.
  // Nor whose an award is.
  other: [/^\.body\.appreciation\.(tenant_id|deleted_at): (1|null) <> undefined$/, /^\.body(\.props)?\.appreciations?\.(data\.\d+\.)?tenant_id: 1 <> null$/, /(attachment|certificate)(_url|_path)?: "(.*\/)[A-Za-z0-9]{40}(\.\w+)" <> "\3[A-Za-z0-9]{40}\4"$/, /certificate_path: "hr\/certificates\/certificate_\d+_\w+\.pdf" <> "hr\/certificates\/certificate_\d+_.*\.pdf"$/, /^\.body\.props\.rows\.(path|\w+_page_url|links\.\d+\.url): /, /<> "validation\.lte\.numeric"/, /errors\.certificate\.1: undefined/],
});
both("update users set status='terminated', employee_code=null where name='other'");
test('sign in', () => enter('chief', 'lead', 'mona', 'blind', 'reader', 'hrsettings', 'branchboss', 'worker', 'super'));

const H = '/hr'; const everyone = () => Object.keys(people);
const look = (name, paths, missing = []) => part(name, async (t) => {
  for (const who of everyone()) for (const path of paths) await view(t, who, H + path);
  for (const path of missing) await view(t, 'chief', H + path);
  for (const mode of ['html', 'json']) { await view(t, 'chief', H + paths[0], mode); await view(t, 'worker', H + paths[0], mode); }
});
look('lists', ['/designations', '/designations?search=engineer', '/designations?is_active=0&level=senior', '/designations?page=2&per_page=5', '/designations/create', '/designations/201', '/designations/202', '/designations/201/edit', '/award-types', '/leave-types', '/insurance', '/insurance-plans', '/payroll-schema'], ['/designations/204', '/designations/99999', '/designations/99999/edit']);
look('awards', ['/appreciations', '/appreciations?year=2026', '/appreciations?award_type_id=201&month=12&year=2026', '/appreciations?user_id=123', '/appreciations?is_public=0', '/appreciations-board', '/appreciations/create', '/appreciations/employee-context?user_id=123', '/appreciations/employee-context', '/appreciations/201', '/appreciations/202', '/appreciations/203', '/appreciations/201/edit',
  '/penalties', '/penalties?user_id=124', '/penalties?penalty_type_id=101', '/penalties?user_id=x'], ['/appreciations/99999', '/appreciations/99999/edit', '/appreciations/employee-context?user_id=99999']);
look('courses', ['/training', '/training?page=2&per_page=2', '/training/201', '/training/202', '/training/203', '/training/206', '/recruitment/openings', '/recruitment/applicants', '/recruitment/applicants?page=2', '/recruitment/applicants?search=0100', '/recruitment/applicants?job_opening_id=202&status=new', '/recruitment/applicants/101', '/recruitment/applicants/201', '/recruitment/applicants/202'],
  ['/training/204', '/training/205', '/training/99999', '/recruitment/applicants/102', '/recruitment/applicants/99999']);
look('overview', ['', '?period=today', '?period=week', '?period=month', '?period=quarter', '?period=year', '?period=x', '?department_id=101', '?department_id=102&period=month', '/settings', ...['organization', 'leaves', 'attendance', 'salaries', 'insurance', 'recruitment', 'x'].map((c) => `/settings?category=${c}`)]);

const REPORTS = ['employees', 'headcount', 'attendance', 'site_hours', 'leaves', 'leave_balances', 'short_leaves', 'permissions', 'overtime', 'salaries', 'salary_cost', 'advances', 'adjustments', 'insurance', 'openings', 'applicants', 'appraisals', 'awards', 'training', 'penalties'];
// Rows of one month or day come in any order in Laravel.
const sorted = (body) => body?.props?.rows?.data?.sort((a, b) => (JSON.stringify(a) < JSON.stringify(b) ? -1 : 1));
const FILTERS = ['', '&from=2026-11-01&to=2026-12-10', '&department_id=101&to=2027-12-31', '&employee_id=123&from=2026-12-01', '&page=2'];
for (const [name, list] of [['reports1', REPORTS.slice(0, 10)], ['reports2', REPORTS.slice(10)]]) part(name, async (t) => {
  // The report's name sorts last, as the page address has it.
  const path = (report, more) => `${H}/reports?${[...new URLSearchParams(`report=${report}${more}`)].sort(([a], [b]) => (a < b ? -1 : 1)).map(([k, v]) => `${k}=${v}`).join('&')}`;
  for (const report of list) { for (const more of FILTERS) await view(t, 'chief', path(report, more), 'inertia', sorted); for (const who of ['blind', 'reader', 'branchboss', 'super']) await view(t, who, path(report, ''), 'inertia', sorted); }
  for (const more of ['&from=x', '&to=2026-13-01', '&department_id=x', '&from=2026-1-1', '&employee_id=99999']) await view(t, 'chief', path(list[0], more));
  await view(t, 'chief', path('unknown', '')); await view(t, 'worker', path(list[0], '')); await view(t, 'chief', `${H}/reports`, 'html');
});

const on = (t, home) => (who, method, path, body, look_ = home) => step(t, who, method, H + path, body, { referer: H + home, look: H + look_ });
part('titles', async (t) => {
  let go = on(t, '/designations?per_page=50');
  const title = { name: 'Safety Officer', name_ar: 'مسؤول سلامة', description: 'وصف', level: 'mid', parent_id: 201, responsibilities: ['أ', 'ب'], requirements: [], min_salary: 100, max_salary: 200.5, is_active: true };
  for (const [who, body] of [['mona', title], ['reader', title], ['hrsettings', { ...title, name: 'By settings', name_ar: null }], ['chief', {}], ['chief', { ...title, name: 'n'.repeat(256), level: 'x', parent_id: 99999, responsibilities: 'x', min_salary: -5, max_salary: -1, is_active: 'x' }], ['chief', { ...title, min_salary: 300 }], ['chief', title], ['chief', title], ['chief', { name: 'مهندس موقع', level: 'junior', parent_id: null }], ['chief', { name: '؟؟', level: 'junior', parent_id: null }]]) await go(who, 'POST', '/designations', body);
  for (const [who, id, body] of [['reader', 202, title], ['chief', 202, {}], ['chief', 202, { ...title, name: 'Site Engineer A', parent_id: 201 }], ['chief', 202, { name: 'Site Engineer A', level: 'senior' }], ['chief', 201, { ...title, name: 'Lead Engineer', parent_id: 202 }], ['hrsettings', 203, { name: 'Old title', level: 'senior', is_active: false, parent_id: null }], ['chief', 204, title], ['chief', 1, { name: 'Owner Secretary', level: 'mid', name_ar: 'سكرتيرة' }], ['chief', 99999, title]]) await go(who, 'PUT', `/designations/${id}`, body);
  for (const [who, id] of [['reader', 203], ['hrsettings', 203], ['chief', 201], ['chief', 202], ['chief', 203], ['chief', 204], ['chief', 10001], ['chief', 99999]]) await go(who, 'DELETE', `/designations/${id}`);

  go = on(t, '/award-types');
  const award = { name: 'Team', name_ar: 'فريق', description: 'وصف', type: 'incentive', default_amount: 50, is_active: true };
  for (const [who, body] of [['reader', award], ['hrsettings', award], ['chief', award], ['chief', {}], ['chief', { name: 'n'.repeat(256), name_ar: 'الأفضل', type: 'x', default_amount: 1000000, is_active: 'x' }], ['chief', { name: 'Star', type: 'gift' }], ['chief', { name: 'Foreign', type: 'gift' }]]) await go(who, 'POST', '/award-types', body);
  for (const [who, id, body] of [['reader', 201, award], ['chief', 201, {}], ['chief', 201, { ...award, name: 'Best', name_ar: null, default_amount: null }], ['chief', 101, { ...award, name: 'Star', name_ar: 'نجم' }], ['chief', 204, award], ['chief', 99999, award]]) await go(who, 'PUT', `/award-types/${id}`, body);
  for (const [who, id] of [['reader', 202], ['chief', 201], ['chief', 202], ['chief', 204], ['chief', 99999]]) await go(who, 'DELETE', `/award-types/${id}`);

  go = on(t, '/leave-types');
  const kind = { name: 'Study', name_ar: 'دراسية', description: 'وصف', max_days_per_year: 5, is_paid: true, requires_approval: true, requires_attachment: false, is_active: true, color: '#123456', carry_forward: false };
  for (const [who, body] of [['reader', kind], ['hrsettings', kind], ['chief', {}], ['chief', kind], ['chief', kind], ['chief', { ...kind, name: 'n'.repeat(256), max_days_per_year: 'x', color: 'c'.repeat(80), is_paid: 'x' }], ['chief', { ...kind, name: 'Bare', name_ar: null, max_days_per_year: 400 }]]) await go(who, 'POST', '/leave-types', body);
  for (const [who, id, body] of [['reader', 102, kind], ['chief', 102, {}], ['chief', 102, { ...kind, name: 'Annual', max_days_per_year: 25 }], ['chief', 105, kind], ['chief', 99999, kind]]) await go(who, 'PUT', `/leave-types/${id}`, body);
});
part('money', async (t) => {
  let go = on(t, '/insurance-plans');
  const plan = { name: 'خطة ج', monthly_cost: 200, employee_share: 50.5 };
  for (const [who, body] of [['reader', plan], ['hrsettings', plan], ['chief', {}], ['chief', { name: 'n'.repeat(101), monthly_cost: 1000001, employee_share: -1 }], ['chief', { ...plan, employee_share: 201 }], ['chief', { ...plan, monthly_cost: 'x', employee_share: 'x' }], ['chief', plan]]) await go(who, 'POST', '/insurance-plans', body);
  for (const [who, id, body] of [['reader', 101, plan], ['chief', 101, { ...plan, name: 'خطة أ' }], ['chief', 102, plan], ['chief', 99999, plan]]) await go(who, 'PUT', `/insurance-plans/${id}`, body);
  for (const [who, id] of [['reader', 201], ['chief', 101], ['chief', 201], ['chief', 102], ['chief', 99999]]) await go(who, 'DELETE', `/insurance-plans/${id}`);

  go = on(t, '/payroll-schema');
  const schema = { name: 'New', name_ar: 'جديد', is_default: false, late_deduction_type: 'per_minute', late_deduction_value: 2.5, late_grace_minutes: 10, late_strict_mode: true, transport_allowance_default: 100, misconduct_deduction_default: null, leave_deduction_daily_ratio: 0.05, bonus_default: null, incentive_items: [{ label: 'حافز', amount: 30 }, { label: '', amount: 5 }, { label: 'صفر', amount: 0 }] };
  for (const [who, body] of [['reader', schema], ['hrsettings', schema], ['chief', {}], ['chief', { ...schema, name: 'n'.repeat(121), late_deduction_type: 'x', late_deduction_value: 100000, late_grace_minutes: 241, leave_deduction_daily_ratio: 2, incentive_items: 'x' }], ['chief', { ...schema, incentive_items: [{ label: 'l'.repeat(256), amount: -1 }, 'x'] }], ['chief', { ...schema, name: 'Third', is_default: true, leave_deduction_daily_ratio: null, late_grace_minutes: null }]]) await go(who, 'POST', '/payroll-schema', body);
  for (const [who, id, body] of [['chief', 201, {}], ['chief', 201, { ...schema, name: 'Spare' }], ['chief', 101, { ...schema, name: 'First', is_default: true }], ['chief', 101, { ...schema, name: 'First', is_default: false }], ['chief', 103, schema], ['chief', 99999, schema]]) await go(who, 'PUT', `/payroll-schema/${id}`, body);
  for (const [who, id] of [['reader', 201], ['chief', 201], ['chief', 103], ['chief', 99999]]) await go(who, 'POST', `/payroll-schema/${id}/set-default`, {});
  for (const [who, id] of [['reader', 101], ['chief', 101], ['chief', 102], ['chief', 201], ['chief', 10001], ['chief', 99999]]) await go(who, 'DELETE', `/payroll-schema/${id}`);

  go = on(t, '/penalties');
  const fine = { user_id: 123, penalty_type_id: 101, penalty_date: '2026-12-20', reason: 'سبب', deduction: 50 };
  for (const [who, body] of [['reader', fine], ['chief', {}], ['chief', { user_id: 10, penalty_type_id: 202, penalty_date: '2027-05-01', reason: 'r'.repeat(1001), deduction: -1 }], ['chief', { ...fine, penalty_date: 'x', user_id: 'x', penalty_type_id: 203 }], ['chief', fine], ['chief', { ...fine, deduction: null }], ['chief', { ...fine, deduction: 0 }], ['chief', { ...fine, user_id: 121 }], ['chief', { ...fine, penalty_date: '2026-10-20' }], ['chief', { ...fine, user_id: 128 }], ['chief', { ...fine, user_id: 122, penalty_date: '2026-11-20' }]]) await go(who, 'POST', '/penalties', body);
  for (const [who, body] of [['reader', { name: 'x', is_active: true }], ['chief', {}], ['chief', { name: 'تأخير متكرر', is_active: true }], ['chief', { name: 'نوع', default_deduction: 12.5, is_active: true }], ['chief', { name: 'أجنبي', default_deduction: 'x', is_active: 'x' }]]) await go(who, 'POST', '/penalties/types', body);
  for (const [who, id, body] of [['chief', 101, { name: 'تأخير متكرر', default_deduction: null, is_active: false }], ['chief', 203, { name: 'س', is_active: true }], ['chief', 99999, { name: 'س', is_active: true }]]) await go(who, 'PUT', `/penalties/types/${id}`, body);
  for (const [who, id] of [['reader', 201], ['chief', 101], ['chief', 201], ['chief', 203], ['chief', 99999]]) await go(who, 'DELETE', `/penalties/types/${id}`);
  for (const [who, id] of [['reader', 201], ['chief', 201], ['chief', 202], ['chief', 203], ['chief', 10001], ['chief', 99999]]) await go(who, 'DELETE', `/penalties/${id}`);

  const award = { award_name: 'الأفضل', description: 'وصف', value: 10, award_date: '2026-12-01', achievement: 'إنجاز', notes: null, is_public: true };
  for (const [who, id, body] of [['reader', 201, award], ['mona', 201, award], ['chief', 201, {}], ['chief', 201, { ...award, award_name: 'n'.repeat(256), value: 1000000, award_date: '2027-03-01', achievement: 'a'.repeat(501), is_public: 'x', certificate: 'x' }], ['chief', 201, award], ['chief', 202, { ...award, is_public: undefined }], ['chief', 99999, award]]) await step(t, who, 'PUT', `${H}/appreciations/${id}`, body, { referer: `${H}/appreciations/${id}/edit`, look: `${H}/appreciations/${id}` });
});
part('training', async (t) => {
  let go = on(t, '/training');
  const course = { title: 'دورة جديدة', provider: 'جهة', description: null, starts_on: '2027-02-20', ends_on: '2027-02-21', cost_per_person: 300, status: 'open' };
  for (const [who, body] of [['lead', course], ['reader', course], ['chief', {}], ['chief', { title: 't'.repeat(256), provider: 'p'.repeat(256), description: 'd'.repeat(5001), starts_on: '2027-02-20', ends_on: '2027-02-19', cost_per_person: -1, status: 'x' }], ['chief', { ...course, starts_on: 'x', ends_on: 'y', cost_per_person: 10000000 }], ['chief', course], ['blind', { ...course, status: 'closed', ends_on: null }]]) await go(who, 'POST', '/training', body);
  for (const [who, id, body] of [['lead', 202, course], ['chief', 202, {}], ['chief', 202, { ...course, title: 'مجانية', cost_per_person: 0 }], ['chief', 204, course], ['chief', 99999, course]]) await go(who, 'PUT', `/training/${id}`, body);
  for (const [who, id, users] of [['lead', 201, [123]], ['lead', 201, [127]], ['lead', 201, [124]], ['lead', 201, []], ['lead', 201, ['x']], ['lead', 203, [123]], ['mona', 201, [127]], ['worker', 201, [123]], ['blind', 201, [122, 122, 131]], ['chief', 201, [126, 128, 10]], ['chief', 201, 'x'], ['chief', 99999, [123]]]) await go(who, 'POST', `/training/${id}/nominations`, { user_ids: users }, `/training/${id}`);
  for (const [who, id] of [['mona', 202], ['chief', 205], ['lead', 211], ['lead', 203], ['lead', 99999]]) await go(who, 'DELETE', `/training/nominations/${id}`, undefined, '/training/202');
  const answer = (who, id, what, body, page = 201) => step(t, who, 'POST', `${H}/training/nominations/${id}/${what}`, body, { referer: `${H}/training/${page}`, look: `${H}/training/${page}` });
  for (const [who, id, what, body = {}, page] of [['lead', 202, 'approve'], ['chief', 204, 'approve'], ['blind', 204, 'approve'], ['chief', 202, 'approve'], ['chief', 202, 'approve'], ['chief', 210, 'approve'], ['chief', 205, 'approve', {}, 202], ['chief', 208, 'approve', {}, 206], ['chief', 209, 'approve', {}, 207], ['chief', 203, 'approve'],
    ['chief', 201, 'reject'], ['chief', 201, 'reject', { rejection_reason: 'r'.repeat(501) }], ['chief', 201, 'reject', { rejection_reason: 'سبب' }], ['chief', 201, 'reject', { rejection_reason: 'سبب' }], ['chief', 206, 'reject', { rejection_reason: 'سبب' }, 203], ['chief', 205, 'reject', { rejection_reason: 'سبب' }, 202], ['chief', 99999, 'approve']]) await answer(who, id, what, body, page);
  for (const ids of [[], ['x'], [204, 208, 99999], [210, 209]]) await step(t, 'chief', 'POST', `${H}/training/nominations/bulk-approve`, { ids }, { referer: `${H}/training/201`, look: `${H}/training/201` });
  for (const [who, body] of [['chief', {}], ['chief', { ids: [207, 209, 99999] }], ['chief', { ids: [207, 209, 99999], rejection_reason: 'سبب' }], ['lead', { ids: [207], rejection_reason: 'سبب' }]]) await step(t, who, 'POST', `${H}/training/nominations/bulk-reject`, body, { referer: `${H}/training/201`, look: `${H}/training/201` });
  for (const [who, id] of [['lead', 206], ['chief', 201], ['chief', 206], ['chief', 204], ['chief', 99999]]) await go(who, 'DELETE', `/training/${id}`);
});
part('hiring', async (t) => {
  const go = on(t, '/recruitment/openings');
  const job = { title: 'فني', department_id: 101, designation_id: 201, description: 'وصف', status: 'open' };
  for (const [who, body] of [['reader', job], ['chief', {}], ['chief', { title: 't'.repeat(256), department_id: 'x', designation_id: 204, description: 'd'.repeat(5001), status: 'x' }], ['chief', job], ['chief', { title: 'مختصر', status: 'closed' }]]) await go(who, 'POST', '/recruitment/openings', body);
  for (const [who, id, body] of [['reader', 201, job], ['chief', 201, {}], ['chief', 201, { ...job, department_id: null, designation_id: null, description: null }], ['chief', 203, job], ['chief', 99999, job]]) await go(who, 'PUT', `/recruitment/openings/${id}`, body);
  for (const [who, id, body] of [['reader', 201, { status: 'offer' }], ['chief', 201, {}], ['chief', 201, { status: 'x', note: 'n'.repeat(2001) }], ['chief', 201, { status: 'interview', note: 'ملاحظة' }], ['chief', 201, { status: 'interview' }], ['chief', 202, { status: 'hired', note: null }], ['chief', 102, { status: 'hired' }], ['chief', 99999, { status: 'hired' }]]) await go(who, 'PUT', `/recruitment/applicants/${id}/status`, body, `/recruitment/applicants/${id}`);
});

const pdf = ['a b.pdf', FILES.pdf, 'application/pdf']; const missing = (t, who, path) => t.test(`${path} is missing for ${who}`, async () => { const [a, b] = await Promise.all(people[who].map((visitor) => visitor.send('GET', path, { mode: 'html' }))); assert.equal(b.status, a.status); });
const bad = ['x.pdf', FILES.text, 'application/pdf'];
part('certificates', async (t) => {
  const home = `${H}/appreciations`; const give = { user_id: 123, award_type_id: 201, award_name: 'موظف الشهر', description: 'وصف', achievement: 'أنجز المشروع <b>بسرعة</b>', award_date: '2026-12-30', value: null, notes: 'ن', is_public: false };
  const send = (who, path, body, file, look = home) => step(t, who, 'POST', path, body, { referer: `${home}/create`, look, files: { certificate: file } });
  for (const [who, body] of [['reader', give], ['chief', {}], ['chief', { ...give, user_id: 99999, award_type_id: 99999, award_name: 'a'.repeat(256), description: 'd'.repeat(1001), achievement: 'a'.repeat(501), award_date: '2027-02-01', value: 'x', is_public: 'x' }], ['chief', { ...give, user_id: 'x', award_type_id: 'x', award_date: 'x', value: -1 }], ['chief', give]]) await step(t, who, 'POST', home, body, { referer: `${home}/create`, look: home });
  const id = idOf('appreciations', 'id = (select max(id) from appreciations)'); const at = `${home}/${id}`;
  await view(t, 'chief', at); await view(t, 'mona', at); // Laravel draws it with DomPDF, which shapes Arabic in its own way.
  await t.test('the certificate drawn here', async () => { for (const who of ['chief', 'mona']) { const [a, b] = (await Promise.all(people[who].map((visitor) => written(visitor, `${at}/download-certificate`)))).map(({ status, type, name }) => ({ status, type, name })); assert.deepEqual(b, a); assert.equal(b.status, 200); } });
  await t.test('what it says', async () => { const { words } = await written(people.chief[1], `${at}/download-certificate`); for (const word of ['2026-12-30', 'mona', 'chief']) assert.ok(words.join('').includes(word), word); }); await view(t, 'lead', `${at}/download-certificate`, 'html');
  await send('chief', home, { ...give, value: 50.5, is_public: '1' }, bad); await send('chief', home, { ...give, value: 50.5, is_public: '1', award_type_id: 202, award_date: '2026-12-29' }, pdf);
  const second = `${home}/${id + 1}`; await t.test('the file that came', () => same(people.chief, 'GET', `${second}/download-certificate`, { mode: 'html', allow }));
  await step(t, 'chief', 'POST', home, { ...give, user_id: 122, award_date: '2026-12-28' }, { mode: 'json', look: home });
  for (const file of [bad, ['صورة.png', FILES.png, 'image/png']]) await send('chief', second, { ...give, award_date: '2026-12-29', value: 5, _method: 'PUT' }, file, second); await step(t, 'chief', 'PATCH', second, { ...give, award_date: '2026-12-29', value: 5, award_name: 'غيره' }, { look: second });
  await t.test('the file that replaced it', () => same(people.chief, 'GET', `${second}/download-certificate`, { mode: 'html', allow }));
  for (const [who, row] of [['reader', id], ['chief', id], ['chief', id], ['chief', id + 1], ['chief', 201], ['chief', 99999]]) await step(t, who, 'DELETE', `${home}/${row}`, undefined, { look: home });
  for (const row of [202, 99999]) await missing(t, 'chief', `${home}/${row}/download-certificate`);
});

const docx = (lines) => { const zip = CFB.utils.cfb_new(); CFB.utils.cfb_add(zip, '/[Content_Types].xml', Buffer.from('<Types/>')); CFB.utils.cfb_add(zip, '/word/document.xml', Buffer.from(`<w:document><w:body>${lines.map((line) => `<w:p><w:r><w:t>${line}</w:t></w:r></w:p>`).join('')}</w:body></w:document>`)); return Buffer.from(CFB.write(zip, { fileType: 'zip', type: 'buffer', compression: true })); };
/** One page of plain Latin lines. */
const plainPdf = (lines) => {
  const text = `BT /F1 12 Tf 50 750 Td 16 TL ${lines.map((line) => `(${line.replace(/[()\\]/g, '\\$&')}) Tj T*`).join(' ')} ET`;
  const parts = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>', '<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>', `<</Length ${text.length}>>stream\n${text}\nendstream`, '<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>'];
  let out = '%PDF-1.4\n'; const at = parts.map((part, i) => { const from = out.length; out += `${i + 1} 0 obj\n${part}\nendobj\n`; return from; });
  const end = out.length; return `${out}xref\n0 6\n0000000000 65535 f \n${at.map((n) => `${String(n).padStart(10, '0')} 00000 n \n`).join('')}trailer<</Size 6/Root 1 0 R>>\nstartxref\n${end}\n%%EOF`;
};
const CVS = {
  arabic: ['الاسم: أحمد محمد علي', 'تليفون: ٠١٠ ١٢٣٤ ٥٦٧٨', 'البريد: Ahmed.Ali@Mail.com', 'تاريخ الميلاد: ١٥/٣/١٩٩٠', 'الحالة الاجتماعية: متزوج', 'النوع: ذكر', 'خبرة ٧ سنوات في المقاولات', 'المراجع', '01199999999 ref@x.com'],
  bare: ['سيرة ذاتية', 'منى سعيد حسن', 'العمر: 28', 'أعزب', 'خبرة 3 سنوات ثم خبرة 5 سنوات', 'هاتف +20 (11) 2345 6789'], months: ['Curriculum Vitae', 'Sara O&apos;Neil', 'Born on 5th March 1992', 'Marital status: single', 'Gender: Female', 'Years of experience: 4', 'mobile 0020 12-3456-7890'],
  turned: ['DOB: 03/25/1988', 'Name - John A. Smith', '12+ years of professional experience', 'some words to be long enough'], odd: ['date of birth 31/02/1990', 'Cairo Egypt', 'Experience: 70', 'born 2020-01-01', 'just a few more words here'], short: ['hi'],
};
part('applying', async (t) => {
  const home = `${H}/recruitment/applicants`; const who_ = { job_opening_id: 201, name: 'متقدم', phone: '01012345678', email: 'A@x.test', date_of_birth: '1995-02-03', experience_years: 3, marital_status: 'single', gender: 'female', notes: 'ن' };
  const send = (who, body, file) => step(t, who, 'POST', home, body, { referer: home, files: { cv: file } });
  for (const [who, body] of [['reader', who_], ['chief', {}], ['chief', { ...who_, job_opening_id: 202 }], ['chief', { ...who_, job_opening_id: 203, name: 'n'.repeat(256), phone: '1'.repeat(21), email: 'x', date_of_birth: '2027-02-01', experience_years: 61, marital_status: 'x', gender: 'x', notes: 'n'.repeat(2001) }], ['chief', { ...who_, date_of_birth: '3/2/1995', experience_years: 'x', email: null }], ['chief', who_]]) await step(t, who, 'POST', home, body, { referer: home });
  for (const file of [bad, ['cv.txt', FILES.pdf, 'application/pdf'], ['big.pdf', Buffer.concat([Buffer.from(FILES.pdf), Buffer.alloc(6_000_000)]), 'application/pdf'], pdf]) await send('chief', who_, file);
  const id = idOf('job_applicants', 'id = (select max(id) from job_applicants)'); for (const who of ['chief', 'reader', 'mona']) await t.test(`the CV as ${who}`, () => same(people[who], 'GET', `${home}/${id}/cv`, { mode: 'html', allow }));
  for (const row of [201, 202, 99999]) await missing(t, 'chief', `${home}/${row}/cv`);
  const read = (who, file, name) => t.test(`reads ${name} as ${who}`, () => same(people[who], 'POST', `${home}/parse-cv`, { mode: 'json', files: { cv: file }, allow }));
  for (const [name, lines] of Object.entries(CVS)) await read('chief', [`${name}.docx`, docx(lines), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], name);
  for (const name of ['months', 'turned', 'odd', 'short']) await read('chief', [`${name}.pdf`, plainPdf(CVS[name]), 'application/pdf'], `${name} on paper`);
  await read('chief', pdf, 'an empty PDF'); await read('chief', bad, 'no PDF'); await read('chief', ['x.doc', FILES.pdf, 'application/pdf'], 'a wrong name'); await read('reader', pdf, 'nothing'); await t.test('no file', () => same(people.chief, 'POST', `${home}/parse-cv`, { mode: 'json', body: {}, allow }));
});
part('reportfiles', async (t) => {
  for (const report of ['', ...REPORTS, 'x']) await t.test(`the file of ${report || 'no report'}`, async () => {
    const [a, b] = (await Promise.all(people.chief.map((visitor) => visitor.send('GET', `${H}/reports/export${report && `?report=${report}`}`, { mode: 'html' })))).map(({ status, file, body }) => ({ status, file, lines: String(body).split('\n').sort() })); assert.deepEqual(b, a); assert.equal(b.status, 200);
  });
  for (const who of ['blind', 'reader', 'branchboss', 'super', 'worker']) for (const report of ['employees', ...(who === 'super' ? [] : ['salaries'])]) await view(t, who, `${H}/reports/export?report=${report}`, 'html'); await view(t, 'chief', `${H}/reports/export?from=x`, 'html'); await view(t, 'chief', `${H}/reports/export?department_id=101&from=2026-11-01&report=attendance&to=2026-12-31`, 'html');
});

const day = 'created_at::date::text';
sameRows({
  roles: 'select slug,name,tenant_id from roles', designations: "select id,name,name_ar,description,level,parent_id,responsibilities::jsonb::text,requirements::jsonb::text,min_salary,max_salary,is_active,tenant_id,(select slug from roles where id=role_id),deleted_at is null from designations", awards: `select id,name,name_ar,description,type,default_amount,icon,color,is_active,tenant_id,${day} from award_types`,
  given: `select id,award_name,description,value,award_date,achievement,notes,regexp_replace(regexp_replace(certificate_path,'[A-Za-z0-9]{40}','R'),'(certificate_[0-9]+)_.*','\\1'),is_public,user_id,award_type_id,awarded_by,deleted_at is null,updated_at::date from appreciations`, kinds: 'select (to_jsonb(l) - \'created_at\' - \'updated_at\')::text from leave_types l', plans: 'select id,name,monthly_cost,employee_share,tenant_id from medical_insurance_plans', schemas: "select (to_jsonb(p) - 'created_at' - 'updated_at')::text from payroll_schema p",
  penalties: 'select id,user_id,penalty_type_id,penalty_date,reason,salary_adjustment_request_id,created_by,tenant_id,deleted_at is null from penalties', types: 'select id,name,default_deduction,is_active,tenant_id from penalty_types', deductions: 'select id,user_id,type,amount,month,year,reason,status,created_by,tenant_id,manager_approved_by from salary_adjustment_requests',
  courses: 'select id,title,provider,description,starts_on,ends_on,cost_per_person,status,tenant_id,deleted_at is null from training_courses', nominations: 'select training_course_id,user_id,nominated_by,status,decided_by,decided_at is null,rejection_reason,expense_id is null,tenant_id from training_nominations',
  expenses: "select category,description,amount,status,expense_date,fiscal_period_id is null,(select account_code from chart_of_accounts where id=account_id),cost_center_id,department_id,created_by,tenant_id,exchange_rate,deleted_at is null from expenses", accounts: 'select account_code,account_name,account_type,normal_balance,tenant_id,current_balance from chart_of_accounts',
  openings: 'select id,title,department_id,designation_id,description,status,tenant_id from job_openings', applicants: `select id,status,name,phone,email,job_opening_id,date_of_birth,gender,marital_status,experience_years,notes,regexp_replace(cv_path,'[A-Za-z0-9]{40}','R'),tenant_id from job_applicants`, months: 'select user_id,year,month,performance_score,total_appreciations,attendance_percentage,late_count,leave_days from employee_performance', logs: 'select applicant_id,"from","to",note,user_id,tenant_id from job_applicant_status_logs', notifications: NOTIFICATIONS, users: 'select id,designation_id,role from users',
});

part('better', async (t) => {
  await t.test('a title cannot be above itself', async () => {
    const [, chief] = people.chief;
    const answer = await chief.send('PUT', '/hr/designations/202', { mode: 'json', body: { name: 'Site Engineer', level: 'mid', parent_id: 202 } });
    assert.equal(answer.status, 302); assert.equal(sql(NEST_DB, 'select parent_id from designations where id=202'), '201');
  });
  await t.test('two approvals at once stay within the training budget', async () => {
    const [, chief] = people.chief;
    // 900 for the quarter with 400 held: one more course of 400 fits, two do not.
    await Promise.all([202, 210].map((id) => chief.send('POST', `/hr/training/nominations/${id}/approve`, { body: {} })));
    assert.equal(sql(NEST_DB, "select count(*) from training_nominations where training_course_id=201 and status='approved'"), '2');
  });
  await t.test('another company sees and changes none of it', async () => {
    both("update users set role='admin', status='active' where name='other'");
    const [, other] = await signIn('other');
    const send = async (method, path, body, status = 404) => { const answer = await other.send(method, `/hr${path}`, { body }); assert.equal(answer.status, status, `${method} ${path} ${JSON.stringify(answer.body)?.slice(0, 200)}`); return answer; };
    for (const path of ['/designations/202', '/designations/202/edit', '/appreciations/201', '/appreciations/201/edit', '/training/201', '/recruitment/applicants/201']) await send('GET', path);
    const title = { name: 'x', level: 'mid' };
    for (const [method, path, body] of [['PUT', '/designations/202', title], ['DELETE', '/designations/202'], ['PUT', '/award-types/201', { name: 'x', type: 'gift' }], ['DELETE', '/award-types/202'], ['PUT', '/leave-types/102', {}], ['PUT', '/insurance-plans/101', {}], ['DELETE', '/insurance-plans/201'], ['PUT', '/payroll-schema/201', {}], ['DELETE', '/payroll-schema/201'], ['POST', '/payroll-schema/201/set-default'],
      ['PUT', '/penalties/types/201', {}], ['DELETE', '/penalties/types/201'], ['DELETE', '/penalties/202'], ['PUT', '/training/201', {}], ['DELETE', '/training/202'], ['POST', '/training/201/nominations', { user_ids: [123] }], ['POST', '/training/nominations/202/approve'], ['POST', '/training/nominations/202/reject', {}], ['DELETE', '/training/nominations/202'], ['PUT', '/recruitment/openings/201', {}], ['PUT', '/recruitment/applicants/201/status', {}]]) await send(method, path, body);
    const props = async (path) => (await send('GET', path, undefined, 200)).body.props;
    const overview = await props(''); assert.equal(overview.recent_activities.length, 0); assert.equal(overview.permission_stats.pending, 0); assert.ok(overview.top_performers.every((row) => row.user_id === 10));
    for (const report of ['employees', 'attendance', 'leaves', 'permissions', 'short_leaves', 'overtime', 'salaries', 'salary_cost', 'advances', 'adjustments', 'awards', 'penalties', 'training']) assert.ok((await props(`/reports?report=${report}`)).rows.data.every((row) => !/^EMP-/.test(row.code ?? '') && !row.center), report);
    assert.equal((await props('/appreciations')).appreciations.total, 0); assert.equal((await props('/training')).courses.total, 1);
  });
});
