import { chart_of_accounts, fiscal_periods, Prisma } from '@prisma/client';
import { context } from '../../common/context';
import { dayText } from '../../common/dates';
import { round, sum } from '../../common/numbers';
import { all, any, Sql } from '../clients/client-scope';
import { addDays, Day, monthEnd, monthStart, Range } from './days';
import { FinanceScope, inList } from './finance-scope';

const { sql } = Prisma;
export type Account = chart_of_accounts;
export type Period = fiscal_periods;
export interface Sums { debit: number; credit: number }
export const REVERSAL = 'journal_entry_reversal';
export const CREDIT_NOTE = 'App\\Models\\Finance\\CreditNote';
const INTER_BRANCH = 'جاري الفروع (مستحق بين الفروع)';
const NONE: Sums = { debit: 0, credit: 0 };
/** Opening and closing the year moves balances from one account to another: it is no activity. */
export const NOT_CLOSING = sql`(e.entry_type is null or e.entry_type <> 'Closing')`;
/** What a reversal cancelled carries the paper both belong to. */
export const ORIGINAL = sql`left join journal_entries o on o.id = e.reference_id and e.reference_type = ${REVERSAL}`;
export const FAR = '9999-12-31';
const CURRENT_CODE = /^1[1-4]|^10|نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/;
const CURRENT_NAME = /نقد|بنك|صندوق|عملاء|ذمم|عهد|سلف|مخزون/;

const upperFirst = (word: string) => word[0]!.toUpperCase() + word.slice(1);
const byNature = (account: Account, { debit, credit }: Sums) => (account.normal_balance === 'Debit' ? debit - credit : credit - debit);
const inIncome = (account: Account) => account.statement_impact !== 'equity_changes';
interface Balance { account_code: string; account_name: string; net_balance: number; statement_impact: string | null }

/** The statements, read from posted entries for one branch or for all: App\Services\Finance\ReportService. Made for one request, so nothing is asked twice. */
export class Books {
  private readonly kept = new Map<string, Promise<unknown>>();
  constructor(readonly scope: FinanceScope, readonly branch: bigint | null, readonly today: Day) {}

  private once<T>(key: string, load: () => Promise<T>): Promise<T> {
    if (!this.kept.has(key)) this.kept.set(key, load());
    return this.kept.get(key) as Promise<T>;
  }

  allAccounts = () => this.once('accounts', () => context().db.$queryRaw<Account[]>`select a.* from chart_of_accounts a where ${this.scope.rows('chart_of_accounts', 'a')} order by a.id`);
  accounts = async () => (await this.allAccounts()).filter((account) => account.is_active);
  private moneyBranches = () => this.once('branches', () => this.scope.moneyBranches());

  findPeriod = async (id: bigint): Promise<Period | null> => (await context().db.$queryRaw<Period[]>`select p.* from fiscal_periods p where ${this.scope.rows('fiscal_periods', 'p')} and p.id = ${id}`)[0] ?? null;
  currentPeriod = () => this.once('period', async () => (await context().db.$queryRaw<Period[]>`select p.* from fiscal_periods p where ${this.scope.rows('fiscal_periods', 'p')} and p.status = 'Open' and p.start_date <= ${this.today}::date and p.end_date >= ${this.today}::date order by p.id limit 1`)[0] ?? null);
  /** Two days given come before the period, and a company with no periods yet gets this month. */
  private async span(period: Period | null, range: Range | null): Promise<{ period: Period | null; range: Range }> {
    if (range) return { period, range };
    const found = period ?? (await this.currentPeriod());
    return { period: found, range: found ? spanOf(found) : { start: monthStart(this.today), end: monthEnd(this.today) } };
  }

  /** Posted lines up to a day, as conditions on the entry `e` and its line `l`. */
  posted = (from: Day | null, to: Day, closing = true): Sql => all(
    this.scope.rows('journal_entries', 'e'), sql`e.status = 'posted'`, sql`e.entry_date between ${from ?? '2000-01-01'}::date and ${to}::date`,
    this.branch === null ? sql`true` : sql`l.branch_id = ${this.branch}`, closing ? sql`true` : NOT_CLOSING,
  );
  private sums = (from: Day | null, to: Day, closing = true) => this.once(`sums:${from}:${to}:${closing}`, async () => {
    const rows = await context().db.$queryRaw<{ id: bigint; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`
      select l.account_id as id, sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${this.posted(from, to, closing)} group by l.account_id`;
    return new Map(rows.map((row) => [row.id, { debit: Number(row.debit), credit: Number(row.credit) }]));
  });

  private movement = (account: Account, sums: Map<bigint, Sums>) => round(byNature(account, sums.get(account.id) ?? NONE));
  /** An opening balance is kept on the account without a branch: a branch's report takes those of its own accounts, treasuries and banks. */
  private async opening(account: Account) {
    const opening = Number(account.opening_balance);
    if (!opening || this.branch === null) return opening;
    return ((await this.moneyBranches()).get(account.id) ?? account.branch_id) === this.branch ? opening : 0;
  }
  private balance = async (account: Account, sums: Map<bigint, Sums>) => round((await this.opening(account)) + this.movement(account, sums));

  async trialBalance(asked: Period | null, range: Range | null) {
    const period = range ? asked : asked ?? (await this.currentPeriod());
    const span = period ? spanOf(period) : range;
    if (!span) return { period: null, start_date: null, end_date: null, accounts: [], total_debit: 0, total_credit: 0, is_balanced: true };
    const [movement, before] = [await this.sums(span.start, span.end), await this.sums(null, addDays(span.start, -1))];
    const rows = [];
    for (const account of await this.accounts()) {
      const [net, opening] = [this.movement(account, movement), await this.balance(account, before)];
      const { debit, credit } = movement.get(account.id) ?? NONE;
      if (Math.abs(net) > 0.01 || Math.abs(opening) > 0.01) {
        rows.push({ account_code: account.account_code, account_name: account.account_name, account_type: account.account_type, opening_balance: opening, debit_balance: debit, credit_balance: credit, net_balance: round(opening + net) });
      }
    }
    let [debit, credit] = [round(sum(rows.map((row) => row.debit_balance))), round(sum(rows.map((row) => row.credit_balance)))];
    const gap = round(debit - credit);
    // Work between two branches has one side in each: the difference is owed between them, and is gone when all are read together.
    if (this.branch !== null && Math.abs(gap) >= 0.01) {
      rows.push({ account_code: '', account_name: INTER_BRANCH, account_type: 'liabilities', opening_balance: 0, debit_balance: Math.max(-gap, 0), credit_balance: Math.max(gap, 0), net_balance: gap });
      debit = credit = Math.max(debit, credit);
    }
    return { period, start_date: range?.start ?? null, end_date: range?.end ?? null, accounts: rows, total_debit: debit, total_credit: credit, is_balanced: Math.abs(debit - credit) < 0.01 };
  }

  private async ofType(type: string, sums: Map<bigint, Sums>): Promise<Balance[]> {
    const rows = [];
    for (const account of (await this.accounts()).filter((one) => one.account_type === type || one.category === upperFirst(type))) {
      const balance = await this.balance(account, sums);
      if (Math.abs(balance) > 0.01) rows.push({ account_code: account.account_code, account_name: account.account_name, net_balance: balance, statement_impact: account.statement_impact });
    }
    return rows;
  }

  async balanceSheet(asked: Period | null, day: Day | null) {
    const period = asked ?? (day ? null : await this.currentPeriod());
    const date = day ?? (period ? dayText(period.end_date) : this.today);
    const sums = await this.sums(null, date);
    const net = (rows: Balance[]) => sum(rows.map((row) => row.net_balance));
    const assets = await this.ofType('assets', sums);
    const isCurrent = (row: Balance) => CURRENT_CODE.test(`${row.account_code} `) || CURRENT_NAME.test(row.account_name);
    const liabilities = await this.ofType('liabilities', sums);
    const equity: Balance[] = await this.ofType('equity', sums);
    const [revenue, expenses] = [await this.ofType('revenue', sums), await this.ofType('expenses', sums)];
    // Income or cost whose effect is on equity is shown there by name, and stays out of the retained earnings.
    const direct = (row: Balance) => row.statement_impact === 'equity_changes';
    equity.push(...revenue.filter(direct), ...expenses.filter(direct).map((row) => ({ ...row, net_balance: -row.net_balance })));
    // A branch's report has its line between the branches for this.
    const difference = this.branch === null ? round(sum((await this.accounts()).map((account) => (account.normal_balance === 'Debit' ? 1 : -1) * Number(account.opening_balance)))) : 0;
    if (Math.abs(difference) > 0.01) equity.push({ account_code: '', account_name: 'فرق الأرصدة الافتتاحية', net_balance: difference, statement_impact: 'balance_sheet' });
    const income = net(revenue.filter((row) => !direct(row))) - net(expenses.filter((row) => !direct(row)));
    const [totalAssets, totalLiabilities] = [net(assets), net(liabilities)];
    let totalEquity = net(equity) + income;
    const gap = round(totalAssets - totalLiabilities - totalEquity);
    if (this.branch !== null && Math.abs(gap) >= 0.01) {
      equity.push({ account_code: '', account_name: INTER_BRANCH, net_balance: gap, statement_impact: 'balance_sheet' });
      totalEquity += gap;
    }
    return {
      date, period,
      assets: { current: assets.filter(isCurrent), fixed: assets.filter((row) => !isCurrent(row)), total: totalAssets },
      liabilities: { current: liabilities, total: totalLiabilities },
      equity: { accounts: equity, retained_earnings: income, total: totalEquity },
      total_liabilities_equity: totalLiabilities + totalEquity, is_balanced: Math.abs(totalAssets - (totalLiabilities + totalEquity)) < 0.01,
    };
  }

  async incomeStatement(asked: Period | null, given: Range | null, trend = true) {
    const { period, range: { start, end } } = await this.span(asked, given);
    const sums = await this.sums(start, end, false);
    const accounts = (await this.accounts()).filter(inIncome);
    const side = (type: string, category: string) => accounts.filter((account) => account.account_type === type || account.category === category);
    const [earning, spending] = [side('revenue', 'Revenue'), side('expenses', 'Expense')];
    // A negative cost has a credit balance, as after a reversal or stock found in a count: it lowers the costs.
    const items = (list: Account[]) => list.map((account) => ({ account_code: account.account_code, account_name: account.account_name, amount: this.movement(account, sums) })).filter(({ amount }) => Math.abs(amount) > 0.01);
    const [revenue, expenses] = [items(earning), items(spending)];
    const [totalRevenue, totalExpenses] = [sum(revenue.map((row) => row.amount)), sum(expenses.map((row) => row.amount))];
    const net = totalRevenue - totalExpenses;
    return {
      period, start_date: start, end_date: end, revenue: { items: revenue, total: totalRevenue }, expenses: { items: expenses, total: totalExpenses },
      net_income: net, gross_profit: totalRevenue, operating_income: net, monthly_trend: trend ? await this.trend(earning, spending, { start, end }) : [],
    };
  }
  private async trend(earning: Account[], spending: Account[], { start, end }: Range) {
    if (!earning.length && !spending.length) return [];
    const rows = await context().db.$queryRaw<{ id: bigint; month: string; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`
      select l.account_id as id, to_char(e.entry_date, 'YYYY-MM') as month, sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${this.posted(start, end, false)} group by 1, 2`;
    const total = (accounts: Account[], month: string) => {
      const known = new Map(accounts.map((account) => [account.id, account]));
      return round(sum(rows.filter((row) => row.month === month && known.has(row.id)).map((row) => byNature(known.get(row.id)!, { debit: Number(row.debit), credit: Number(row.credit) }))));
    };
    const months = [];
    for (let first = monthStart(start); first <= end; first = monthStart(first, 1)) {
      const month = first.slice(0, 7);
      const [revenue, expenses] = [total(earning, month), total(spending, month)];
      months.push({ month, label: `${month.slice(5)}/${month.slice(0, 4)}`, revenue, expenses, net: round(revenue - expenses) });
    }
    return months;
  }

  /** Cash, treasury and bank accounts. */
  cashAccounts = async () => (await this.accounts()).filter((account) => account.account_type === 'assets' && (account.account_code.startsWith('11') || /نقدية|صندوق|بنك/.test(account.account_name)));
  private async cashAt(day: Day) {
    const sums = await this.sums(null, day);
    return round(sum(await Promise.all((await this.cashAccounts()).map((account) => this.balance(account, sums)))));
  }
  /** What the accounts of one kind of activity moved, credit less debit: money in is positive. */
  private async activity(kind: string, { start, end }: Range) {
    const cash = new Set((await this.cashAccounts()).map((account) => account.id));
    const sums = await this.sums(start, end, false);
    return (await this.accounts()).filter((account) => account.activity_type === kind && !cash.has(account.id) && sums.has(account.id))
      .map((account) => ({ type: account.account_type, amount: round(sums.get(account.id)!.credit - sums.get(account.id)!.debit) }));
  }
  async cashFlow(asked: Period | null, given: Range | null) {
    const { period, range } = await this.span(asked, given);
    const moved = (rows: { amount: number }[], keep: (amount: number) => boolean = () => true) => sum(rows.map((row) => row.amount).filter(keep));
    const [into, out] = [(amount: number) => amount > 0, (amount: number) => amount < 0];
    const [investing, financing, other] = [await this.activity('investing', range), await this.activity('financing', range), moved(await this.activity('other', range))];
    const loans = financing.filter((row) => row.type !== 'equity');
    // The closing figure is the real cash balance; operations are the change that nothing else explains.
    const [opening, closing] = [await this.cashAt(addDays(range.start, -1)), await this.cashAt(range.end)];
    return {
      period, start_date: range.start, end_date: range.end, opening_balance: opening,
      operating_activities: { net_income: (await this.incomeStatement(period, range, false)).net_income, adjustments: [], net: closing - opening - moved(investing) - moved(financing) - other },
      investing_activities: { purchases: Math.abs(moved(investing, out)), sales: moved(investing, into), net: moved(investing) },
      financing_activities: { loans: moved(loans, into), repayments: Math.abs(moved(loans, out)), equity: moved(financing.filter((row) => row.type === 'equity')), net: moved(financing) },
      other_activities: { net: other }, net_change: closing - opening, closing_balance: closing,
    };
  }

  /** Every branch beside the others, and all together: activity from the days asked for, balances at their end. */
  async branchPerformance({ start, end }: Range) {
    const { db } = context();
    const accounts = new Map((await this.accounts()).map((account) => [account.id, account]));
    const cash = new Set((await this.cashAccounts()).map((account) => account.id));
    const empty = { revenue: 0, expenses: 0, net: 0, cash: 0, receivable: 0, payable: 0 };
    type Figure = keyof typeof empty;
    const rows = new Map<bigint, typeof empty>();
    const add = (branch: bigint | null, key: Figure, amount: number) => { const row = rows.get(branch ?? 0n) ?? { ...empty }; row[key] += amount; rows.set(branch ?? 0n, row); };
    const kind = (account: Account): Figure | null => (cash.has(account.id) ? 'cash' : account.account_type === 'assets' && account.account_code.startsWith('1200') ? 'receivable' : account.account_type === 'liabilities' && account.account_code.startsWith('2100') ? 'payable' : null);
    const read = (from: Day | null) => db.$queryRaw<{ branch_id: bigint | null; account_id: bigint; debit: Prisma.Decimal; credit: Prisma.Decimal }[]>`
      select l.branch_id, l.account_id, sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${this.posted(from, end, from === null)} group by 1, 2 order by 1, 2`;
    for (const activity of [true, false]) {
      for (const row of await read(activity ? start : null)) {
        const account = accounts.get(row.account_id);
        const key = !account ? null : !activity ? kind(account) : ['revenue', 'expenses'].includes(account.account_type) && inIncome(account) ? (account.account_type as Figure) : null;
        if (account && key) add(row.branch_id, key, byNature(account, { debit: Number(row.debit), credit: Number(row.credit) }));
      }
    }
    for (const account of accounts.values()) {
      const key = Number(account.opening_balance) ? kind(account) : null;
      const branch = (await this.moneyBranches()).get(account.id) ?? null;
      if (key && (this.branch === null || branch === this.branch)) add(branch, key, Number(account.opening_balance));
    }
    const names = await db.$queryRaw<{ id: bigint; name: string }[]>`select b.id, b.name from branches b where ${this.scope.rows('branches', 'b')} ${this.branch === null ? Prisma.empty : sql`and b.id = ${this.branch}`} order by b.name`;
    const shown = new Map(names.map((row) => [row.id, row.name]));
    if (rows.has(0n)) shown.set(0n, 'بدون فرع');
    for (const id of rows.keys()) if (!shown.has(id)) shown.set(id, 'فرع محذوف');
    const result = [...shown].map(([id, name]) => {
      const row = rows.get(id) ?? empty;
      return { id: id || null, name, ...(Object.fromEntries(Object.entries({ ...row, net: row.revenue - row.expenses }).map(([key, value]) => [key, round(value)])) as typeof empty) };
    });
    return { rows: result, total: Object.fromEntries((Object.keys(empty) as Figure[]).map((key) => [key, round(sum(result.map((row) => row[key])))])) };
  }

  /** One account, or all under it, line by line with a running balance. Null when it cannot be read. */
  async generalLedger(accountId: bigint, asked: Period | null, given: Range | null, analysisId: bigint | null, filters: { cost_center_id: bigint | null; supplier_id: bigint | null; client_id: bigint | null }) {
    const { db } = context();
    const chart = await this.allAccounts();
    const account = chart.find((one) => one.id === accountId);
    const period = asked ?? (given ? null : await this.currentPeriod());
    const range = period ? spanOf(period) : given;
    if (!account || !range) return null;
    const analyses = analysisId === null ? [] : await db.account_analyses.findMany({ where: { account_id: accountId, OR: [{ id: analysisId }, { parent_id: analysisId }] } });
    const analysis = analyses.find((one) => one.id === analysisId);
    if (analysisId !== null && !analysis) return null;
    const parent = analysis?.parent_id ? await db.account_analyses.findUnique({ where: { id: analysis.parent_id } }) : null;
    const family = new Map([[account.id, account]]);
    for (const id of family.keys()) for (const child of chart) if (child.parent_account_id === id) family.set(child.id, child);
    const { cost_center_id: center, supplier_id: supplier, client_id: client } = filters;
    const narrowed = all(
      inList(sql`l.account_id`, [...family.keys()]), analysis ? inList(sql`l.analysis_id`, analyses.map((one) => one.id)) : sql`true`, center === null ? sql`true` : sql`l.cost_center_id = ${center}`,
      // The supplier may be named on another line of the same entry, against a cost or cash.
      supplier === null ? sql`true` : any(sql`l.supplier_id = ${supplier}`, sql`l.supplier_id is null and e.id in (select journal_entry_id from journal_entry_lines where supplier_id = ${supplier})`),
      client === null ? sql`true` : this.ofClient(client),
    );
    const lines = await db.$queryRaw<{ entry_id: bigint; entry_date: Date; entry_number: string; about: string; description: string | null; debit_amount: Prisma.Decimal; credit_amount: Prisma.Decimal; account_id: bigint }[]>`
      select e.id as entry_id, e.entry_date, e.entry_number, e.description as about, l.description, l.debit_amount, l.credit_amount, l.account_id from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id
      where ${this.posted(range.start, range.end)} and ${narrowed} order by e.entry_date, e.id, l.id`;
    const [before] = await db.$queryRaw<{ debit: Prisma.Decimal | null; credit: Prisma.Decimal | null }[]>`
      select sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${this.posted(null, addDays(range.start, -1))} and ${narrowed}`;
    // An account's opening balance is not split between its analyses or parties: with one of those it comes from earlier entries only.
    let opening = byNature(account, { debit: Number(before?.debit ?? 0), credit: Number(before?.credit ?? 0) });
    if (!analysis && center === null && supplier === null && client === null) for (const one of family.values()) opening += (one.normal_balance === account.normal_balance ? 1 : -1) * (await this.opening(one));
    const methods = await paymentMethods(lines.map((line) => line.entry_id));
    let running = opening;
    const entries = lines.map((line) => {
      const [debit, credit] = [Number(line.debit_amount), Number(line.credit_amount)];
      running += byNature(account, { debit, credit });
      const own = family.get(line.account_id)!;
      return {
        entry_id: line.entry_id, date: dayText(line.entry_date), entry_number: line.entry_number, description: line.description || line.about, account: line.account_id === accountId ? null : `${own.account_code} ${own.account_name}`,
        payment_method: methods.get(line.entry_id) ?? null, debit, credit, balance: round(running),
      };
    });
    return {
      account: { id: account.id, account_code: account.account_code, account_name: account.account_name, account_type: account.account_type, normal_balance: account.normal_balance },
      analysis_label: analysis ? (parent ? `${parent.name} › ${analysis.name}` : analysis.name) : null, period, start_date: range.start, end_date: range.end, opening_balance: round(opening), entries,
      total_debit: round(sum(entries.map((entry) => entry.debit))), total_credit: round(sum(entries.map((entry) => entry.credit))), closing_balance: round(running),
    };
  }
  /** Opening balance, movement and balance of every account, stopped ones too, for the chart. */
  async accountBalances() {
    const sums = await this.sums(null, FAR);
    return new Map(await Promise.all((await this.allAccounts()).map(async (account) => {
      const [opening, { debit, credit }] = [await this.opening(account), sums.get(account.id) ?? NONE];
      return [account.id, { opening, debit, credit, balance: round(opening + this.signed(account, debit - credit)) }] as const;
    })));
  }
  private signed = (account: Account, net: number) => (['assets', 'expenses'].includes(account.account_type) ? net : -net);

  /** Whose balance an account's is: by project for income and costs, by supplier or client for what is owed. */
  async subledger(account: Account): Promise<{ title: string; rows: { name: string; amount: number }[] } | null> {
    const result = ['revenue', 'expenses'].includes(account.account_type);
    if (!result && (!['assets', 'liabilities'].includes(account.account_type) || (await this.cashAccounts()).some((cash) => cash.id === account.id))) return null;
    const { db } = context();
    const lines = sql`from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id ${ORIGINAL}`;
    const where = sql`where ${this.posted(null, FAR)} and l.account_id = ${account.id}`;
    const suppliers = !result && (await db.$queryRaw<unknown[]>`select 1 ${lines} ${where} and l.supplier_id is not null limit 1`).length > 0;
    // The client of an automatic entry is on its paper, and a reversal follows the entry it cancels.
    const papers = result || suppliers ? [] : [['invoice', 'invoices'], ['payment', 'payments'], [CREDIT_NOTE, 'credit_notes'], ['progress_claim', 'progress_claims'], ['progress_claim_retention', 'progress_claims']];
    const party = result ? sql`l.cost_center_id` : suppliers ? sql`l.supplier_id` : sql`coalesce(${Prisma.join([sql`l.client_id`, ...papers.map(([type, table]) => sql`(select d.client_id from ${Prisma.raw(table!)} d where d.id = coalesce(o.reference_id, e.reference_id) and coalesce(o.reference_type, e.reference_type) = ${type})`)])})`;
    const rows = await db.$queryRaw<{ name: string | null; net: Prisma.Decimal }[]>`select n.name, p.net from (select party, sum(net) as net from (select ${party} as party, l.debit_amount - l.credit_amount as net ${lines} ${where}) x group by 1) p
      left join ${Prisma.raw(result ? 'cost_centers' : suppliers ? 'suppliers' : 'clients')} n on n.id = p.party order by n.id`;
    if (!rows.some((row) => row.name !== null)) return null;
    const named = rows.flatMap((row) => (row.name === null ? [] : [{ name: row.name, amount: round(this.signed(account, Number(row.net))) }])).filter((row) => Math.abs(row.amount) >= 0.01).sort((a, b) => b.amount - a.amount);
    const rest = round(((await this.accountBalances()).get(account.id)?.balance ?? 0) - sum(named.map((row) => row.amount)));
    return { title: result ? 'حسب المشروع ومركز التكلفة' : 'الأستاذ المساعد', rows: Math.abs(rest) >= 0.01 ? [...named, { name: 'رصيد افتتاحي أو غير محدد', amount: rest }] : named };
  }
  async analyses(account: Account) {
    const rows = await context().db.$queryRaw<{ id: bigint; parent_id: bigint | null; name: string; net: Prisma.Decimal | null }[]>`select t.id, t.parent_id, t.name, m.net from account_analyses t left join (
      select l.analysis_id, sum(l.debit_amount - l.credit_amount) as net from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id where ${this.posted(null, FAR)} and l.account_id = ${account.id} group by 1) m on m.analysis_id = t.id
      where ${this.scope.rows('account_analyses', 't')} and t.account_id = ${account.id} order by t.name, t.id`;
    return rows.map(({ net, ...row }) => ({ ...row, amount: round(this.signed(account, Number(net ?? 0))) }));
  }

  /** A client's lines: named on the line, from one of their papers or its reversal, or on the center of one of their projects. */
  private ofClient(client: bigint): Sql {
    const paper = (entry: Sql) => any(...[['invoice', 'invoices'], ['payment', 'payments'], [CREDIT_NOTE, 'credit_notes']].map(([type, table]) => sql`${entry}.reference_type = ${type} and ${entry}.reference_id in (select id from ${Prisma.raw(table!)} where client_id = ${client})`));
    return any(
      sql`l.client_id = ${client}`, paper(sql`e`), sql`e.reference_type = ${REVERSAL} and e.reference_id in (select d.id from journal_entries d where ${paper(sql`d`)})`,
      sql`l.cost_center_id in (select c.id from cost_centers c join projects p on p.id = c.project_id where p.client_id = ${client})`,
    );
  }
}

export const spanOf = (period: Period): Range => ({ start: dayText(period.start_date), end: dayText(period.end_date) });

const METHOD_TABLES: Record<string, string> = {
  payment: 'payments', expense: 'expenses', expense_payment: 'expenses', liability_payment: 'liability_payments', supplier_payment: 'supplier_payments', client_file_invoice_payment: 'client_file_invoice_payments', salary: 'salaries',
  petty_cash: 'petty_cashes', salary_advance_request: 'salary_advance_requests', trip: 'trips', 'App\\Models\\Custody': 'custodies', 'App\\Models\\CustodyExpense': 'custody_expenses',
};
export const METHODS: Record<string, string> = { cash: 'نقدي', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', credit_card: 'بطاقة ائتمانية', cheque: 'شيك', online: 'دفع إلكتروني', custody: 'على العهدة', other: 'أخرى' };
/** How each entry was paid, from the paper behind it. */
export async function paymentMethods(entryIds: bigint[]): Promise<Map<bigint, string>> {
  const { db } = context();
  const found = new Map<bigint, string>();
  if (!entryIds.length) return found;
  const sources = await db.$queryRaw<{ id: bigint; type: string | null; paper: bigint | null; narration: string | null }[]>`
    select e.id, case when e.reference_type = ${REVERSAL} then o.reference_type else e.reference_type end as type, case when e.reference_type = ${REVERSAL} then o.reference_id else e.reference_id end as paper,
      case when e.reference_type = ${REVERSAL} then o.narration else e.narration end as narration from journal_entries e ${ORIGINAL} where e.id in (${Prisma.join([...new Set(entryIds)])})`;
  const methods = new Map<string, string | null>();
  for (const [type, table] of Object.entries(METHOD_TABLES)) {
    const papers = sources.flatMap((source) => (source.type === type && source.paper !== null ? [source.paper] : []));
    if (!papers.length) continue;
    for (const row of await db.$queryRaw<{ id: bigint; payment_method: string | null }[]>`select id, payment_method::text from ${Prisma.raw(table)} where id in (${Prisma.join(papers)})`) methods.set(`${type}:${row.id}`, row.payment_method);
  }
  for (const { id, type, paper, narration } of sources) {
    // Settling a custody spends it: no new money is paid.
    const method = narration === 'قيد تلقائي من تسوية العهدة' ? 'custody' : type === 'cheque' ? 'cheque' : methods.get(`${type}:${paper}`) ?? (type === 'petty_cash' ? 'cash' : null);
    if (method) found.set(id, METHODS[method] ?? method);
  }
  return found;
}
