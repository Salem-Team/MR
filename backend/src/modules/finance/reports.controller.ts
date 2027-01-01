import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { Exports } from '../../common/exports.service';
import { required } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { ShellService } from '../../web/shell';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked, askedNumber } from '../inventory/lookups';
import { Books, paymentMethods, Period, spanOf } from './books';
import { monthEnd, monthStart, Range, yearStart } from './days';
import { inList } from './finance-scope';
import { askedDay, askedRange, FinanceLists } from './lists';
import { groupBy } from './money-reports';
import { isNamed, Overview } from './overview';
import { Kind, money as inPounds, REPORTS as FILES, ReportType, STYLE } from './report-files';

const { sql } = Prisma;
const [DASHBOARD, REPORTS] = ['finance.dashboard.view', 'finance.reports.view'];
const FIRST_DAY = '0001-01-01';
const LAST_DAY = '9999-12-31';
interface Choice { period: Period | null; range: Range | null }
const byName = (a: string, b: string) => (a < b ? -1 : a > b ? 1 : 0);

/** A word of the address as it was sent: null when blank, the fallback when it is missing. */
const sent = (name: string, fallback: unknown = '') => (name in web().req.query ? asked(name) || null : fallback);

const NO_DATA = 'لا توجد بيانات للتصدير ضمن النطاق أو المرشحات الحالية. غيّر الفترة أو المعايير ثم أعد المحاولة.';
const STARTED = 'تم بدء تصدير التقرير. ستصلك إشعار عند جاهزية الملف للتحميل.';

/** The finance module's first page and its reports, on screen and as files. */
@Controller('finance')
@Screen('signed-in')
export class FinanceReportsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly shell: ShellService, private readonly exports: Exports) {}

  /** Two days in the address, else a period, else the current period, else this month. */
  private async choice(books: Books, periodFirst = false): Promise<Choice> {
    const [range, period] = [askedRange(), asked('period_id')];
    if (range && !(periodFirst && period)) return { period: null, range };
    const id = askedNumber('period_id');
    if (period) return { period: id ? await books.findPeriod(id) : null, range: null };
    const current = await books.currentPeriod();
    return { period: current, range: current ? null : { start: monthStart(books.today), end: monthEnd(books.today) } };
  }
  private chosen = ({ period, range }: Choice) => ({ period_id: period?.id ?? '', start_date: range?.start ?? '', end_date: range?.end ?? '' });

  // First pages

  private async overview() {
    if (currentUser().isMoneyBlind) throw new Refused();
    const books = await this.lists.books();
    const range = askedRange();
    const custom = range && range.start <= range.end ? range : null;
    const name = asked('range');
    const key = custom ? 'custom' : isNamed(name) ? name : 'year';
    const overview = new Overview(books, this.lists.money(books), this.lists.scope, custom ? null : (key as 'year'), custom);
    return { overview, books, props: { range: key, dates: overview.range, trend: await overview.trend() } };
  }

  @Get() @RequirePermission(DASHBOARD)
  async dashboard(@Res() _res: Response) {
    const { overview, books, props } = await this.overview();
    const money = this.lists.money(books);
    const can = (slug: string) => currentUser().can(slug);
    const { end } = overview.range;
    return this.web.page('Finance/Dashboard', {
      ...props, ledger: (await overview.ledger()).shown, receivables: await money.owed(end), payables: (await money.payable(end)).grand_total, actions: await overview.actions(), modules: await overview.modules(),
      bankAccounts: can('finance.bank_accounts.view') ? await overview.bankAccounts() : null, budgets: can('finance.budgets.view') ? (await overview.budgets()).slice(0, 5) : null,
      recentEntries: can('finance.journal_entries.view') ? await overview.recentEntries() : null, fiscalPeriod: await overview.fiscalPeriod(),
    });
  }

  @Get('reports') @RequirePermission(DASHBOARD, REPORTS)
  async reports(@Res() _res: Response) {
    const { overview, props } = await this.overview();
    const ledger = await overview.ledger();
    return this.web.page('Finance/Reports/Overview', { ...props, ledger: ledger.shown, ...(await overview.reportCards(ledger)) });
  }

  // Statements

  @Get('reports/trial-balance') @RequirePermission(DASHBOARD, REPORTS)
  async trialBalance(@Res() _res: Response) {
    const books = await this.lists.books();
    const choice = await this.choice(books);
    return this.web.page('Finance/Reports/TrialBalance', { data: await books.trialBalance(choice.period, choice.range), periods: await this.lists.periods(), filters: this.chosen(choice) });
  }

  @Get('reports/general-ledger') @RequirePermission(DASHBOARD, REPORTS)
  async generalLedger(@Res() _res: Response) {
    const books = await this.lists.books();
    const choice = await this.choice(books);
    const [account, analysis] = [askedNumber('account_id'), askedNumber('analysis_id')];
    const parties = { cost_center_id: askedNumber('cost_center_id'), supplier_id: askedNumber('supplier_id'), client_id: askedNumber('client_id') };
    return this.web.page('Finance/Reports/GeneralLedger', {
      data: account && (await books.generalLedger(account, choice.period, choice.range, analysis, parties)), periods: await this.lists.periods(),
      accounts: (await this.lists.accounts()).map(({ analysis_type: _, ...row }) => row), analyses: await this.lists.analyses(), costCenters: await this.lists.costCenters(), suppliers: await this.lists.names('suppliers'), clients: await this.lists.clients(),
      filters: { ...Object.fromEntries(Object.entries(parties).filter(([name]) => name in web().req.query)), account_id: account ? String(account) : '', analysis_id: analysis, ...this.chosen(choice) },
    });
  }

  @Get('reports/balance-sheet') @RequirePermission(DASHBOARD, REPORTS)
  async balanceSheet(@Res() _res: Response) {
    const books = await this.lists.books();
    // A balance sheet is of one day: the last of the days asked for.
    let date = askedRange()?.end ?? askedDay('date') ?? askedDay('end_date');
    const period = date ? null : (await this.choice(books)).period;
    if (!date && !asked('period_id') && !period) date = books.today;
    return this.web.page('Finance/Reports/BalanceSheet', {
      data: await books.balanceSheet(period, date), periods: await this.lists.periods(),
      filters: { period_id: period?.id ?? '', start_date: sent('start_date'), end_date: sent('end_date', date ?? books.today), date: date ?? '' },
    });
  }

  @Get('reports/income-statement') @RequirePermission(DASHBOARD, REPORTS)
  async incomeStatement(@Res() _res: Response) {
    const books = await this.lists.books();
    const choice = await this.choice(books);
    return this.web.page('Finance/Reports/IncomeStatement', { data: await books.incomeStatement(choice.period, choice.range), periods: await this.lists.periods(), filters: this.chosen(choice) });
  }

  @Get('reports/cash-flow') @RequirePermission(DASHBOARD, REPORTS)
  async cashFlow(@Res() _res: Response) {
    const books = await this.lists.books();
    const { period, range } = await this.choice(books);
    const choice = { period, range: range ?? (period && spanOf(period)) };
    return this.web.page('Finance/Reports/CashFlow', { data: await books.cashFlow(period, choice.range), periods: await this.lists.periods(), filters: this.chosen(choice) });
  }

  @Get('reports/custom') @RequirePermission(DASHBOARD, REPORTS)
  async custom(@Res() _res: Response) {
    const books = await this.lists.books();
    const { period, range } = await this.choice(books, true);
    const type = sent('report_type', 'income');
    const read = () => {
      switch (type) {
        case 'trial_balance': return books.trialBalance(period, range);
        case 'balance_sheet': return books.balanceSheet(period, range?.end ?? null);
        case 'cash_flow': return books.cashFlow(period, range);
        case 'expenses': return this.lists.money(books).expenseReport(period, range);
        default: return books.incomeStatement(period, range);
      }
    };
    return this.web.page('Finance/Reports/CustomReport', { data: await read(), report_type: type, periods: await this.lists.periods(), filters: { report_type: type, ...this.chosen({ period, range }) } });
  }

  private async byBranch() {
    // The branches are always compared with each other, except for a user kept to one.
    const books = await this.lists.books(this.lists.scope.locked());
    const [start, end] = [askedDay('start_date') ?? yearStart(books.today), askedDay('end_date') ?? books.today];
    return { ...(await books.branchPerformance({ start, end })), filters: { start_date: start, end_date: end } };
  }
  @Get('reports/branches') @RequirePermission(DASHBOARD, REPORTS)
  async branches(@Res() _res: Response) { return this.web.page('Finance/Reports/Branches', await this.byBranch()); }
  @Get('reports/branches/export') @RequirePermission(DASHBOARD, REPORTS)
  async branchesFile(@Res() _res: Response) {
    const { rows, total, filters } = await this.byBranch();
    const cells = (name: string, row: Record<string, unknown>) => [name, ...['revenue', 'expenses', 'net', 'cash', 'receivable', 'payable'].map((key) => row[key])];
    return this.exports.table('أداء الفروع والمركز المجمع', 'branches', ['الفرع', 'الإيرادات', 'المصروفات', 'صافي الربح', 'النقدية والبنوك', 'مستحق على العملاء', 'مستحق للموردين'], [...rows.map((row) => cells(row.name, row)), cells('المجمع', total)], { من: filters.start_date, إلى: filters.end_date });
  }

  // The reports as files

  /** What a file is made from: the days or the period asked for, else the current one, on the branch on screen. */
  private async asked(type: string) {
    if (!Object.hasOwn(FILES, type)) throw new NotFound(NOT_FOUND_MESSAGE);
    const kind = type as ReportType;
    // As on its screen.
    if (kind === 'client-statement' && currentUser().isMoneyBlind) throw new Refused('', true);
    const [client, account] = [askedNumber('client_id'), askedNumber('account_id')];
    if (kind === 'client-statement' && !client) return { error: 'يجب تحديد العميل لاستخراج كشف الحساب.' };
    if (kind === 'general-ledger' && !account) return { error: 'يجب اختيار حساباً لتصدير دفتر الأستاذ العام.' };
    // A client's account is read in every branch.
    const books = await this.lists.books(kind === 'client-statement' ? null : undefined);
    const money = this.lists.money(books);
    const month = { start: monthStart(books.today), end: monthEnd(books.today) };
    let range = askedRange();
    const period = range ? null : (askedNumber('period_id') ? await books.findPeriod(askedNumber('period_id')!) : null) ?? (await books.currentPeriod());
    if (kind === 'client-statement' || !period) range ??= month;
    const date = askedDay('date');
    const make = {
      'trial-balance': () => books.trialBalance(period, range), 'general-ledger': () => books.generalLedger(account!, period, range, askedNumber('analysis_id'), { cost_center_id: null, supplier_id: null, client_id: null }), 'balance-sheet': () => books.balanceSheet(period, date ?? range?.end ?? null),
      'income-statement': () => books.incomeStatement(period, range, false), 'cash-flow': () => books.cashFlow(period, range), 'client-statement': () => money.clientStatement(client!, range!), 'expense-report': () => money.expenseReport(period, range, askedNumber('project_id'), askedNumber('department_id')),
      'project-profitability': () => money.profitability(period, range, asked('project_id') ? askedNumber('project_id') ?? 0n : null), 'accounts-receivable': () => money.receivable(date ?? books.today), 'accounts-payable': () => money.payable(date ?? books.today),
    }[kind];
    const data = await make();
    const { title, file = 'report', empty, sheet, page } = FILES[kind] as Kind<unknown>;
    if (!data || empty(data)) return { error: NO_DATA };
    const days = range ?? (period && spanOf(period));
    // Only a report that has a sheet of its own is an Excel file.
    const format = asked('format') === 'xlsx' && sheet ? 'xlsx' : 'pdf';
    const branch = books.branch === null ? null : (await context().db.branches.findUnique({ where: { id: books.branch }, select: { name: true } }))?.name;
    return {
      title, format, range, client, base: [file, kind === 'general-ledger' ? account : kind === 'client-statement' ? client : null, days?.start, days?.end].filter(Boolean).join('_'),
      bytes: async () => (format === 'xlsx' ? this.exports.workbook([sheet!(data)]) : this.exports.print(branch ? `${title} - ${branch}` : title, page(data), STYLE)),
    };
  }

  @Get('reports/export-download/:type') @RequirePermission(DASHBOARD, REPORTS)
  async download(@Res() _res: Response, @Param('type') type: string) {
    const report = await this.asked(type);
    if (report.error !== undefined) return this.web.back({ error: report.error });
    const bytes = await report.bytes();
    return bytes ? this.exports.send(report.base, report.format, bytes) : this.web.back({ error: 'تعذر إنشاء الملف. جرّب «تصدير في الخلفية» أو قلّل نطاق التاريخ.' });
  }
  private start = ({ title, base, format, bytes }: { title: string; base: string; format: string; bytes: () => Promise<Buffer | null> }) => this.exports.later(title, async () => ({ base, format, bytes: await bytes() }));

  @Get('reports/export/:type') @RequirePermission(DASHBOARD, REPORTS)
  async export(@Res() _res: Response, @Param('type') type: string) {
    const report = await this.asked(type);
    if (report.error !== undefined) return this.web.back({ error: report.error });
    this.start(report);
    if (type !== 'client-statement') return this.web.back({ success: STARTED });
    return this.web.redirect(`/finance/reports/client-statement?client_id=${report.client}&start_date=${report.range!.start}&end_date=${report.range!.end}`, { success: STARTED });
  }

  /** The same without leaving the page: the screen reads the message from its next visit. */
  @Post('reports/export-queue/:type') @RequirePermission(DASHBOARD, REPORTS)
  async queue(@Res() _res: Response, @Param('type') type: string) {
    const report = await this.asked(type);
    const { error } = report;
    web().session.flash(error === undefined ? 'success' : 'error', error ?? STARTED);
    if (error !== undefined) return this.web.json({ success: false, message: error }, type === 'client-statement' && error !== NO_DATA ? 400 : 422);
    this.start(report);
    return this.web.json({ success: true, message: STARTED });
  }

  // Who owes

  private async aging(name: 'receivable' | 'payable', component: string) {
    const books = await this.lists.books();
    const date = askedDay('date') ?? books.today;
    return this.web.page(component, { data: await this.lists.money(books)[name](date), filters: { date } });
  }
  @Get('reports/accounts-receivable') @RequirePermission(DASHBOARD, REPORTS)
  receivable(@Res() _res: Response) { return this.aging('receivable', 'Finance/Reports/AccountsReceivable'); }
  @Get('reports/accounts-payable') @RequirePermission(DASHBOARD, REPORTS)
  payable(@Res() _res: Response) { return this.aging('payable', 'Finance/Reports/AccountsPayable'); }

  @Get('reports/client-statement') @RequirePermission(DASHBOARD, REPORTS)
  async clientStatement(@Res() _res: Response) {
    if (currentUser().isMoneyBlind) throw new Refused('', true);
    const books = await this.lists.books();
    const user = currentUser();
    const client = user.isPortalClient ? user.clientId : askedNumber('client_id');
    // Opened from a client's page, with no days, it shows all they ever had.
    const asking = !user.isPortalClient || client !== null;
    const start = (asking ? askedDay('start_date') : null) ?? (client && !asked('start_date') ? '2000-01-01' : monthStart(books.today));
    const end = (asking ? askedDay('end_date') : null) ?? monthEnd(books.today);
    const { page } = await this.shell.current();
    return this.web.page('Finance/Reports/ClientStatement', {
      data: client && (await this.lists.money(books).clientStatement(client, { start, end })), clients: user.isPortalClient ? [] : await this.lists.clientRegister(), office_logo_url: (page.props.branding as { logoLightUrl?: string } | undefined)?.logoLightUrl ?? null,
      filters: { client_id: client ? String(client) : '', start_date: start, end_date: end },
    });
  }

  // Money in and out

  @Get('reports/expense-report') @RequirePermission(DASHBOARD, REPORTS)
  async expenseReport(@Res() _res: Response) {
    const books = await this.lists.books();
    const choice = await this.choice(books);
    const projects = (await this.lists.projects('id')).map(({ id, name }) => ({ id, name }));
    return this.web.page('Finance/Reports/ExpenseReport', {
      data: await this.lists.money(books).expenseReport(choice.period, choice.range, askedNumber('project_id'), askedNumber('department_id')), periods: await this.lists.periods(), projects, departments: await this.lists.names('departments', 'id'),
      filters: { ...this.chosen(choice), project_id: sent('project_id'), department_id: sent('department_id') },
    });
  }

  @Get('reports/project-profitability') @RequirePermission(DASHBOARD, REPORTS)
  async profitability(@Res() _res: Response) {
    const books = await this.lists.books();
    const choice = await this.choice(books);
    const data = await this.lists.money(books).profitability(choice.period, choice.range, asked('project_id') ? askedNumber('project_id') ?? 0n : null);
    return this.web.page('Finance/Reports/ProjectProfitability', {
      data, periods: await this.lists.periods(), projects: await this.lists.projects(), filters: { period_id: choice.period?.id ?? '', start_date: data.start_date, end_date: data.end_date, project_id: sent('project_id') },
    });
  }

  @Get('reports/revenue') @RequirePermission(DASHBOARD, REPORTS)
  async revenue(@Res() _res: Response) {
    if (currentUser().isMoneyBlind) throw new Refused();
    const { db } = context();
    const { req } = web();
    const books = await this.lists.books();
    const money = this.lists.money(books);
    const range = { start: askedDay('start_date') ?? yearStart(books.today), end: askedDay('end_date') ?? books.today };
    const { client, project, from } = money.revenueLines(range, askedNumber('project_id'), askedNumber('client_id'));
    const byClient = await db.$queryRaw<{ client_id: bigint | null; count: bigint; amount: Prisma.Decimal }[]>`select ${client} as client_id, count(*) as count, sum(l.credit_amount - l.debit_amount) as amount ${from} group by 1 order by amount desc, client_id`;
    const rows = await db.$queryRaw<{ id: bigint; entry_id: bigint; entry_date: Date; entry_number: string; description: string | null; account: string; amount: Prisma.Decimal; client_id: bigint | null; project_id: bigint | null }[]>`
      select l.id, e.id as entry_id, e.entry_date, e.entry_number, l.description, a.account_code || ' - ' || a.account_name as account, l.credit_amount - l.debit_amount as amount, ${client} as client_id, ${project} as project_id ${from} order by e.entry_date, e.id, l.id limit 50 offset ${(pageOf(req) - 1) * 50}`;
    const [clients, projects] = [await money.named('clients'), await money.named('projects')];
    const nameIn = (list: typeof clients) => { const names = new Map(list.map((row) => [row.id, row.name])); return (id: bigint | null) => (id === null ? undefined : names.get(id)) ?? 'غير محدد'; };
    const [clientName, projectName] = [nameIn(clients), nameIn(projects)];
    return this.web.page('Finance/Reports/Revenue', {
      rows: paginate(req, rows.map((row) => ({
        id: row.id, entry_id: row.entry_id, date: dayText(row.entry_date), entry_number: row.entry_number, description: row.description, account: row.account, client: clientName(row.client_id), project: projectName(row.project_id), amount: round(Number(row.amount)),
      })), sum(byClient.map((row) => Number(row.count))), 50),
      total: round(sum(byClient.map((row) => row.amount))), byClient: byClient.slice(0, 10).map((row) => ({ name: clientName(row.client_id), amount: round(Number(row.amount)) })),
      clients: clients.filter((row) => !row.deleted_at), projects: projects.filter((row) => !row.deleted_at), filters: { ...filtersOf(req, ['project_id', 'client_id']), start_date: range.start, end_date: range.end },
    });
  }

  // Cost centers and analyses

  @Get('reports/cost-centers') @RequirePermission(DASHBOARD, REPORTS)
  async costCenters(@Res() _res: Response) {
    const { db } = context();
    const books = await this.lists.books();
    const center = asked('center');
    const from = sql`from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id`;
    const lines = sql`${books.posted(askedDay('start_date') ?? FIRST_DAY, askedDay('end_date') ?? LAST_DAY, false)} and a.account_type in ('revenue', 'expenses')`;
    const totals = await db.$queryRaw<{ id: bigint | null; code: string | null; name: string | null; revenue: Prisma.Decimal; expense: Prisma.Decimal }[]>`
      select l.cost_center_id as id, c.code, c.name, sum(case when a.account_type = 'revenue' then l.credit_amount - l.debit_amount else 0 end) as revenue, sum(case when a.account_type = 'expenses' then l.debit_amount - l.credit_amount else 0 end) as expense
      ${from} left join cost_centers c on c.id = l.cost_center_id and ${this.lists.scope.rows('cost_centers', 'c')} where ${lines} group by l.cost_center_id, c.code, c.name order by l.cost_center_id`;
    const details = !center ? [] : await db.$queryRaw<{ id: bigint; entry_id: bigint; entry_date: Date; entry_number: string; account: string; description: string | null; debit_amount: Prisma.Decimal; credit_amount: Prisma.Decimal }[]>`
      select l.id, e.id as entry_id, e.entry_date, e.entry_number, a.account_code || ' - ' || a.account_name as account, l.description, l.debit_amount, l.credit_amount ${from} where ${lines} and ${center === 'none' ? sql`l.cost_center_id is null` : sql`l.cost_center_id = ${askedNumber('center') ?? 0n}`} order by e.entry_date, e.id, l.id`;
    const methods = await paymentMethods(details.map((row) => row.entry_id));
    return this.web.page('Finance/Reports/CostCenters', {
      rows: totals.map((row) => ({ key: row.id ? String(row.id) : 'none', code: row.code ?? '', name: row.name ?? 'غير محدد', revenue: round(Number(row.revenue)), expense: round(Number(row.expense)), net: round(Number(row.revenue) - Number(row.expense)) })).sort((a, b) => byName(a.name, b.name)),
      details: details.map((row) => ({ id: row.id, entry_id: row.entry_id, date: dayText(row.entry_date), entry_number: row.entry_number, account: row.account, description: row.description, debit: Number(row.debit_amount), credit: Number(row.credit_amount), payment_method: methods.get(row.entry_id) ?? null })),
      filters: filtersOf(web().req, ['start_date', 'end_date', 'center']),
    });
  }

  @Get('reports/analyses') @RequirePermission(DASHBOARD, REPORTS)
  async analyses(@Res() _res: Response) { return this.web.page('Finance/Reports/Analyses', await this.byAnalysis()); }
  @Get('reports/analyses/export') @RequirePermission(DASHBOARD, REPORTS)
  async analysesFile(@Res() _res: Response) {
    const pdf = (await this.exports.format(required)) === 'pdf';
    const { groups, totals, filters } = await this.byAnalysis();
    if (!groups.length) return this.web.back({ error: NO_DATA });
    const amounts = (row: { debit: number; credit: number; net: number }) => [row.debit, row.credit, row.net].map((amount) => (pdf ? inPounds(amount) : amount));
    const rows = groups.flatMap((group) => [...group.rows.map((row) => [group.name, row.special ?? 'بدون تحليل خاص', row.account, ...amounts(row)]), [`إجمالي ${group.name}`, '', '', ...amounts(group)]]);
    return this.exports.table('تقرير التحليل', `analyses_${filters.start_date}_${filters.end_date}`, ['التحليل العام', 'التحليل الخاص', 'الحساب', 'مدين', 'دائن', 'الصافي'], [...rows, ['الإجمالي', '', '', ...amounts(totals)]], { من: filters.start_date, إلى: filters.end_date, 'التحليل العام': filters.general ?? 'الكل' }, { heading: 'تقرير التحليل العام والخاص' });
  }
  private async byAnalysis() {
    const { db } = context();
    const { scope } = this.lists;
    const books = await this.lists.books();
    const range = { start: askedDay('start_date') ?? monthStart(books.today), end: askedDay('end_date') ?? monthEnd(books.today) };
    const general = asked('general') || null;
    const analyses = await db.$queryRaw<{ id: bigint; account_id: bigint; parent_id: bigint | null; name: string; parent: string | null; account: string | null }[]>`
      select t.id, t.account_id, t.parent_id, t.name, p.name as parent, a.account_code || ' - ' || a.account_name as account from account_analyses t left join account_analyses p on p.id = t.parent_id and ${scope.rows('account_analyses', 'p')}
      left join chart_of_accounts a on a.id = t.account_id and ${scope.rows('chart_of_accounts', 'a')} where ${scope.rows('account_analyses', 't')} order by t.id`;
    const totals = new Map((await db.$queryRaw<{ id: bigint; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`
      select l.analysis_id as id, sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${books.posted(range.start, range.end)} and ${inList(sql`l.analysis_id`, analyses.map((row) => row.id))} group by l.analysis_id`)
      .map((row) => [row.id, row]));
    const parents = new Set(analyses.map((row) => row.parent_id));
    const total = (rows: { debit: number; credit: number }[]) => { const [debit, credit] = [sum(rows.map((row) => row.debit)), sum(rows.map((row) => row.credit))]; return { debit: round(debit), credit: round(credit), net: round(debit - credit) }; };
    const rows = analyses.filter((row) => totals.has(row.id)).map((row) => {
      const [debit, credit] = [Number(totals.get(row.id)!.debit), Number(totals.get(row.id)!.credit)];
      // The ledger of a general analysis takes in those under it: a line whose total would differ there has no link.
      return { id: row.id, account_id: row.account_id, account: row.account ?? '—', general: (row.parent ?? row.name).trim(), special: row.parent === null ? null : row.name, linkable: !parents.has(row.id), debit, credit, net: round(debit - credit) };
    }).filter((row) => !general || row.general === general);
    return {
      groups: [...groupBy(rows, (row) => row.general)].map(([name, group]) => ({ name, rows: group.sort((a, b) => byName(a.special ?? '', b.special ?? '') || byName(a.account, b.account)), ...total(group) })).sort((a, b) => byName(a.name, b.name)),
      totals: total(rows), generals: [...new Set(analyses.filter((row) => row.parent_id === null).map((row) => row.name.trim()))].sort(byName), filters: { start_date: range.start, end_date: range.end, general },
    };
  }
}
