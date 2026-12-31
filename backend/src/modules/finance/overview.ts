import { bank_accounts, budgets, Prisma } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { round, sum } from '../../common/numbers';
import { all, any, Sql } from '../clients/client-scope';
import { Books } from './books';
import { addDays, Day, daysBetween, monthsBack, monthStart, quarterStart, Range, yearStart } from './days';
import type { FinanceScope } from './finance-scope';
import { MoneyReports } from './money-reports';

const { sql, raw } = Prisma;
export const BUDGET_TYPES: Record<string, string> = { project: 'مشروع', expense: 'بند مصروف', stores: 'المخازن (المشتريات)', sales: 'المبيعات', salaries: 'الرواتب', training: 'التدريب' };
const EXPENSE_CATEGORIES: Record<string, string> = {
  operating: 'مصروفات تشغيلية', administrative: 'مصروفات إدارية', marketing: 'مصروفات تسويقية', maintenance: 'مصروفات صيانة', travel: 'مصروفات سفر', other: 'مصروفات أخرى',
};
const PERIODS = { month: { start: monthStart, months: 1 }, quarter: { start: quarterStart, months: 3 }, year: { start: yearStart, months: 12 } };
export type Named = keyof typeof PERIODS;
export const isNamed = (value: string): value is Named => value in PERIODS;
interface Counted { count: number; amounts: { amount: number; currency: string }[] }

/** The first page of the finance module and that of its reports: App\Services\Finance\FinanceOverviewService. */
export class Overview {
  readonly range: Range;
  constructor(private readonly books: Books, private readonly money: MoneyReports, private readonly scope: FinanceScope, private readonly named: Named | null, custom: Range | null) {
    this.range = named ? { start: PERIODS[named].start(books.today), end: books.today } : custom!;
  }

  /** The same number of days just before, or the same part of the month, quarter or year before. */
  private previous(): Range {
    const { start, end } = this.range;
    if (!this.named) return { start: addDays(start, -1 - daysBetween(start, end)), end: addDays(start, -1) };
    const last = monthsBack(end, PERIODS[this.named].months);
    return { start: PERIODS[this.named].start(last), end: last };
  }

  async ledger() {
    const income = await this.books.incomeStatement(null, this.range, false);
    const previous = await this.books.incomeStatement(null, this.previous(), false);
    const cash = await this.books.cashFlow(null, this.range);
    return {
      cash,
      shown: {
        revenue: { value: income.revenue.total, previous: previous.revenue.total }, expenses: { value: income.expenses.total, previous: previous.expenses.total }, net: { value: income.net_income, previous: previous.net_income },
        cash: { value: cash.closing_balance, previous: cash.opening_balance }, expense_items: [...income.expenses.items].sort((a, b) => b.amount - a.amount),
      },
    };
  }
  trend = async () => (await this.books.incomeStatement(null, this.range)).monthly_trend;

  /** How many papers and how much. Amounts of different currencies are never added together. */
  private async sum(table: string, where: Sql, column: string, currency = false): Promise<Counted> {
    const rows = await context().db.$queryRaw<{ n: bigint; total: Prisma.Decimal; currency: string | null }[]>`
      select count(*) as n, coalesce(sum(${raw(column)}), 0) as total, ${currency ? sql`t.currency` : sql`'EGP'`} as currency from ${raw(table)} t where ${all(this.scope.rows(table, 't'), this.scope.limit(table, this.books.branch, 't'), where)} ${currency ? sql`group by t.currency order by t.currency` : Prisma.empty}`;
    return { count: Number(sum(rows.map((row) => Number(row.n)))), amounts: rows.map((row) => ({ amount: round(Number(row.total)), currency: row.currency || 'EGP' })) };
  }
  private count = async (table: string, where: Sql, limited = false) => Number((await context().db.$queryRaw<{ n: bigint }[]>`
    select count(*) as n from ${raw(table)} t where ${all(this.scope.rows(table, 't'), limited ? this.scope.limit(table, this.books.branch, 't') : sql`true`, where)}`)[0]!.n);
  private during = (column: string) => sql`${raw(`t.${column}`)}::date between ${this.range.start}::date and ${this.range.end}::date`;

  /** The custodies this user sees on their own screen. */
  private custodies(alias: string): Sql {
    const user = currentUser();
    const column = (name: string) => raw(`${alias}.${name}`);
    if (user.branchScope !== null) return sql`${column('employee_id')} in (select u.id from users u where u.branch_id = ${user.branchScope} and u.deleted_at is null)`;
    return user.isAdmin || user.can('finance.custodies.approve') ? sql`true` : any(sql`${column('employee_id')} = ${user.id}`, sql`${column('created_by')} = ${user.id}`);
  }
  private salaries(): Sql {
    const { branchScope } = currentUser();
    return branchScope === null ? sql`true` : sql`t.user_id in (select u.id from users u where u.branch_id = ${branchScope} and u.deleted_at is null)`;
  }

  /** What waits for somebody to act, by what the user may open. */
  async actions() {
    const pending = sql`t.status = 'pending'`;
    const rows: [title: string, icon: string, href: string, permission: string, read: () => Promise<Counted>][] = [
      ['فواتير تجاوزت الاستحقاق', 'tabler-alarm', '/finance/reports/accounts-receivable', 'finance.reports.view', async () => { const owed = await this.money.owed(null); return { count: owed.overdue_count, amounts: [{ amount: owed.overdue, currency: 'EGP' }] }; }],
      ['قيود مسودة لم تُرحّل', 'tabler-notebook', '/finance/journal-entries?status=draft', 'finance.journal_entries.view', () => this.sum('journal_entries', sql`t.status = 'draft'`, 'total_debit')],
      ['مصروفات بانتظار الاعتماد', 'tabler-receipt-2', '/finance/expenses?status=pending', 'finance.expenses.view', () => this.sum('expenses', pending, 'amount', true)],
      ['مدفوعات معلّقة', 'tabler-cash-banknote', '/finance/payments?status=pending', 'finance.payments.view', () => this.sum('payments', pending, 'amount', true)],
      ['عهد بانتظار الموافقة', 'tabler-shield-dollar', '/custodies', 'finance.custodies.view', () => this.sum('custodies', all(this.custodies('t'), sql`t.status in ('pending_accountant_approval', 'pending_admin_approval')`), 'amount')],
      ['مصروفات عهد بانتظار الاعتماد', 'tabler-receipt', '/custodies', 'finance.custodies.view', () => this.sum('custody_expenses', all(pending, sql`t.custody_id in (select c.id from custodies c where ${all(this.scope.rows('custodies', 'c'), this.custodies('c'))})`), 'amount')],
      ['مصروفات صندوق صغير معلّقة', 'tabler-wallet', '/finance/petty-cash?status=pending', 'finance.petty_cash.view', () => this.sum('petty_cashes', pending, 'amount', true)],
      ['رواتب لم تُصرف', 'tabler-users', '/hr/salaries?status=pending', 'hr.salaries.view_all', () => this.sum('salaries', all(this.salaries(), sql`t.status <> 'paid'`), 'net_salary')],
      ['تسويات بنكية بها فروق', 'tabler-building-bank', '/finance/reconciliations', 'finance.reconciliations.view', () => this.sum('reconciliations', sql`abs(t.difference) > 0.01`, 'abs(difference)')],
      ['إشعارات ائتمان معلّقة', 'tabler-file-minus', '/finance/credit-notes?status=pending', 'finance.credit_notes.view', () => this.sum('credit_notes', pending, 'amount', true)],
    ];
    const shown = [];
    for (const [title, icon, href, permission, read] of rows) if (currentUser().can(permission)) shown.push({ title, icon, href, ...(await read()) });
    return shown.filter((row) => row.count > 0);
  }

  /** One line for each finance screen: how many and how much in these days. */
  async modules() {
    const month = (day: Day) => Number(day.slice(0, 4)) * 100 + Number(day.slice(5, 7));
    const { start, end } = this.range;
    const during = (column: string, where: Sql = sql`true`) => all(where, this.during(column));
    const only = async (count: Promise<number>): Promise<Counted> => ({ count: await count, amounts: [] });
    const active = sql`t.is_active`;
    const rows: [title: string, icon: string, href: string, permission: string, note: string | null, read: () => Promise<Counted>][] = [
      ['الفواتير', 'tabler-file-text', '/finance/invoices', 'finance.invoices.view', 'بدون المسودات', () => this.sum('invoices', during('invoice_date', sql`t.status <> 'draft'`), 'total', true)],
      ['المدفوعات المحصّلة', 'tabler-cash-banknote', '/finance/payments', 'finance.payments.view', 'المكتملة', () => this.sum('payments', during('payment_date', sql`t.status = 'completed'`), 'amount', true)],
      ['المقايسات وعروض الأسعار', 'tabler-file-dollar', '/finance/price-quotes', 'finance.price_quotes.view', null, () => this.sum('price_quotes', during('quote_date'), 'total', true)],
      ['الفواتير الحكومية', 'tabler-building', '/finance/government-invoices', 'finance.government_invoices.view', 'المعتمدة والمدفوعة', () => this.sum('government_invoices', during('invoice_date', sql`t.status in ('approved', 'paid')`), 'total', true)],
      ['إشعارات الائتمان', 'tabler-file-minus', '/finance/credit-notes', 'finance.credit_notes.view', 'المطبّقة', () => this.sum('credit_notes', during('issue_date', sql`t.status = 'applied'`), 'amount', true)],
      ['المصروفات', 'tabler-receipt-2', '/finance/expenses', 'finance.expenses.view', 'المعتمدة والمدفوعة', () => this.sum('expenses', during('expense_date', sql`t.status in ('approved', 'paid')`), 'amount', true)],
      ['الصندوق الصغير', 'tabler-wallet', '/finance/petty-cash', 'finance.petty_cash.view', 'المعتمد والمسترد', () => this.sum('petty_cashes', during('expense_date', sql`t.status in ('approved', 'reimbursed')`), 'amount', true)],
      ['دفعات الموردين', 'tabler-truck', '/finance/supplier-payments', 'finance.supplier_payments.view', null, () => this.sum('supplier_payments', during('payment_date'), 'amount')],
      ['العهد المفتوحة', 'tabler-shield-dollar', '/custodies', 'finance.custodies.view', 'المتبقي مع الموظفين الآن', () => this.sum('custodies', all(this.custodies('t'), sql`t.status = 'approved'`), 'remaining_amount')],
      ['الرواتب المصروفة', 'tabler-users', '/hr/salaries', 'hr.salaries.view_all', null, () => this.sum('salaries', all(this.salaries(), sql`t.status = 'paid'`, sql`t.year * 100 + t.month between ${month(start)} and ${month(end)}`), 'net_salary')],
      ['قيود اليومية', 'tabler-notebook', '/finance/journal-entries', 'finance.journal_entries.view', 'المرحّلة', () => this.sum('journal_entries', during('entry_date', sql`t.status = 'posted'`), 'total_debit')],
      ['سندات القبض والصرف', 'tabler-file-certificate', '/finance/vouchers', 'finance.vouchers.view', 'حسب تاريخ الإصدار', () => only(this.count('vouchers', this.during('created_at')))],
      ['دليل الحسابات', 'tabler-list-tree', '/finance/chart-of-accounts', 'finance.chart_of_accounts.view', 'الحسابات النشطة', () => only(this.count('chart_of_accounts', active))],
      ['مراكز التكلفة', 'tabler-target', '/finance/cost-centers', 'finance.cost_centers.view', 'النشطة', () => only(this.count('cost_centers', active))],
    ];
    const shown = [];
    for (const [title, icon, href, permission, note, read] of rows) if (currentUser().can(permission)) shown.push({ title, icon, href, note, ...(await read()) });
    return shown;
  }

  /** This year's budgets, the most used first. */
  async budgets() {
    const plans = await context().db.$queryRaw<(budgets & { project: string | null; account: string | null })[]>`
      select b.*, p.name as project, a.account_name as account from budgets b left join projects p on p.id = b.project_id and ${this.scope.rows('projects', 'p', true)} left join chart_of_accounts a on a.id = b.account_id and ${this.scope.rows('chart_of_accounts', 'a')}
      where ${this.scope.rows('budgets', 'b')} and b.year = ${Number(this.books.today.slice(0, 4))} order by b.id`;
    const rows = [];
    for (const plan of plans) {
      const [amount, actual] = [Number(plan.amount), await this.money.budgetActual(plan)];
      rows.push({
        id: plan.id, name: [BUDGET_TYPES[plan.type], plan.project, plan.account, plan.quarter ? `ربع ${plan.quarter}` : null].filter(Boolean).join(' — '), amount, actual,
        // Selling more than planned is good news; spending more is not.
        percent: amount > 0 ? round((actual / amount) * 100, 1) : 0, over: plan.type !== 'sales' && actual > amount,
      });
    }
    return rows.sort((a, b) => b.percent - a.percent);
  }

  async bankAccounts() {
    const rows = await context().db.$queryRaw<(bank_accounts & { alone: boolean })[]>`
      select t.*, not exists (select 1 from bank_accounts o where ${this.scope.rows('bank_accounts', 'o')} and o.account_id = t.account_id and o.id <> t.id) as alone from bank_accounts t
      where ${all(this.scope.rows('bank_accounts', 't'), this.scope.limit('bank_accounts', this.books.branch, 't'), sql`t.status = 'active'`)} order by t.balance desc, t.id`;
    return rows.map((row) => ({ id: row.id, name: row.account_name, bank: row.bank_name, balance: Number(row.balance), currency: row.account_id !== null && row.alone ? 'EGP' : row.currency || 'EGP' }));
  }
  async recentEntries() {
    const rows = await context().db.$queryRaw<{ id: bigint; entry_number: string; entry_date: Date; description: string; total_debit: Prisma.Decimal }[]>`
      select t.id, t.entry_number, t.entry_date, t.description, t.total_debit from journal_entries t where ${all(this.scope.rows('journal_entries', 't'), this.scope.limit('journal_entries', this.books.branch, 't'), sql`t.status = 'posted'`)} order by t.entry_date desc, t.id desc limit 8`;
    return rows.map((row) => ({ id: row.id, number: row.entry_number, date: dayText(row.entry_date), description: row.description, amount: Number(row.total_debit) }));
  }
  async fiscalPeriod() {
    const period = await this.books.currentPeriod();
    return period && { name: period.period_name, end: dayText(period.end_date) };
  }

  private async costCenters() {
    const rows = await context().db.$queryRaw<{ name: string | null; net: Prisma.Decimal }[]>`
      select c.name, sum(l.credit_amount - l.debit_amount) as net from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id
      left join cost_centers c on c.id = l.cost_center_id and ${this.scope.rows('cost_centers', 'c')} where ${this.books.posted(this.range.start, this.range.end, false)} and a.account_type in ('revenue', 'expenses') and l.cost_center_id is not null group by l.cost_center_id, c.name order by l.cost_center_id`;
    return rows.map((row) => ({ name: row.name ?? 'غير محدد', net: round(Number(row.net)) })).sort((a, b) => b.net - a.net);
  }

  /** A card for each report with its main figures. Its link opens the same days. */
  async reportCards({ shown: ledger, cash }: Awaited<ReturnType<Overview['ledger']>>) {
    const { db } = context();
    const { start, end } = this.range;
    const link = (path: string) => `/finance/reports/${path}?start_date=${start}&end_date=${end}`;
    const money = (label: string, value: number) => ({ label, value: round(value), money: true });
    const plain = (label: string, value: number | string) => ({ label, value, money: false });
    const status = (ok: boolean) => ({ ok, label: ok ? 'متوازن' : 'غير متوازن' });
    const trial = await this.books.trialBalance(null, this.range);
    const sheet = await this.books.balanceSheet(null, end);
    const expenses = await this.money.expenseTotals(this.range);
    const { projects } = await this.money.profitability(null, this.range);
    const [receivable, payable] = [await this.money.receivable(end), await this.money.payable(end)];
    const centers = await this.costCenters();
    const entries = await this.sum('journal_entries', all(sql`t.status = 'posted'`, this.during('entry_date')), 'total_debit');
    const [billed] = await db.$queryRaw<{ n: bigint }[]>`select count(distinct i.client_id) as n from invoices i where ${this.scope.rows('invoices', 'i')}`;
    const budgets = currentUser().can('finance.budgets.view') ? await this.budgets() : null;
    const top = expenses[0]?.category;
    return {
      groups: [
        { title: 'القوائم المالية', cards: [
          { title: 'ميزان المراجعة', icon: 'tabler-scale', href: link('trial-balance'), status: status(trial.is_balanced), figures: [money('إجمالي المدين', trial.total_debit), money('إجمالي الدائن', trial.total_credit), plain('حسابات لها رصيد', trial.accounts.length)] },
          { title: 'الميزانية العمومية', icon: 'tabler-building-bank', href: link('balance-sheet'), status: status(sheet.is_balanced), figures: [money('الأصول', sheet.assets.total), money('الالتزامات', sheet.liabilities.total), money('حقوق الملكية', sheet.equity.total)] },
          { title: 'قائمة الدخل', icon: 'tabler-chart-line', href: link('income-statement'), figures: [money('الإيرادات', ledger.revenue.value), money('المصروفات', ledger.expenses.value), money('صافي الربح', ledger.net.value)] },
          { title: 'التدفق النقدي', icon: 'tabler-arrows-exchange', href: link('cash-flow'), figures: [money('أول الفترة', cash.opening_balance), money('صافي التغير', cash.net_change), money('آخر الفترة', cash.closing_balance)] },
        ] },
        { title: 'الذمم والحسابات', cards: [
          { title: 'الذمم المدينة', icon: 'tabler-user-dollar', href: '/finance/reports/accounts-receivable', figures: [money('مستحق على العملاء', receivable.grand_total), money('أقدم من 90 يوماً', receivable.totals.over_90!), plain('فواتير', receivable.invoices.length)] },
          { title: 'الذمم الدائنة', icon: 'tabler-truck', href: '/finance/reports/accounts-payable', figures: [money('مستحق للموردين', payable.grand_total), money('أقدم من 90 يوماً', payable.totals.over_90!), plain('مستندات', payable.invoices.length)] },
          { title: 'كشف حساب العميل', icon: 'tabler-file-description', href: '/finance/reports/client-statement', figures: [plain('عملاء لهم فواتير', Number(billed!.n))] },
          { title: 'دفتر الأستاذ العام', icon: 'tabler-book', href: link('general-ledger'), figures: [plain('قيود مرحّلة', entries.count), money('إجمالي الحركة', entries.amounts[0]!.amount)] },
        ] },
        { title: 'التحليل والمتابعة', cards: [
          { title: 'تقرير الإيرادات', icon: 'tabler-trending-up', href: link('revenue'), figures: [money('إيرادات الفترة', ledger.revenue.value), money('الفترة السابقة', ledger.revenue.previous)] },
          { title: 'تقرير المصروفات', icon: 'tabler-receipt-2', href: link('expense-report'), figures: [money('المصروفات المسجلة', sum(expenses.map((row) => row.total))), plain('عدد المصروفات', sum(expenses.map((row) => row.count))), plain('أعلى بند', EXPENSE_CATEGORIES[top ?? ''] ?? top ?? '—')] },
          { title: 'ربحية المشاريع', icon: 'tabler-chart-bar', href: link('project-profitability'), figures: [plain('مشاريع لها حركة', projects.length), money('إجمالي الربح', sum(projects.map((row) => row.profit))), plain('الأعلى ربحاً', projects[0]?.project_name ?? '—')] },
          { title: 'مراكز التكلفة', icon: 'tabler-target', href: link('cost-centers'), figures: [plain('مراكز لها حركة', centers.length), money('صافي المراكز', sum(centers.map((row) => row.net))), plain('الأعلى صافياً', centers[0]?.name ?? '—')] },
          { title: 'التحليل العام والخاص', icon: 'tabler-list-tree', href: '/finance/reports/analyses', figures: [] },
          ...(budgets ? [{ title: 'الموازنة مقابل الفعلي', icon: 'tabler-gauge', href: '/finance/budgets', figures: [plain('موازنات السنة', budgets.length), plain('متجاوزة', budgets.filter((row) => row.over).length)] }] : []),
          { title: 'تقرير مخصص', icon: 'tabler-adjustments', href: '/finance/reports/custom', figures: [] },
        ] },
      ],
      aging: { receivable: receivable.totals, payable: payable.totals },
      projects: projects.slice(0, 5).map((row) => ({ id: row.project_id, name: row.project_name, revenue: row.revenue, costs: row.costs, profit: row.profit })),
    };
  }
}
