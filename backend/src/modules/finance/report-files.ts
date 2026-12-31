import { Html, html } from '../../common/html';
import type { Sheet } from '../../common/sheets';
import type { Books } from './books';
import type { MoneyReports } from './money-reports';

/** The reports as files: their sheets in Excel (app/Exports) and their pages in PDF (reports/finance-report-pdf). */
type Of<T extends (...values: never[]) => Promise<unknown>> = NonNullable<Awaited<ReturnType<T>>>;
export interface Reports {
  'trial-balance': Of<Books['trialBalance']>; 'general-ledger': Of<Books['generalLedger']>; 'balance-sheet': Of<Books['balanceSheet']>; 'income-statement': Of<Books['incomeStatement']>; 'cash-flow': Of<Books['cashFlow']>;
  'client-statement': Of<MoneyReports['clientStatement']>; 'expense-report': Of<MoneyReports['expenseReport']>; 'project-profitability': Extract<Of<MoneyReports['profitability']>, { total_salaries: number }>; 'accounts-receivable': Of<MoneyReports['receivable']>; 'accounts-payable': Of<MoneyReports['payable']>;
}
export type ReportType = keyof Reports;
export interface Kind<T> { title: string; file?: string; empty: (data: T) => boolean; sheet?: (data: T) => Omit<Sheet, 'header'>; page: (data: T) => Html }

const none = (...amounts: number[]) => amounts.every((amount) => Math.abs(amount) < 0.01);
export const money = (amount: number | null | undefined) => (amount ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const egp = (amount: number | null | undefined) => `${money(amount)} ج.م`;
const some = (amount: number) => (amount > 0 ? money(amount) : '—');
const sign = (amount: number) => (amount >= 0 ? 'positive' : 'negative');

// Parts of a page
type Line = [label: string, value: string | number, mark?: string];
/** A day in Arabic words would be read backwards unless it is kept apart. */
const head = (title: string, ...about: (string | null)[]) => html`<h1>${title}</h1>${about.map((line) => line && html`<p class="period">${line.replace(/\d{4}-\d\d-\d\d/g, '\u2066$&\u2069')}</p>`)}`;
const span = (data: { start_date?: string | null; end_date?: string | null }) => (data.start_date ? `من ${data.start_date} إلى ${data.end_date ?? ''}` : null);
const lines = (rows: Line[]) => html`<table class="lines">${rows.map(([label, value, mark = '']) => html`<tr class="${mark.includes('total') ? 'total-row' : ''}"><td>${label}</td><td class="amount ${mark.replace('total', '')}">${value}</td></tr>`)}</table>`;
const grid = (columns: string[], rows: (string | number | null)[][], dense = false) => html`<table class="${dense ? 'dense' : ''}"><thead><tr>${columns.map((column) => html`<th>${column}</th>`)}</tr></thead><tbody>${rows.map((row) => html`<tr>${row.map((value) => html`<td class="${/^-?[\d,]+\.\d\d/.test(String(value)) ? 'amount' : ''}">${value}</td>`)}</tr>`)}</tbody></table>`;
const section = (title: string, body: Html) => html`<p class="section-title">${title}</p>${body}`;
const last = (rows: Line[], note: string | null = null) => html`<div class="final-section">${lines(rows)}${note && html`<p class="period">${note}</p>`}</div>`;
export const STYLE = `h1 { text-align: right; margin-bottom: 6px; } .period { font-size: .78rem; color: var(--muted); margin: 0 0 12px; } .section-title { font-weight: 700; color: var(--brand); margin: 18px 0 8px; padding: 6px 10px; background: #e8f0fe; border-inline-start: 3px solid var(--brand); }
table { margin-bottom: 14px; font-size: .78rem; } .lines td:last-child { width: 32%; } td.amount { direction: ltr; unicode-bidi: isolate; white-space: nowrap; } .total-row td { font-weight: 700; border-top: 2px solid var(--brand); } td.positive { color: #047857; } td.negative { color: #b91c1c; }
.dense th, .dense td { padding: 4px; font-size: .58rem; } .final-section { border-top: 3px solid var(--brand); margin-top: 18px; padding-top: 14px; }`;

const MOVES: Record<string, string> = { invoice: 'فاتورة', payment: 'مدفوعة', service: 'رسوم خدمة', credit_note: 'إشعار ائتمان' };
const move = (type: string) => MOVES[type] ?? type;
const AGES: Record<string, [label: string, column: string]> = { not_due: ['لم يحل موعده', '-'], current: ['0-30 يوم', '0-30'], '31_60': ['31-60 يوم', '31-60'], '61_90': ['61-90 يوم', '61-90'], over_90: ['أكثر من 90 يوم', '90+'] };
interface Debt { invoice_number: string | null; client_name?: string; vendor_name?: string; due_date: string; total: number; paid: number; remaining: number; age_category: string }
const debts = (title: string, party: string, name: (row: Debt) => string): Kind<{ date: string; invoices: Debt[]; totals: Record<string, number>; grand_total: number }> => ({
  title, empty: (data) => !data.invoices.length && none(data.grand_total),
  page: (data) => html`${head(title, `تاريخ ${data.date}`)}${grid(['رقم الفاتورة', party, 'تاريخ الاستحقاق', 'المبلغ', 'المدفوع', 'المتبقي', 'التصنيف'], data.invoices.map((row) => [row.invoice_number, name(row), row.due_date, money(row.total), money(row.paid), money(row.remaining), AGES[row.age_category]![1]]))}
${lines([...Object.entries(data.totals).map(([age, total]): Line => [AGES[age]![0], egp(total), 'total']), ['الإجمالي', egp(data.grand_total), 'total']])}`,
});
const named = (row: { account_code: string; account_name: string }, amount: number) => [row.account_code, row.account_name, amount];

export const REPORTS: { [T in ReportType]: Kind<Reports[T]> } = {
  'trial-balance': {
    title: 'ميزان المراجعة', file: 'trial_balance', empty: (data) => !data.accounts.length,
    sheet: (data) => ({ title: 'ميزان المراجعة', columns: ['كود الحساب', 'اسم الحساب', 'نوع الحساب', 'الرصيد الافتتاحي', 'مدين', 'دائن', 'الرصيد'], rows: [...data.accounts.map((row) => [row.account_code, row.account_name, row.account_type, row.opening_balance, row.debit_balance, row.credit_balance, row.net_balance]), ['', '', 'الإجمالي', '', data.total_debit, data.total_credit, '']] }),
    page: (data) => html`${head('ميزان المراجعة', span(data))}${grid(['الكود', 'الحساب', 'الرصيد الافتتاحي', 'مدين', 'دائن', 'الرصيد'], data.accounts.map((row) => [row.account_code, row.account_name, money(row.opening_balance), money(row.debit_balance), money(row.credit_balance), money(row.net_balance)]))}
${lines([['إجمالي المدين', egp(data.total_debit), 'total'], ['إجمالي الدائن', egp(data.total_credit), 'total']])}<p class="period">${data.is_balanced ? 'الميزان متوازن' : 'الميزان غير متوازن'}</p>`,
  },
  'general-ledger': {
    title: 'دفتر الأستاذ العام', file: 'general_ledger', empty: (data) => !data.entries.length && none(data.opening_balance, data.closing_balance),
    sheet: (data) => ({
      title: 'دفتر الأستاذ العام', columns: ['التاريخ', 'رقم القيد', 'البيان', 'مدين', 'دائن', 'الرصيد'],
      rows: [...(data.analysis_label ? [['', '', `التحليل: ${data.analysis_label}`]] : []), ['', '', 'الرصيد الافتتاحي', '', '', data.opening_balance], ...data.entries.map((row) => [row.date, row.entry_number, row.description, row.debit, row.credit, row.balance]), ['', '', 'الإجمالي', data.total_debit, data.total_credit, data.closing_balance]],
    }),
    page: (data) => html`${head('دفتر الأستاذ العام', `الحساب: ${data.account.account_code} - ${data.account.account_name}`, data.analysis_label && `التحليل: ${data.analysis_label}`, span(data))}${lines([['الرصيد الافتتاحي', egp(data.opening_balance)]])}
${section('الحركات', grid(['التاريخ', 'رقم القيد', 'البيان', 'مدين', 'دائن', 'الرصيد'], data.entries.map((row) => [row.date, row.entry_number, row.description, some(row.debit), some(row.credit), egp(row.balance)])))}
${lines([['إجمالي المدين', egp(data.total_debit), 'total'], ['إجمالي الدائن', egp(data.total_credit), 'total']])}${last([['الرصيد الختامي', egp(data.closing_balance), 'total']])}`,
  },
  'balance-sheet': {
    title: 'الميزانية العمومية', file: 'balance_sheet', empty: (data) => none(data.assets.total, data.liabilities.total, data.equity.total),
    sheet: ({ assets, liabilities, equity, ...data }) => {
      const rows = (list: Reports['balance-sheet']['assets']['current']) => list.map((row) => named(row, row.net_balance));
      return { title: 'الميزانية العمومية', columns: null, rows: [
        ['الأصول'], ...rows(assets.current), ...rows(assets.fixed), ['', 'إجمالي الأصول', assets.total], ['الخصوم'], ...rows(liabilities.current), ['', 'إجمالي الخصوم', liabilities.total],
        ['حقوق الملكية'], ...rows(equity.accounts), ['', 'أرباح محتجزة', equity.retained_earnings], ['', 'إجمالي حقوق الملكية', equity.total], ['', 'إجمالي الخصوم وحقوق الملكية', data.total_liabilities_equity],
      ] };
    },
    page: ({ assets, liabilities, equity, ...data }) => {
      const rows = (list: Reports['balance-sheet']['assets']['current']) => list.map((row): Line => [row.account_name, egp(row.net_balance)]);
      return html`${head('الميزانية العمومية', `في ${data.date}`)}${section('الأصول المتداولة', lines(rows(assets.current)))}${section('الأصول الثابتة', lines([...rows(assets.fixed), ['إجمالي الأصول', egp(assets.total), 'total']]))}
${section('الخصوم', lines([...rows(liabilities.current), ['إجمالي الخصوم', egp(liabilities.total), 'total']]))}${section('حقوق الملكية', lines([...rows(equity.accounts), ['الأرباح المحتجزة', egp(equity.retained_earnings)], ['إجمالي حقوق الملكية', egp(equity.total), 'total']]))}
${last([['إجمالي الخصوم وحقوق الملكية', egp(data.total_liabilities_equity), 'total']], data.is_balanced ? 'الميزانية متوازنة' : 'الميزانية غير متوازنة')}`;
    },
  },
  'income-statement': {
    title: 'قائمة الدخل', file: 'income_statement', empty: (data) => !data.revenue.items.length && !data.expenses.items.length,
    sheet: (data) => ({
      title: 'قائمة الدخل', columns: ['كود الحساب', 'البيان', 'المبلغ'],
      rows: [['الإيرادات'], ...data.revenue.items.map((row) => named(row, row.amount)), ['', 'إجمالي الإيرادات', data.revenue.total], [], ['المصروفات'], ...data.expenses.items.map((row) => named(row, row.amount)), ['', 'إجمالي المصروفات', data.expenses.total], [], ['', 'صافي الدخل', data.net_income]],
    }),
    page: (data) => html`${head('قائمة الدخل', span(data))}${([['الإيرادات', data.revenue], ['المصروفات', data.expenses]] as const).map(([title, { items, total }]) => section(title, lines([...items.map((row): Line => [row.account_name, egp(row.amount)]), [`إجمالي ${title}`, egp(total), 'total']])))}
${last([['صافي الدخل', egp(data.net_income), `total ${sign(data.net_income)}`]])}`,
  },
  'cash-flow': {
    title: 'قائمة التدفقات النقدية', file: 'cash_flow',
    empty: (data) => none(data.net_change, data.opening_balance, data.closing_balance, data.operating_activities.net, data.investing_activities.net, data.financing_activities.net),
    sheet: ({ operating_activities: work, investing_activities: invested, financing_activities: financed, ...data }) => ({ title: 'التدفق النقدي', columns: null, rows: [
      ['قائمة التدفقات النقدية'], [span(data)], [], ['الرصيد الافتتاحي', '', data.opening_balance], [], ['أنشطة التشغيل'], ['صافي الدخل', '', work.net_income], ['صافي التدفقات التشغيلية', '', work.net], [],
      ['أنشطة الاستثمار'], ['المشتريات', '', invested.purchases], ['المبيعات', '', invested.sales], ['صافي التدفقات الاستثمارية', '', invested.net], [],
      ['أنشطة التمويل'], ['القروض', '', financed.loans], ['السداد', '', financed.repayments], ['حقوق الملكية', '', financed.equity], ['صافي التدفقات التمويلية', '', financed.net], [],
      ['صافي الأنشطة الأخرى', '', data.other_activities.net], ['صافي التغير في النقدية', '', data.net_change], ['الرصيد الختامي', '', data.closing_balance],
    ] }),
    page: ({ operating_activities: work, investing_activities: invested, financing_activities: financed, ...data }) => html`${head('قائمة التدفقات النقدية', span(data))}${lines([['الرصيد الافتتاحي', egp(data.opening_balance)]])}
${section('أنشطة التشغيل', lines([['صافي الدخل', egp(work.net_income)], ['صافي التدفقات التشغيلية', egp(work.net), `total ${sign(work.net)}`]]))}
${section('أنشطة الاستثمار', lines([['المشتريات', egp(-invested.purchases), 'negative'], ['المبيعات', egp(invested.sales), 'positive'], ['صافي التدفقات الاستثمارية', egp(invested.net), `total ${sign(invested.net)}`]]))}
${section('أنشطة التمويل', lines([['القروض', egp(financed.loans), 'positive'], ['السداد', egp(-financed.repayments), 'negative'], ['حقوق الملكية', egp(financed.equity)], ['صافي التدفقات التمويلية', egp(financed.net), `total ${sign(financed.net)}`]]))}
${last([...(data.other_activities.net ? [['صافي الأنشطة الأخرى', egp(data.other_activities.net)] as Line] : []), ['صافي التغير في النقدية', egp(data.net_change), sign(data.net_change)], ['الرصيد النهائي', egp(data.closing_balance), 'total']])}`,
  },
  'client-statement': {
    title: 'كشف حساب العميل', file: 'client_statement', empty: (data) => !data.transactions.length && none(data.total_debit, data.total_credit, data.opening_balance),
    sheet: (data) => ({ title: 'كشف الحساب', columns: null, rows: [
      [`كشف حساب العميل${data.client.name ? ` — ${data.client.name}` : ''}${data.client.company ? ` (${data.client.company})` : ''}`], [span(data)], ['الرصيد الافتتاحي', '', '', '', '', '', data.opening_balance], [], ['التاريخ', 'النوع', 'المرجع', 'البيان', 'مدين', 'دائن', 'الرصيد'],
      ...data.transactions.map((row) => [row.date, move(row.type), row.reference, row.description, row.debit, row.credit, row.balance]), [],
      ['إجمالي المدين', '', '', '', data.total_debit], ['إجمالي الدائن', '', '', '', '', data.total_credit], ['الرصيد الختامي', '', '', '', '', '', data.closing_balance],
    ] }),
    page: (data) => html`${head('كشف حساب العميل', span(data), [data.client.name, data.client.company].filter(Boolean).join(' — '), [data.client.email, data.client.phone].filter(Boolean).join(' · '))}${lines([['الرصيد الافتتاحي', egp(data.opening_balance), 'total']])}
${section('حركات الفترة', grid(['التاريخ', 'النوع', 'المرجع', 'البيان', 'مدين', 'دائن', 'الرصيد'], data.transactions.map((row) => [row.date, move(row.type), row.reference, row.description, some(row.debit), some(row.credit), egp(row.balance)])))}
${lines([['إجمالي المدين', egp(data.total_debit), 'total'], ['إجمالي الدائن', egp(data.total_credit), 'total']])}${last([['الرصيد النهائي', egp(data.closing_balance), 'total']])}`,
  },
  'expense-report': {
    title: 'تقرير المصروفات', empty: (data) => !data.total_count && none(data.total_expenses ?? 0),
    page: (data) => {
      const by = (title: string, column: string, rows: (string | null)[], group: { count: number; total: number }[]) => (group.length ? section(title, grid([column, 'العدد', 'المبلغ'], group.map((row, i) => [rows[i]!, row.count, egp(row.total)]))) : null);
      return html`${head('تقرير المصروفات', span(data))}${lines([['إجمالي المصروفات', egp(data.total_expenses)], ['عدد السجلات', data.total_count ?? 0]])}${by('حسب الفئة', 'الفئة', data.by_category.map((row) => row.category), data.by_category)}
${by('حسب طريقة الدفع', 'طريقة الدفع', data.by_payment_method.map((row) => row.label), data.by_payment_method)}${by('حسب المشروع', 'المشروع', data.by_project.map((row) => row.project_name), data.by_project)}${by('حسب القسم', 'القسم', data.by_department.map((row) => row.department_name), data.by_department)}`;
    },
  },
  'project-profitability': {
    title: 'ربحية المشاريع', empty: (data) => data.projects.every((row) => none(row.client_total, row.expenses, row.profit)),
    page: (data) => html`${head('ربحية المشاريع', span(data), data.methodology)}${lines([
      ['إجمالي التحصيل من العملاء (شامل الضريبة)', egp(data.total_client_invoiced)], ['منها ضريبة ورسوم على الفواتير', egp(data.total_tax_and_fees)], ['صافي الإيراد التشغيلي', egp(data.total_net_revenue)], ['إجمالي مصاريف المشاريع', egp(data.total_expenses)],
      ['منها مصروفات العهد', egp(data.total_custody_expenses)], ['منها المرتبات', egp(data.total_salaries)], ['منها مواد وتكاليف أخرى', egp(data.total_other_costs)], ['إجمالي الخصومات (مصاريف + رسوم/ضريبة)', egp(data.total_deductions)], ['صافي الربحية', egp(data.total_profit), `total ${sign(data.total_profit)}`],
    ])}${section('تفصيل المشاريع', grid(['المشروع', 'العميل', 'إجمالي التحصيل', 'مصاريف', 'رسوم/ضريبة', 'مصاريف+رسوم', 'صافي إيراد', 'ربحية', 'الهامش %', 'الموازنة', 'فعلي الموازنة'], data.projects.map((row) => [
      row.project_name, row.client_name ?? '—', money(row.client_total), money(row.expenses), money(row.tax_and_fees), money(row.deductions), money(row.net_revenue), money(row.profit), `${money(row.margin)}%`, row.budget_amount === null ? '—' : money(row.budget_amount), row.budget_actual === null ? '—' : money(row.budget_actual),
    ]), true))}`,
  },
  'accounts-receivable': debts('الذمم المدينة', 'العميل', (row) => row.client_name ?? ''),
  'accounts-payable': debts('الذمم الدائنة', 'المورد', (row) => row.vendor_name ?? ''),
};
