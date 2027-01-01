// Excel and CSV files read into the system: the same file sent to both, then the rows both wrote.
import { test } from 'node:test';
import { bad, book, BROKEN, sender, times } from './files.mjs';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

const { enter, view, step } = visits({ hidden: [/^\.body\.props\.entries\.data\./], other: [/^\.cache: "max-age=0, must-revalidate, no-cache, no-store, private" <> "no-cache, private"/, /^\.cache: "no-cache, private" <> "public"/, /^\.cache: "[^"]*" <> undefined$/] });
const TABLES = ['chart_of_accounts', 'account_analyses', 'journal_entries', 'journal_entry_lines', 'expenses', 'budgets', 'bank_statement_lines'];
const send = sender(step, TABLES);
test('sign in', async () => { await enter('super', 'blindpm', 'finboss', 'finblind', 'finbranch', 'finview', 'crmboss'); });

const ENTRY = ['رقم القيد', 'التاريخ', 'البيان', 'رقم الحساب', 'مدين', 'دائن', 'مركز التكلفة', 'بيان السطر'];
const EXPENSE = ['التاريخ', 'البيان', 'الفئة', 'المبلغ', 'طريقة الدفع', 'رقم الحساب', 'المشروع', 'مركز التكلفة', 'المورد', 'رقم الإيصال', 'ملاحظات'];
const BUDGET = ['النوع', 'السنة', 'الربع', 'المشروع', 'رقم الحساب', 'المبلغ', 'سبب الانحراف'];
const [ENTRIES, EXPENSES, BUDGETS, ACCOUNTS] = ['/finance/journal-entries', '/finance/expenses', '/finance/budgets', '/finance/chart-of-accounts'];

part('templates', async (t) => { for (const path of [ENTRIES, EXPENSES, BUDGETS, ACCOUNTS]) for (const who of ['super', 'finboss', 'finblind', 'finview', 'crmboss']) await view(t, who, `${path}/import/template`, 'html'); });
part('entries', async (t) => {
  const pair = (n, day, words, amount, { debit = '5200', credit = 1101, center = '', line = '' } = {}) => [[n, day, words, debit, amount, '', center, line], [n, '', words, credit, '', amount, '', '']];
  await send(t, 'super', `${ENTRIES}/import`, ENTRY, [
    ...bad(8), ['سليم', [...pair(1, '2026-12-20', 'إيجار', 1000), ...pair('ب', '21/12/2026', 'رواتب', '1,250.50', { debit: 5100, center: 'CC-101', line: 'سطر' }), ...pair(3, 46378, 12, 33.335)]],
    ['سليم', [...pair(1, '2026-12-22', 'من ملف نصي', '2,000.25', { center: 'مركز أ' })], 'csv'], ['قديم', pair(1, '2026-12-23', 'ملف قديم', 5), 'xls'],
    ['أخطاء', [['', '2026-12-20', 'بلا رقم', 5200, 1, '', '', ''], ...pair(2, '2026-12-20', 'غير متوازن', 5).map((row, i) => (i ? [...row.slice(0, 5), 7, '', ''] : row)), [3, '2026-12-20', 'سطر واحد', 5200, 5, '', '', ''], ...pair(4, '2026-01-20', 'فترة مقفولة', 5), ...pair(5, '2026-12-20', '', 5),
      ...pair(6, '2026-12-20', 'حساب عام', 5, { debit: 1500 }), ...pair(7, '2026-12-20', 'حساب غريب', 5, { debit: 77 }), ...pair(8, '2026-12-20', 'مركز موقوف', 5, { center: 'CC-102' }), ...pair(9, 'غلط', 'تاريخ', 5), ...pair(10, '2026-12-20', 'الاتنين', 5).map((row) => [...row.slice(0, 4), 5, 5, '', '']), ...pair(11, '', 'بلا تاريخ', 5),
      ...pair(12, '2026-12-20', 'سالب', -5), ...pair(13, '2026-12-20', 'نص', 'كلام')]],
    ['تاريخين', [...pair(1, '2026-12-20', 'x', 5).map((row, i) => (i ? [row[0], '2026-12-21', ...row.slice(2)] : row))]], ['كتير غلط', times(30, (i) => [i + 1, '2026-12-20', 'x', 999, 1, '', '', ''])], ['نص سليم', [...pair(1, '2026-12-20', 'سليم', 5), ...pair(2, '2026-12-20', 'غلط', 5, { debit: 77 })]],
    ['ضريبة', [...pair(1, '2027-01-01', '=1+1', 5), [1, '', '', 5100, 0, '', '', ''], ['', '', '', '', '', '', '', '']]],
  ], { look: ENTRIES });
  for (const who of ['finboss', 'finblind', 'finbranch', 'finview', 'crmboss']) await send(t, who, `${ENTRIES}/import`, ENTRY, [['عادي', pair(1, '2026-12-20', `من ${who}`, 7)], ['فرع تاني', pair(1, '2026-12-20', 'فرع تاني', 7, { center: 'CC-302' })], ['بنك فرع تاني', pair(1, '2026-12-20', 'بنك', 7, { credit: 1103 })], ['فرعي', pair(1, '2026-12-20', 'فرعي', 7, { center: 'CC-301' })]], { look: '/roles' });
});
part('expenses', async (t) => {
  const row = (over = {}) => { const { day = '2026-12-20', words = 'كهرباء', kind = 'مصروفات إدارية', amount = 1500, method = 'نقدي', account = '', project = '', center = '', supplier = '', receipt = '', notes = '' } = over; return [day, words, kind, amount, method, account, project, center, supplier, receipt, notes]; };
  await send(t, 'super', `${EXPENSES}/import`, EXPENSE, [
    ...bad(11), ['سليم', [row(), row({ day: 46377, amount: '1,200.75', method: 'cash', account: 5200, project: 'P-201', center: 'CC-201', supplier: 'مورد أسمنت', receipt: 12, notes: 'ملاحظة' }), row({ day: '5/12/2026', kind: '', project: 'مشروع مكتمل', method: 'instapay' }), row({ kind: 'travel', method: '' }), row({ words: "'=1", kind: 'فئة جديدة' })]],
    ['سليم', [row({ amount: '3,000' }), row({ amount: '"5"' })], 'csv'],
    ['أخطاء', [row({ words: '' }), row({ amount: '' }), row({ amount: 0 }), row({ amount: 'كلام' }), row({ method: 'كاش' }), row({ day: '' }), row({ day: '31/31/2026' }), row({ account: 1500 }), row({ account: 'x' }), row({ project: 'P-302' }), row({ project: 'P-303' }), row({ center: 'CC-303' }), row({ supplier: 'Foreign supplier' }), row({ supplier: 'مورد محذوف' }), row({ words: 5 }), row({ kind: 7 }), row({ receipt: 'x'.repeat(300) })]],
    ['نص سليم', [row(), row({ amount: -1 })]],
  ], { look: EXPENSES });
  for (const who of ['finboss', 'finblind', 'finbranch', 'finview', 'crmboss', 'blindpm']) await send(t, who, `${EXPENSES}/import`, EXPENSE, [['عادي', [row({ words: `من ${who}` })]], ['فرع تاني', [row({ project: 'P-202' })]], ['فرعي', [row({ project: 'P-201', center: 'CC-301' })]]], { look: '/roles' });
});
part('budgets', async (t) => {
  await send(t, 'super', `${BUDGETS}/import`, BUDGET, [
    ...bad(7), ['سليم', [['المرتبات', 2027, '', '', '', 100000, ''], ['salaries', 2027, 2, '', '', '50,000.5', 'سبب'], ['project', 2027, '', 'P-201', '', 9000, ''], ['expense', 2027, 1, '', 5200, 9000, 7], ['expense', '2027', '', 'P-201', 5210, 10, ''], ['stores', 2028, '', 'P-202', 5210, 10, '']]],
    ['مكرر', [['salaries', 2027, 2, '', '', 5, '']]], ['مكرر في الملف', [['salaries', 2029, '', '', '', 5, ''], ['salaries', 2029, '', '', '', 5, '']]],
    ['أخطاء', [['نوع', 2027, '', '', '', 5, ''], ['', 2027, '', '', '', 5, ''], ['salaries', 1999, '', '', '', 5, ''], ['salaries', '', '', '', '', 5, ''], ['salaries', 2030, 5, '', '', 5, ''], ['project', 2030, '', '', '', 5, ''], ['expense', 2030, '', '', '', 5, ''], ['expense', 2030, '', '', 4100, 5, ''], ['project', 2030, '', 'x', '', 5, ''], ['salaries', 2030, '', '', '', '', ''], ['salaries', 2030, '', '', '', -5, ''], ['salaries', 2030.5, '', '', '', 5, '']]],
  ], { look: `${BUDGETS}?year=2027` });
  for (const who of ['finboss', 'finblind', 'finbranch', 'finview', 'crmboss', 'blindpm']) await send(t, who, `${BUDGETS}/import`, BUDGET, [['عادي', [['training', 2031 + who.length, '', '', '', 5, '']]], ['فرع تاني', [['project', 2027, 3, 'P-202', '', 5, '']]]], { look: '/roles' });
});
part('bank', async (t) => {
  const HEAD = ['التاريخ', 'البيان', 'المرجع', 'إيداع', 'سحب']; const at = (id) => `/finance/reconciliations/${id}/lines/import`; const look = '/finance/reconciliations/301';
  const files = [['سليم', [['2026-12-20', 'إيداع', 'R1', '1,000.50', ''], [46377, 'سحب', 5, '', 20], ['21/12/2026', 'x'.repeat(600), 'y'.repeat(150), 5, 3], ['2026-12-20', '', '', 7]]], ['أعمدة زيادة', [['2026-12-20', 'a', 'b', 1, '', 'زيادة']], 'csv'],
    ['أخطاء', [['', 'a', 'b', 1, ''], ['x', 'a', 'b', 1, ''], ['2026-12-20', 'a', 'b', '', ''], ['2026-12-20', 'a', 'b', 5, 5], ['2026-12-20', 'a', 'b', -5, ''], ['2026-12-20', 'a', 'b', 'كلام', ''], ['2026-12-20', 'a', 'b', '', 'كلام']]]];
  await send(t, 'super', at(301), HEAD, [...BROKEN, ['كتير', times(501, (i) => times(5, () => i)), 'csv'], ...files], { look });
  for (const id of [311, 312, 999]) await send(t, 'super', at(id), HEAD, [files[0], BROKEN[0]], { look, referer: id === 999 ? look : `/finance/reconciliations/${id}` });
  for (const who of ['finboss', 'finblind', 'finbranch', 'finview', 'crmboss']) await send(t, who, at(301), HEAD, [files[0]], { look: '/roles' });
  await step(t, 'super', 'POST', at(301), {}, { look });
});
part('accounts', async (t) => {
  // Laravel shows every company's accounts to every other.
  both('delete from journal_entries where id in (select journal_entry_id from journal_entry_lines where account_id in (select id from chart_of_accounts where tenant_id = 2)); delete from chart_of_accounts where tenant_id = 2');
  const HEAD = ['رقم الحساب', 'اسم الحساب *', 'رقم الحساب العام', 'النوع', 'الرصيد الافتتاحي', 'الفرع', 'مركز التكلفة', 'الحالة', 'نوع التحليل', 'نوع النشاط', 'اسم النشاط الآخر', 'يظهر في', 'يقبل التكاليف', 'الوصف']; const MORE = ['رقم الحساب', 'التحليل العام', 'التحليل الخاص'];
  const row = (over) => { const { code = '', name = '', parent = '', type = '', opening = '', branch = '', center = '', active = '', analysis = '', activity = '', other = '', shown = '', costs = '', words = '' } = over; return [code, name, parent, type, opening, branch, center, active, analysis, activity, other, shown, costs, words]; };
  const file = (rows, more) => book({ 'دليل': [HEAD, ...rows], ...(more && { 'التحليلات': [MORE, ...more] }) });
  const good = [[row({ name: 'سيارات نقل', parent: 1500, opening: 500 }), row({ code: 1650, name: 'أصول أخرى', type: 'الأصول', branch: 'Main القاهرة', center: 'إلزامي', active: 'نشط', analysis: 'خاص', activity: 'أخرى', other: 'نشاط', shown: 'قائمة التدفقات النقدية', costs: 'نعم', words: 'وصف' }), row({ name: 'تحت الجديد', parent: 1650 }), row({ code: 5200, name: 'إيجار مقرات', opening: 40, words: 'جديد' }), row({ code: 5100 }), row({ name: 'قرض بنك', type: 'الخصوم' })], [[5200, 'مكاتب', 'الدور الأول'], [5200, 'مكاتب', 'الدور  الثاني'], [1650, 'عام', '']]];
  const errors = [row({ name: 'بلا نوع' }), row({ code: 1660, type: 'الأصول' }), row({ code: 1661, name: 'x', type: 'نوع' }), row({ code: 1662, name: 'x', parent: 8888 }), row({ code: 1663, name: 'x', type: 'الأصول', branch: 'مدينة' }), row({ code: 1664, name: 'x', type: 'الأصول', shown: 'قائمة الدخل' }), row({ code: 1665, name: 'x', type: 'الأصول', activity: 'أخرى' }), row({ code: 1666, name: 'x', type: 'الخصوم', parent: 1500 }),
    row({ code: 5200, name: 'a' }), row({ code: 5200, name: 'b' }), row({ code: 1500, parent: 1510 }), row({ code: 1500, type: 'الخصوم' }), row({ code: 5200.5, name: 'x'.repeat(300), opening: -1 }), row({ code: '1'.repeat(25), name: 'x', opening: 'كلام' }), row({ code: 1667, name: 'x', type: 'الأصول', active: 'ربما' }), row({ code: 1668, name: 'x', type: 'الأصول', costs: 'ربما' }), row({ code: 1101, active: 'غير نشط' })];
  for (const confirm of [0, 1]) await send(t, 'super', `${ACCOUNTS}/import`, HEAD, [
    ...BROKEN.filter(([name]) => !['ليس ملف', 'نص'].includes(name)), ['أعمدة غلط', book({ a: [['x'], ['y']] })], ['سليم', file(...good)], ['مرة تانية', file(...good)], ['أخطاء', file(errors, [[7777, 'x', ''], [5200, '', 'x'], [5200, 'x'.repeat(151), '']])], ['تحليلات بس', book({ a: [MORE, [5100, 'سواقين', '']] })],
    ['كتير', book({ a: [HEAD, ...times(1001, (i) => row({ name: `ح${i}`, type: 'الأصول' }))] })], ['تعطيل', file([row({ code: 5210, active: 'غير نشط' }), row({ code: 5900, name: 'تدريب', type: 'المصروفات', branch: 'Alex' })])],
  ], { look: `${ACCOUNTS}`, body: { confirm } });
  await send(t, 'super', `${ACCOUNTS}/import`, HEAD, [['تأكيد غلط', file(...good)]], { look: ACCOUNTS, body: { confirm: 'x' } });
  for (const who of ['finboss', 'finblind', 'finbranch', 'finview', 'crmboss']) for (const confirm of [0, 1]) await send(t, who, `${ACCOUNTS}/import`, HEAD, [['عادي', file([row({ name: `حساب ${who}`, type: 'المصروفات', branch: 'Main القاهرة' })], [[5100, `تحليل ${who}`, '']])], ['تعديل', file([row({ code: 5210, name: `إيجار ${who}` })])], ['بنك فرع تاني', file([row({ code: 1103, name: `بنك ${who}` })])], ['فرع تاني', file([row({ name: `فرع ${who}`, type: 'الأصول', branch: 'Alex' })])]], { look: '/roles', body: { confirm } });
});
sameRows({
  accounts: 'select id,account_code,account_name,account_type,parent_account_id,level,branch_id,opening_balance,current_balance,is_active,normal_balance,activity_type,activity_type_other,cost_center_policy,analysis_type,statement_impact,accepts_costs,description from chart_of_accounts order by id', analyses: 'select id,account_id,parent_id,name,tenant_id from account_analyses order by id',
  banks: 'select id,balance from bank_accounts order by id',
  entries: "select id,entry_number,entry_date,description,narration,status,entry_type,branch_id,fiscal_period_id,created_by,total_debit,total_credit,tenant_id from journal_entries order by id", lines: 'select journal_entry_id,account_id,description,debit_amount,credit_amount,cost_center_id,branch_id,line_order from journal_entry_lines order by journal_entry_id,line_order',
  expenses: 'select id,expense_number,category,description,amount,currency,status,expense_date,receipt_number,notes,created_by,account_id,project_id,cost_center_id,supplier_id,payment_method,fiscal_period_id,tenant_id from expenses order by id',
  budgets: 'select id,type,year,quarter,project_id,account_id,amount,status,variance_reason,tenant_id from budgets order by id', bank: 'select reconciliation_id,line_date,description,reference,amount,journal_entry_line_id from bank_statement_lines order by id',
  audit: "select model_type,model_id,action,description,new_values::jsonb-'updated_at'-'created_at' from audit_logs where model_type<>'web_request' and not (model_type like '%JournalEntry' and action='updated') order by id", notifications: NOTIFICATIONS,
});
