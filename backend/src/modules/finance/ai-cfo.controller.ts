import { Controller, Get, Post, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequireAnyPermission, RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { html } from '../../common/html';
import { float, round, sum } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Sql } from '../clients/client-scope';
import { asked } from '../inventory/lookups';
import { monthEnd, monthStart } from './days';
import { FinanceLists } from './lists';
import { money, STYLE } from './report-files';

const { sql, raw } = Prisma;
/** Laravel's copy of the page, for five minutes and for every company alike. NestJS counts afresh and never reads it. */
const LARAVEL_CACHE = 'ai_cfo_dashboard_data';
const SPIKE = 1.5;
const [MONTHS_BACK, MOST_FINDINGS, MOST_CATEGORIES, MOST_PEOPLE] = [6, 15, 8, 10];
const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
const SPENT = sql`t.status in ('paid', 'approved')`;
interface Finding { type: string; severity: 'critical' | 'warning' | 'info'; title: string; message: string; reference_type: string | null; reference_id: bigint | null }
const average = (values: number[]) => sum(values) / values.length;
const change = ([before, last]: number[]) => (before ? round(((last! - before) / before) * 100, 1) : 0);

/** App\Services\Finance\AICfoService: what the numbers say, by fixed rules. */
@Controller('finance/ai-cfo')
@Screen('signed-in')
@RequireAnyPermission('finance.dashboard.view', 'settings.ai_brain.view', 'finance.reports.view', 'finance.chart_of_accounts.view')
export class AiCfoController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly exports: Exports) {}
  private get scope() { return this.lists.scope; }
  private one = async <T>(query: Sql) => (await context().db.$queryRaw<T[]>(query))[0]!;

  /** Expenses that count, and paid invoices, in pounds. */
  private spent = async (where: Sql = sql`true`) => float((await this.one<{ total: unknown }>(sql`select sum(t.amount * t.exchange_rate) as total from expenses t where ${this.scope.rows('expenses', 't')} and ${SPENT} and ${where}`)).total);
  private earned = async (where: Sql = sql`true`) => float((await this.one<{ total: unknown }>(sql`select sum(t.total * t.exchange_rate) as total from invoices t where ${this.scope.rows('invoices', 't')} and t.status = 'paid' and ${where}`)).total);
  private between = (column: string, from: string, to: string) => sql`t.${raw(column)} between ${from}::date and ${to}::date`;
  /** What clients still owe on invoices in these states. */
  private async owed(...states: string[]) {
    const rows = await context().db.$queryRaw<{ rate: Prisma.Decimal; owed: Prisma.Decimal }[]>`select t.exchange_rate as rate, t.total - coalesce((select sum(n.amount) from credit_notes n where n.invoice_id = t.id and n.status = 'applied' and ${this.scope.rows('credit_notes', 'n')}), 0)
      - coalesce((select sum(p.amount) from payments p where p.invoice_id = t.id and ${this.scope.rows('payments', 'p')}), 0) as owed from invoices t where ${this.scope.rows('invoices', 't')} and t.status in (${Prisma.join(states)})`;
    return { count: rows.length, total: sum(rows.map((row) => round(Number(row.owed) * Number(row.rate)))) };
  }
  private cash = async () => float((await this.one<{ total: unknown }>(sql`select sum(t.balance) as total from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.status = 'active'`)).total);
  /** Expenses by one of their columns, in the order of its values. */
  private by = async <T>(column: 'category' | 'created_by', where: Sql = sql`true`) => (await context().db.$queryRaw<{ key: T; total: Prisma.Decimal }[]>`select t.${raw(column)} as key, sum(t.amount * t.exchange_rate) as total from expenses t where ${this.scope.rows('expenses', 't')} and ${SPENT} and ${where} group by 1 order by 1`).map((row) => ({ key: row.key, total: Number(row.total) }));
  /** This month's spending against last month's. */
  private async spike() {
    const today = this.lists.today();
    const [now, before] = [await this.spent(this.between('expense_date', monthStart(today), today)), await this.spent(this.between('expense_date', monthStart(today, -1), monthEnd(today, -1)))];
    return { now, before, isSpike: before > 0 && now > before * SPIKE };
  }

  private async analysis() {
    const [revenue, expenses, cash, owed] = [await this.earned(), await this.spent(), await this.cash(), await this.owed('sent', 'partially_paid', 'overdue')];
    const people = await this.by<bigint | null>('created_by');
    const person = await this.lists.people(people.map((row) => row.key));
    const custody = await this.one<{ given: unknown; spent: unknown }>(sql`select sum(t.amount) as given, sum(t.total_expenses) as spent from custodies t where ${this.scope.rows('custodies', 't')} and t.status in ('approved', 'closed')`);
    const [given, used] = [float(custody.given), float(custody.spent)];
    return {
      total_revenue: revenue, total_expenses: expenses, net_profit_loss: revenue - expenses, cash_balance: cash, outstanding_payments: owed.total, employee_expense_totals: people.map((row) => ({ user_id: row.key, user_name: person(row.key)?.name ?? '—', total: row.total })),
      custody_balances: { total_disbursed: given, total_spent: used, total_remaining: given - used }, as_of: this.lists.clientScope.iso(this.lists.clientScope.now()),
    };
  }

  private async findings(): Promise<Finding[]> {
    const { db } = context();
    const posted = sql`${this.scope.rows('journal_entries', 'e')} and e.status = 'posted'`;
    const warn = (type: string, title: string, message: string, reference_type: string | null = null, reference_id: bigint | null = null): Finding => ({ type, severity: 'warning', title, message, reference_type, reference_id });
    const unbalanced = await db.$queryRaw<{ id: bigint; entry_number: string; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`select e.id, e.entry_number, e.total_debit as debit, e.total_credit as credit from journal_entries e where ${posted} and abs(e.total_debit - e.total_credit) >= 0.01 order by e.id`;
    const mismatched = await db.$queryRaw<{ id: bigint; entry_number: string }[]>`select e.id, e.entry_number from journal_entries e left join journal_entry_lines l on l.journal_entry_id = e.id where ${posted} group by e.id
      having abs(coalesce(sum(l.debit_amount), 0) - e.total_debit) >= 0.01 or abs(coalesce(sum(l.credit_amount), 0) - e.total_credit) >= 0.01 order by e.id`;
    const repeated = await db.$queryRaw<{ amount: Prisma.Decimal; n: bigint }[]>`select t.amount, count(*) as n from payments t where ${this.scope.rows('payments', 't')} and t.status = 'completed' group by t.amount, t.payment_date having count(*) > 1 order by t.payment_date, t.amount`;
    const large = await db.$queryRaw<{ id: bigint; expense_number: string; amount: Prisma.Decimal; rate: Prisma.Decimal }[]>`select t.id, t.expense_number, t.amount, t.exchange_rate as rate from expenses t where ${this.scope.rows('expenses', 't')} and ${SPENT}
      and t.amount * t.exchange_rate >= 2 * (select avg(x.amount * x.exchange_rate) from expenses x where ${this.scope.rows('expenses', 'x')} and x.status in ('paid', 'approved') having avg(x.amount * x.exchange_rate) > 0) order by t.id`;
    const { now, before, isSpike } = await this.spike();
    const { n: loose } = await this.one<{ n: bigint }>(sql`select count(*) as n from invoices t where ${this.scope.rows('invoices', 't')} and t.status = 'paid' and t.fiscal_period_id is null`);
    return [
      ...unbalanced.map((row): Finding => ({ type: 'unbalanced_entry', severity: 'critical', title: 'قيد غير متوازن', message: `القيد ${row.entry_number} (مدين: ${row.debit.toFixed(2)}, دائن: ${row.credit.toFixed(2)})`, reference_type: 'journal_entry', reference_id: row.id })),
      ...mismatched.map((row): Finding => ({ type: 'line_totals_mismatch', severity: 'critical', title: 'اختلاف مجاميع القيد', message: `القيد ${row.entry_number}: مجاميع الأسطر لا تطابق إجمالي القيد`, reference_type: 'journal_entry', reference_id: row.id })),
      ...repeated.map((row) => warn('possible_duplicate', 'مدفوعات مكررة محتملة', `عدد ${row.n} مدفوعة بنفس المبلغ في نفس اليوم: ${Number(row.amount)}`, 'payment')),
      ...large.map((row) => warn('suspicious_expense', 'مصروف غير اعتيادي', `مصروف ${row.expense_number} بمبلغ ${round(Number(row.amount) * Number(row.rate))} (أعلى من ضعف المتوسط)`, 'expense', row.id)),
      ...(isSpike ? [warn('expense_spike', 'ارتفاع المصروفات', `مصروفات الشهر الحالي أعلى بكثير من الشهر السابق (حوالي ${round(now / before, 1)}x)`)] : []),
      ...(loose ? [{ type: 'missing_fiscal_period', severity: 'info', title: 'فواتير بدون فترة مالية', message: `${loose} فاتورة مدفوعة بدون ربط بفترة مالية`, reference_type: 'invoice', reference_id: null } satisfies Finding] : []),
    ];
  }

  private async alertsNow() {
    const alert = (code: string, severity: string, title: string, message: string, path: string, action_label: string) => ({ code, severity, title, message, action_url: `${web().req.protocol}://${web().req.get('host')}/finance/${path}`, action_label });
    const alerts = [];
    if ((await this.spike()).isSpike) alerts.push(alert('expense_spike', 'warning', 'ارتفاع حاد في المصروفات', 'مصروفات الشهر الحالي أعلى بكثير من الشهر السابق.', 'reports/expense-report', 'تقرير المصروفات'));
    const total = await this.spent();
    const big = total > 0 ? (await this.by<bigint | null>('created_by')).filter((row) => row.total > total * 0.3) : [];
    const person = await this.lists.people(big.map((row) => row.key));
    for (const { key } of big) alerts.push(alert('large_employee_spending', 'info', 'إنفاق موظف مرتفع', `${person(key)?.name ?? 'موظف'} تجاوز إنفاقه حصة كبيرة من إجمالي المصروفات.`, 'expenses', 'عرض المصروفات'));
    const month = await this.spent(sql`t.expense_date >= ${monthStart(this.lists.today())}::date`);
    if (month > 0 && (await this.cash()) < month * 0.1) alerts.push(alert('low_cash_balance', 'warning', 'رصيد نقدي منخفض', 'الرصيد النقدي أقل من 10% من مصروفات الشهر الحالي.', 'bank-accounts', 'الحسابات البنكية'));
    const overdue = await this.owed('overdue');
    if (overdue.count) alerts.push(alert('unpaid_invoices', 'warning', 'فواتير متأخرة السداد', `يوجد ${overdue.count} فاتورة متأخرة بإجمالي ${round(overdue.total, 0).toLocaleString('en-US')} ج.م`, 'invoices', 'عرض الفواتير'));
    const books = await this.lists.books(null);
    const period = await books.currentPeriod();
    if (period && !(await books.trialBalance(period, null)).is_balanced) alerts.push(alert('trial_balance_unbalanced', 'error', 'ميزان المراجعة غير متوازن', 'إجمالي المدين لا يساوي إجمالي الدائن في الفترة الحالية.', 'reports/trial-balance', 'ميزان المراجعة'));
    return alerts;
  }

  /** What came in and went out in each of the last months. */
  private async months() {
    const today = this.lists.today();
    const performance = [];
    for (let back = 1 - MONTHS_BACK; back <= 0; back++) {
      const [from, to] = [monthStart(today, back), monthEnd(today, back)];
      const [revenue, expenses] = [await this.earned(this.between('paid_date', from, to)), await this.spent(this.between('expense_date', from, to))];
      performance.push({ month: `${MONTHS[Number(from.slice(5, 7)) - 1]} ${from.slice(0, 4)}`, revenue, expenses, profit: revenue - expenses });
    }
    return performance;
  }
  private predictions(performance: { revenue: number; expenses: number }[]) {
    const [revenues, costs] = [performance.map((row) => row.revenue), performance.map((row) => row.expenses)];
    return {
      next_month_expected_revenue: round(average(revenues)), next_month_expected_expenses: round(average(costs)), next_month_expected_profit: round(average(revenues) - average(costs)), revenue_trend_pct: change(revenues.slice(-2)), expense_trend_pct: change(costs.slice(-2)),
      historical_revenue_monthly: revenues, historical_expense_monthly: costs, based_on_months: MONTHS_BACK,
    };
  }
  /** From the first day of a month that many months ago, up to today. */
  private async result(months: number) {
    const today = this.lists.today();
    const since = this.between('expense_date', monthStart(today, 1 - months), today);
    const [earned, spent] = [await this.earned(this.between('paid_date', monthStart(today, 1 - months), today)), await this.spent(since)];
    const people = await this.by<bigint | null>('created_by', since);
    const person = await this.lists.people(people.map((row) => row.key));
    return {
      total_revenue: earned, total_expenses: spent, net_income: earned - spent, expense_by_category: (await this.by<string | null>('category', since)).map((row) => ({ category: row.key && row.key !== '0' ? row.key : '—', amount: row.total })),
      expense_by_employee: people.map((row) => ({ employee_name: person(row.key)?.name ?? '—', user_id: row.key, amount: row.total })),
    };
  }

  @Get()
  async index(@Res() _res: Response) {
    const [analysis, findings, alerts, performance, result] = [await this.analysis(), await this.findings(), await this.alertsNow(), await this.months(), await this.result(MONTHS_BACK)];
    const categories = [...result.expense_by_category].sort((a, b) => b.amount - a.amount).slice(0, MOST_CATEGORIES);
    const custody = await this.lists.states('custodies', 'approved', 'closed', 'settled', 'pending_accountant_approval', 'pending_admin_approval') as Record<string, number>;
    const count = (severity: string) => findings.filter((row) => row.severity === severity).length;
    return this.web.page('Finance/AICfoDashboard', { dashboard: {
      analysis, audit: { findings_count: findings.length, critical_count: count('critical'), warning_count: count('warning'), findings: findings.slice(0, MOST_FINDINGS) },
      profit_loss_summary: { ...result, expense_by_category: categories, expense_by_employee: result.expense_by_employee.slice(0, MOST_PEOPLE) },
      predictions: this.predictions(performance),
      alerts, charts: {
        monthly_performance: performance, revenue_vs_expenses: performance, top_spending_categories: categories, employee_expense_tracking: [...analysis.employee_expense_totals].sort((a, b) => b.total - a.total).slice(0, MOST_PEOPLE),
        custody_distribution: { approved: custody.approved, closed: custody.closed, settled: custody.settled, pending: custody.pending_accountant_approval! + custody.pending_admin_approval! },
      }, generated_at: this.lists.clientScope.iso(this.lists.clientScope.now()),
    } });
  }
  @Get('export') @RequirePermission('finance.reports.view')
  async export(@Res() _res: Response) {
    const [now, result, ahead, findings] = [await this.analysis(), await this.result(12), this.predictions(await this.months()), await this.findings()];
    const format = 'format' in web().req.query ? asked('format').toLowerCase() : 'xlsx';
    const base = `ai_cfo_financial_report_${this.lists.today()}`;
    const { total_spent: used, total_remaining: left } = now.custody_balances;
    if (format === 'xlsx') {
      return this.exports.send(base, 'xlsx', await this.exports.workbook([
        { title: 'التحليل الفوري', columns: null, rows: [
          ['التحليل المالي الفوري - AI CFO'], ['إجمالي الإيرادات', now.total_revenue], ['إجمالي المصروفات', now.total_expenses], ['صافي الربح/الخسارة', now.net_profit_loss], ['الرصيد النقدي', now.cash_balance], ['المبالغ المستحقة (فواتير)', now.outstanding_payments],
          ['عهدة موظفين - إجمالي المصروف', used], ['عهدة موظفين - المتبقي', left], ['تاريخ التقرير', now.as_of],
        ] },
        { title: 'قائمة الدخل', columns: null, rows: [
          ['تحليل الأرباح والخسائر'], ['إجمالي الإيرادات', result.total_revenue], ['إجمالي المصروفات', result.total_expenses], ['صافي الدخل', result.net_income], ['المصروفات حسب الفئة'], ...result.expense_by_category.map((row) => [row.category, row.amount]),
          ['المصروفات حسب الموظف'], ...result.expense_by_employee.slice(0, 20).map((row) => [row.employee_name, row.amount]),
        ] },
        { title: 'التوقعات', columns: null, rows: [
          ['التوقعات المالية'], ['الإيرادات المتوقعة (الشهر القادم)', ahead.next_month_expected_revenue], ['المصروفات المتوقعة (الشهر القادم)', ahead.next_month_expected_expenses], ['صافي الربح المتوقع', ahead.next_month_expected_profit],
          ['اتجاه الإيرادات %', ahead.revenue_trend_pct], ['اتجاه المصروفات %', ahead.expense_trend_pct], [`مبني على آخر ${ahead.based_on_months} أشهر`],
        ] },
        { title: 'المراجعة', columns: null, rows: [
          ['نتائج المراجعة المالية التلقائية'], ['النوع', 'الخطورة', 'البيان', 'المرجع'], ...findings.map((row) => [row.type, row.severity, row.message, `${row.reference_type ?? ''}${row.reference_id ? ` #${row.reference_id}` : ''}`]), ...(findings.length ? [] : [['لا توجد ملاحظات حرجة']]),
        ] },
      ]));
    }
    const count = (severity: string) => findings.filter((row) => row.severity === severity).length;
    const block = (title: string, rows: [label: string, value: number, unit?: string][]) => html`<p class="section-title">${title}</p><table class="lines">${rows.map(([label, value, unit = ' ج.م']) => html`<tr><td>${label}</td><td class="amount">${unit === '%' ? value.toFixed(1) : money(value)}${unit}</td></tr>`)}</table>`;
    const bytes = await this.exports.print('تقرير الذكاء المالي — AI CFO', html`<h1>تقرير الذكاء المالي — AI CFO</h1>
${block('التحليل الفوري', [['إجمالي الإيرادات', now.total_revenue], ['إجمالي المصروفات', now.total_expenses], ['صافي الربح/الخسارة', now.net_profit_loss], ['الرصيد النقدي', now.cash_balance], ['المبالغ المستحقة (فواتير)', now.outstanding_payments], ['عهدة موظفين — مصروف', used], ['عهدة موظفين — متبقي', left]])}
${block('ملخص الأرباح والخسائر', [['إجمالي الإيرادات (الفترة)', result.total_revenue], ['إجمالي المصروفات (الفترة)', result.total_expenses], ['صافي الدخل', result.net_income]])}
${block('التوقعات المالية', [['الإيرادات المتوقعة (الشهر القادم)', ahead.next_month_expected_revenue], ['المصروفات المتوقعة (الشهر القادم)', ahead.next_month_expected_expenses], ['صافي الربح المتوقع', ahead.next_month_expected_profit], ['اتجاه الإيرادات %', ahead.revenue_trend_pct, '%'], ['اتجاه المصروفات %', ahead.expense_trend_pct, '%']])}
<p class="section-title">نتائج المراجعة التلقائية</p>${findings.length ? html`<table><thead><tr><th>النوع</th><th>الخطورة</th><th>البيان</th></tr></thead><tbody>${findings.slice(0, 25).map((row) => html`<tr><td>${row.type}</td><td>${row.severity}</td><td>${row.message}</td></tr>`)}</tbody></table>
<p>إجمالي الحالات الحرجة: <strong>${count('critical')}</strong> — التحذيرات: <strong>${count('warning')}</strong></p>` : html`<p>لا توجد ملاحظات حرجة.</p>`}`, STYLE);
    return bytes ? this.exports.send(base, 'pdf', bytes) : this.web.back({ error: 'تعذر إنشاء الملف.' });
  }
  @Get('alerts')
  async alerts(@Res() _res: Response) { return this.web.page('Finance/AICfoAlerts', { alerts: await this.alertsNow() }); }
  @Post('clear-cache')
  async clear(@Res() _res: Response) {
    await web().cache.forget(LARAVEL_CACHE);
    return this.web.json(null, 204);
  }
}
