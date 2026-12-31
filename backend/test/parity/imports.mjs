// Excel and CSV files read into the system: the same file sent to both, then the rows both wrote.
import { test } from 'node:test';
import { utils, write } from 'xlsx';
import { both, NOTIFICATIONS, part, sameRows, visits } from './steps.mjs';

const { enter, view, step } = visits({ hidden: [/^\.body\.props\.entries\.data\./], other: [/^\.cache: "max-age=0, must-revalidate, no-cache, no-store, private" <> "no-cache, private"/, /^\.cache: "no-cache, private" <> "public"/, /^\.cache: "[^"]*" <> undefined$/] });
/** An Excel file with these pages, as Excel itself would keep the cells. */
const book = (pages, bookType = 'xlsx') => { const file = utils.book_new(); for (const [name, rows] of Object.entries(pages)) utils.book_append_sheet(file, utils.aoa_to_sheet(rows), name); return write(file, { type: 'buffer', bookType }); };
const csv = (rows) => `\ufeff${rows.map((row) => row.map((cell) => (/[",\n]/.test(String(cell ?? '')) ? `"${String(cell).replaceAll('"', '""')}"` : cell ?? '')).join(',')).join('\n')}\n`;
const times = (n, make) => Array.from({ length: n }, (_, i) => make(i));
const TABLES = ['journal_entries', 'journal_entry_lines', 'expenses', 'budgets', 'bank_statement_lines'];
/** One file after the other to the same screen. `files`: [the rows after the first line, its kind or its bytes, its name]. */
async function send(t, who, path, head, files, { look, referer = look, body = {} } = {}) {
  for (const [name, rows, kind = 'xlsx'] of files) {
    // A row that was undone still takes its number.
    both(TABLES.map((table) => `select setval('${table}_id_seq', (select coalesce(max(id), 1) from ${table}))`).join(';'));
    const bytes = Buffer.isBuffer(rows) || typeof rows === 'string' ? rows : kind === 'csv' ? csv([head, ...rows]) : book({ Sheet1: [head, ...rows] }, kind);
    await step(t, who, 'POST', path, body, { files: { file: [`${name}.${kind}`, bytes] }, look, referer });
  }
}
/** Files that no sheet screen takes. */
const BROKEN = [['ليس ملف', 'PK\x03\x04 broken', 'xlsx'], ['صورة', '%PDF-1.4\n', 'xlsx'], ['نص', 'just words\n', 'txt'], ['فارغ', [], 'xlsx'], ['صفوف فاضية', [['', '  ', ''], []], 'xlsx']];
const bad = (width) => [...BROKEN, ['كتير', times(501, (i) => times(width, () => i)), 'csv'], ['أعمدة غلط', csv([['x', 'y'], [1, 2]]), 'csv']];
test('sign in', async () => { await enter('super', 'blindpm', 'finboss', 'finblind', 'finbranch', 'finview', 'crmboss'); });

const ENTRY = ['رقم القيد', 'التاريخ', 'البيان', 'رقم الحساب', 'مدين', 'دائن', 'مركز التكلفة', 'بيان السطر'];
const EXPENSE = ['التاريخ', 'البيان', 'الفئة', 'المبلغ', 'طريقة الدفع', 'رقم الحساب', 'المشروع', 'مركز التكلفة', 'المورد', 'رقم الإيصال', 'ملاحظات'];
const BUDGET = ['النوع', 'السنة', 'الربع', 'المشروع', 'رقم الحساب', 'المبلغ', 'سبب الانحراف'];
const [ENTRIES, EXPENSES, BUDGETS] = ['/finance/journal-entries', '/finance/expenses', '/finance/budgets'];

part('templates', async (t) => { for (const path of [ENTRIES, EXPENSES, BUDGETS]) for (const who of ['super', 'finboss', 'finblind', 'finview', 'crmboss']) await view(t, who, `${path}/import/template`, 'html'); });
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
sameRows({
  entries: "select id,entry_number,entry_date,description,narration,status,entry_type,branch_id,fiscal_period_id,created_by,total_debit,total_credit,tenant_id from journal_entries order by id", lines: 'select journal_entry_id,account_id,description,debit_amount,credit_amount,cost_center_id,branch_id,line_order from journal_entry_lines order by journal_entry_id,line_order',
  expenses: 'select id,expense_number,category,description,amount,currency,status,expense_date,receipt_number,notes,created_by,account_id,project_id,cost_center_id,supplier_id,payment_method,fiscal_period_id,tenant_id from expenses order by id',
  budgets: 'select id,type,year,quarter,project_id,account_id,amount,status,variance_reason,tenant_id from budgets order by id', bank: 'select reconciliation_id,line_date,description,reference,amount,journal_entry_line_id from bank_statement_lines order by id',
  audit: "select model_type,model_id,action,description,new_values::jsonb-'updated_at'-'created_at' from audit_logs where model_type<>'web_request' and not (model_type like '%JournalEntry' and action='updated') order by id", notifications: NOTIFICATIONS,
});
