import { Injectable, Logger } from '@nestjs/common';
import { chart_of_accounts, fiscal_periods, journal_entries, Prisma } from '@prisma/client';
import { ActivityService } from '../../common/activity.service';
import { currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { round, sum } from '../../common/numbers';
import { setting } from '../../common/settings';
import { all, ClientScope } from '../clients/client-scope';
import type { Tx, Work } from '../clients/records.service';

const { sql } = Prisma;
const ENTRY = 'App\\Models\\Finance\\JournalEntry';
const PERIOD = 'App\\Models\\Finance\\FiscalPeriod';
const ACCOUNT = 'App\\Models\\Finance\\ChartOfAccount';
const REVERSAL = 'journal_entry_reversal';
const DEBIT_TYPES = ['assets', 'expenses'];

/** The operation is not allowed as things stand. The screen that asked decides which field shows it, as with Laravel's InvalidArgumentException. */
export class Rejected extends Error {}

export type AccountType = 'assets' | 'liabilities' | 'expenses';
type Account = chart_of_accounts;
/** `center` undefined takes the document's own center; null means none. */
export interface Line { account: bigint; description: string; debit: number; credit: number; center?: bigint | null; supplier?: bigint | null }
/** What says which branch a document belongs to. */
export interface Source { cost_center_id?: bigint | null; project_id?: bigint | null; client_id?: bigint | null; user_id?: bigint | null; created_by?: bigint | null }
export interface EntryData { tenantId: bigint | null; date?: Date; description: string; narration: string; reference: [type: string, id: bigint]; source?: Source; createdBy?: bigint }

const pounds = (value: number) => value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/** Day 0 is the last day of the month before. */
const monthStart = (year: number, month: number, day = 1) => new Date(Date.UTC(year, month, day));

/** Journal entries of documents: App\Services\Finance\JournalEntryService. An entry is written and posted together, inside the document's own transaction. */
@Injectable()
export class LedgerService {
  private readonly log = new Logger('Ledger');

  constructor(private readonly scope: ClientScope, private readonly activity: ActivityService) {}

  private now = () => this.scope.now();
  private today = () => new Date(dayText(this.now()));
  private audit = ({ after }: Work, row: Parameters<ActivityService['audit']>[0]) => after.push(() => this.activity.audit(row));
  private own = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };

  // Accounts

  /** The first account with this code: the company's own, else one shared by all. */
  async account(tx: Tx, tenantId: bigint | null, type: AccountType, ...codes: string[]): Promise<Account | null> {
    const tenant = tenantId ?? currentUser().tenantId;
    for (const owner of tenant === null ? [{}] : [{ tenant_id: tenant }, { tenant_id: null }]) {
      for (const code of codes) {
        const found = await tx.chart_of_accounts.findFirst({ where: { ...owner, deleted_at: null, account_type: type, account_code: { startsWith: code } }, orderBy: { account_code: 'asc' } });
        if (found) return found;
      }
    }
    return null;
  }
  async needAccount(tx: Tx, tenantId: bigint | null, type: AccountType, code: string, label: string): Promise<Account> {
    const found = await this.account(tx, tenantId, type, code);
    if (!found) throw new Rejected(`يجب إعداد حساب ${label} (${code}) في دليل الحسابات`);
    return found;
  }
  cashAccount = (tx: Tx, tenantId: bigint | null) => this.account(tx, tenantId, 'assets', '1100', '1000');

  /** Books opened before the system used this account get it on first use. */
  async accountOrCreate(work: Work, tenantId: bigint | null, type: 'assets' | 'expenses', code: string, name: string): Promise<Account> {
    const { tx } = work;
    const found = await this.account(tx, tenantId, type, code);
    if (found) return found;
    if (await tx.chart_of_accounts.count({ where: { account_code: code } })) throw new Rejected(`يجب إعداد حساب ${name} (${code}) في دليل الحسابات`);
    const now = this.now();
    const account = await tx.chart_of_accounts.create({ data: {
      tenant_id: tenantId, account_code: code, account_name: name, account_type: type, normal_balance: 'Debit', is_active: true, activity_type: 'operating',
      statement_impact: type === 'expenses' ? 'income_statement' : 'balance_sheet', accepts_costs: type === 'expenses', created_at: now, updated_at: now,
    } });
    this.audit(work, { type: ACCOUNT, id: account.id, action: 'created', after: { account_code: code, account_name: name, account_type: type, parent_account_id: null, branch_id: null, opening_balance: '0.00' }, description: `إضافة حساب (${code} ${name})` });
    return account;
  }

  // Cost centers

  centerOfProject = async (tx: Tx, projectId: bigint | null | undefined) => (projectId ? (await tx.cost_centers.findFirst({ where: { project_id: projectId, deleted_at: null }, select: { id: true } }))?.id ?? null : null);
  /** The center of the client's only project. With none or several there is no guessing. */
  async centerOfClient(tx: Tx, clientId: bigint | null) {
    if (clientId === null) return null;
    const projects = await tx.projects.findMany({ where: { ...this.own(), client_id: clientId, deleted_at: null }, take: 2, select: { id: true } });
    return projects.length === 1 ? this.centerOfProject(tx, projects[0]!.id) : null;
  }

  // Branches: App\Support\FinanceBranch

  private async branchIn(tx: Tx, table: 'cost_centers' | 'projects' | 'clients' | 'users', id: bigint | null | undefined): Promise<bigint | null> {
    if (!id) return null;
    const model = tx[table] as unknown as { findUnique(args: object): Promise<{ branch_id: bigint | null } | null> };
    return (await model.findUnique({ where: { id }, select: { branch_id: true } }))?.branch_id ?? null;
  }
  private branchOf = async (tx: Tx, source: Source) => (await this.branchIn(tx, 'cost_centers', source.cost_center_id)) ?? (await this.branchIn(tx, 'projects', source.project_id))
    ?? (await this.branchIn(tx, 'clients', source.client_id)) ?? (await this.branchIn(tx, 'users', source.user_id)) ?? this.branchIn(tx, 'users', source.created_by);
  /** An account's branch is its treasury's or bank's, unless several share it, else its own. */
  private async branchOfAccount(tx: Tx, account: Account): Promise<bigint | null> {
    const banks = await tx.bank_accounts.findMany({ where: { account_id: account.id, deleted_at: null }, distinct: ['branch_id'], select: { branch_id: true } });
    return (banks.length === 1 ? banks[0]!.branch_id : null) ?? account.branch_id;
  }

  // Periods

  private async periodOf(tx: Tx, day: Date): Promise<fiscal_periods | null> {
    const covering = (owner: object) => tx.fiscal_periods.findFirst({ where: { ...owner, start_date: { lte: day }, end_date: { gte: day } }, orderBy: { id: 'asc' } });
    return (await covering(this.own())) ?? covering({ tenant_id: null });
  }
  /** The first entry of a new year opens that year's twelve periods. Other years are opened on the periods screen. */
  private async periodForPosting(work: Work, day: Date): Promise<fiscal_periods | null> {
    const { tx } = work;
    const found = await this.periodOf(tx, day);
    if (found) return found;
    const now = this.now();
    const first = Math.min(12, Math.max(1, Math.trunc(Number(await setting('accounting.fiscal_year_start_month')) || 0)));
    const start = monthStart(now.getUTCFullYear(), now.getUTCMonth() - ((now.getUTCMonth() + 1 - first + 12) % 12));
    const [year, month] = [start.getUTCFullYear(), start.getUTCMonth()];
    const end = monthStart(year, month + 12);
    if (day < start || day >= end || (await tx.fiscal_periods.count({ where: { ...this.own(), start_date: { lt: end }, end_date: { gte: start } } }))) return null;
    for (let number = 1; number <= 12; number++) {
      const from = monthStart(year, month + number - 1);
      const period = await tx.fiscal_periods.create({ data: {
        ...this.own(), fiscal_year: year, period_number: number, period_name: from.toLocaleString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' }),
        start_date: from, end_date: monthStart(year, month + number, 0), status: 'Open', created_at: now, updated_at: now,
      } });
      const { closed_by: _b, closed_at: _a, notes: _n, ...opened } = period;
      this.audit(work, { type: PERIOD, id: period.id, action: 'created', after: this.plain(opened), description: `تم إنشاء فترة محاسبية: ${period.period_name}` });
    }
    work.after.push(async () => { for (const key of ['fiscal_periods_list', `fiscal_periods_list_${currentUser().tenantId ?? 'global'}`]) await web().cache.forget(key); });
    return this.periodOf(tx, day);
  }
  /** Refuses a paper that would post itself on a day that has no open period, and names the paper's own field. */
  assertOpen = async (work: Work, day: Date, field: string) => { this.open(await this.periodForPosting(work, day), day, field); };
  /** A paper dated in a closed period is not deleted. */
  async assertNotClosed(tx: Tx, day: Date) {
    const period = await this.periodOf(tx, day);
    if (period?.status === 'Closed') this.open(period, day);
  }
  private open(period: fiscal_periods | null, day: Date, field = 'error'): fiscal_periods {
    if (!period) throw new ValidationError({ [field]: [`لا يمكن الحفظ: لا توجد فترة محاسبية تغطي التاريخ ${dayText(day)}. أنشئ فترات السنة من شاشة الفترات المالية`] });
    if (period.status === 'Closed') throw new ValidationError({ [field]: [`لا يمكن الحفظ: الفترة المحاسبية (${period.period_name}) مغلقة. أعد فتحها من شاشة الفترات المالية (بصلاحية إعادة الفتح)`] });
    return period;
  }

  // Entries

  private plain = (row: object) => this.scope.plain(row);

  /** shortcut: the last number plus one, as Laravel does; two entries in the same instant collide on the unique index and one fails. Use a counter when that shows. */
  private async nextNumber(tx: Tx): Promise<string> {
    const prefix = `JE-${dayText(this.now()).slice(0, 7).replace('-', '')}-`;
    const [last] = await tx.$queryRaw<{ entry_number: string }[]>`select entry_number from journal_entries where entry_number like ${`${prefix}%`} order by length(entry_number) desc, entry_number desc limit 1`;
    return prefix + String((last ? parseInt(last.entry_number.slice(prefix.length), 10) || 0 : 0) + 1).padStart(4, '0');
  }

  /** Posted entries of a document that were not reversed. */
  live = (tx: Tx, [type, id]: [string, bigint]) => tx.$queryRaw<journal_entries[]>`select * from journal_entries e where ${this.owned('e')} and e.reference_type = ${type} and e.reference_id = ${id} and e.status = 'posted'
    and not exists (select 1 from journal_entries r where ${this.owned('r')} and r.reference_type = ${REVERSAL} and r.status = 'posted' and r.reference_id = e.id) order by e.id`;
  private owned = (table: string) => this.scope.own(table);

  /** Writes a balanced entry and posts it. */
  async book(work: Work, data: EntryData, lines: Line[], center: bigint | null = null): Promise<void> {
    const { tx } = work;
    const { id: userId, tenantId } = currentUser();
    const day = new Date(dayText(data.date ?? this.now()));
    const period = await this.periodForPosting(work, day);
    const first = center ?? lines[0]?.center ?? null;
    const createdBy = data.createdBy ?? userId;
    const branch = (await this.branchIn(tx, 'cost_centers', first)) ?? (data.source ? await this.branchOf(tx, data.source) : null) ?? (await this.branchIn(tx, 'users', createdBy));
    const accounts = new Map<bigint, Account>();
    const rows = [];
    for (const [index, line] of lines.entries()) {
      const account = await tx.chart_of_accounts.findUniqueOrThrow({ where: { id: line.account } });
      accounts.set(account.id, account);
      const own = line.center !== undefined ? line.center : account.cost_center_policy === 'not_accepted' ? null : center;
      const wrong = account.cost_center_policy === 'required' && own === null ? 'مركز التكلفة إلزامي' : account.cost_center_policy === 'not_accepted' && own !== null ? 'لا يقبل مركز تكلفة' : null;
      if (wrong) throw new ValidationError({ lines: [`الحساب ${account.account_code} - ${account.account_name}: ${wrong}`] });
      rows.push({
        account_id: account.id, description: line.description, debit_amount: line.debit, credit_amount: line.credit, line_order: index + 1, cost_center_id: own, supplier_id: line.supplier ?? null,
        branch_id: (await this.branchOfAccount(tx, account)) ?? (await this.branchIn(tx, 'cost_centers', own)) ?? branch,
      });
    }
    if (!period) throw new Rejected('لا توجد فترة محاسبية تغطي تاريخ القيد');
    for (const account of accounts.values()) {
      const own = rows.filter((row) => row.account_id === account.id);
      await this.ensureCash(tx, account, sum(own.map((row) => row.credit_amount)) - sum(own.map((row) => row.debit_amount)), day);
    }
    await this.post(work, {
      tenant_id: data.tenantId ?? tenantId ?? period.tenant_id, entry_date: day, description: data.description, narration: data.narration, entry_type: 'Adjustment', reference_type: data.reference[0], reference_id: data.reference[1], created_by: createdBy, branch_id: branch,
    }, rows, this.open(period, day));
  }

  /** Cancels a posted entry with its mirror, dated today, or on the entry's own day when a document is corrected and that period is open. */
  async reverse(work: Work, entry: journal_entries, onOriginalDate = false): Promise<void> {
    const { tx } = work;
    const original = await this.periodOf(tx, entry.entry_date);
    if (entry.entry_type !== 'Closing' && original?.status === 'Closed') this.open(original, entry.entry_date);
    const day = onOriginalDate && original?.status === 'Open' ? entry.entry_date : this.today();
    const period = (await this.periodForPosting(work, day)) ?? (entry.fiscal_period_id ? await tx.fiscal_periods.findUnique({ where: { id: entry.fiscal_period_id } }) : null);
    const lines = await tx.journal_entry_lines.findMany({ where: { journal_entry_id: entry.id }, orderBy: [{ line_order: 'asc' }, { id: 'asc' }] });
    await this.post(work, {
      tenant_id: entry.tenant_id, entry_date: day, description: `عكس قيد: ${entry.description}`, narration: `عكس القيد رقم: ${entry.entry_number}`, reference_type: REVERSAL, reference_id: entry.id, created_by: currentUser().id, branch_id: entry.branch_id,
    }, lines.map((line) => ({
      account_id: line.account_id, description: line.description, debit_amount: line.credit_amount, credit_amount: line.debit_amount, notes: `عكس: ${line.notes ?? ''}`, line_order: line.line_order, cost_center_id: line.cost_center_id, branch_id: line.branch_id,
      analysis_id: line.analysis_id, supplier_id: line.supplier_id, client_id: line.client_id,
    })), this.open(period, day));
  }
  async reverseLive(work: Work, reference: [string, bigint], onOriginalDate = false) {
    for (const entry of await this.live(work.tx, reference)) await this.reverse(work, entry, onOriginalDate);
  }

  /** The draft and the posting are one step here, so the audit trail has one row for each, without Laravel's rows for totals still being added up. */
  private async post(work: Work, data: Omit<Prisma.journal_entriesUncheckedCreateInput, 'entry_number'>, lines: Omit<Prisma.journal_entry_linesUncheckedCreateInput, 'journal_entry_id'>[], period: fiscal_periods) {
    const { tx } = work;
    const now = this.now();
    const [debit, credit] = [round(sum(lines.map((line) => line.debit_amount))), round(sum(lines.map((line) => line.credit_amount)))];
    if (debit !== credit) throw new Rejected('لا يمكن ترحيل قيد غير متوازن');
    const { id: userId } = currentUser();
    const entry = await tx.journal_entries.create({ data: {
      ...data, entry_number: await this.nextNumber(tx), status: 'posted', total_debit: debit, total_credit: credit, fiscal_period_id: period.id, posted_by: data.created_by ?? userId, posted_at: now, created_at: now, updated_at: now,
    } });
    await tx.journal_entry_lines.createMany({ data: lines.map((line) => ({ ...line, journal_entry_id: entry.id, created_at: now, updated_at: now })) });
    // Always in the same order, so that two entries never wait for each other.
    for (const line of [...lines].sort((a, b) => (a.account_id < b.account_id ? -1 : 1))) await this.move(tx, BigInt(line.account_id), period, round(Number(line.debit_amount)), round(Number(line.credit_amount)), now);
    const { total_debit: _d, total_credit: _c, posted_by: _p, posted_at: _t, approved_by: _a, approved_at: _w, entry_type: _y, ...drafted } = entry;
    this.audit(work, { type: ENTRY, id: entry.id, action: 'created', after: { ...this.plain({ ...drafted, ...(data.entry_type && { entry_type: data.entry_type }), status: 'draft' }), entry_date: dayText(entry.entry_date) }, description: `تم إنشاء قيد محاسبي: ${entry.entry_number}` });
    this.audit(work, { type: ENTRY, id: entry.id, action: 'updated', before: { status: 'draft' }, after: { status: 'posted', posted_by: Number(entry.posted_by) }, description: 'تغيير الحالة من draft إلى posted - تم ترحيل القيد' });
  }

  /** Adds a line to the account, to its balance in the period, and to the bank or treasury that follows it. */
  private async move(tx: Tx, accountId: bigint, period: fiscal_periods, debit: number, credit: number, now: Date) {
    const net = round(debit - credit);
    const key = await tx.chart_of_accounts.findUniqueOrThrow({ where: { id: accountId } });
    const account = await tx.chart_of_accounts.update({ where: { id: accountId }, data: { ...(net && { current_balance: { increment: DEBIT_TYPES.includes(key.account_type) ? net : -net }, updated_at: now }) } });
    const own = account.normal_balance === 'Debit' ? net : -net;
    const changes = { debit_balance: { increment: debit }, credit_balance: { increment: credit }, net_balance: { increment: own }, updated_at: now };
    const where = { account_id_fiscal_period_id: { account_id: accountId, fiscal_period_id: period.id } };
    const balance = await tx.account_balances.findUnique({ where });
    if (balance) await tx.account_balances.update({ where, data: { ...changes, tenant_id: balance.tenant_id ?? period.tenant_id } });
    else await tx.account_balances.create({ data: { account_id: accountId, fiscal_period_id: period.id, tenant_id: period.tenant_id, debit_balance: debit, credit_balance: credit, net_balance: own, created_at: now, updated_at: now } });
    if (!net) return;
    // An account shared by several banks cannot say which of them moved.
    const banks = await tx.bank_accounts.findMany({ where: { account_id: accountId, deleted_at: null, ...this.visibleBank() } });
    if (banks.length === 1) await tx.bank_accounts.update({ where: { id: banks[0]!.id }, data: { balance: round(Number(account.current_balance) + (Number(account.opening_balance) ? 0 : Number(banks[0]!.opening_balance))), updated_at: now } });
  }
  private visibleBank = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] }; };

  /** Cash never goes below zero, on the day or on any later one. A bank may be overdrawn. */
  private async ensureCash(tx: Tx, account: Account, amount: number, day: Date) {
    if (amount < 0.01) return;
    const money = await tx.bank_accounts.findMany({ where: { account_id: account.id, deleted_at: null, status: { not: 'closed' }, ...this.visibleBank() }, select: { kind: true, opening_balance: true } });
    if (money.length ? !money.some((row) => row.kind === 'cash') : (await this.cashAccount(tx, account.tenant_id))?.id !== account.id) return;
    await tx.$queryRaw`select id from chart_of_accounts where id = ${account.id} for update`;
    const opening = Number(account.opening_balance) || (money.length === 1 ? Number(money[0]!.opening_balance) : 0);
    const days = await tx.$queryRaw<{ day: Date; net: Prisma.Decimal }[]>`select coalesce(o.entry_date, e.entry_date) as day, sum(l.debit_amount - l.credit_amount) as net from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id
      left join journal_entries o on o.id = e.reference_id and e.reference_type = ${REVERSAL} where l.account_id = ${account.id} and e.status = 'posted' group by 1 order by 1`;
    let balance = opening + sum(days.filter((row) => row.day <= day).map((row) => row.net));
    let lowest = balance;
    for (const row of days.filter((later) => later.day > day)) lowest = Math.min(lowest, (balance += Number(row.net)));
    if (amount > round(lowest) + 0.001) {
      throw new ValidationError({ ledger: [`رصيد «${account.account_name}» لا يكفي: المتاح ${pounds(Math.max(lowest, 0))} من تاريخ ${dayText(day)}، والمطلوب ${pounds(amount)}. سجّل إيداعاً أو الرصيد الافتتاحي أولاً`] });
    }
  }

  /** What the company owes a supplier by its posted entries. An entry and its reversal cancel out by themselves. */
  async dueTo(tx: Tx, supplierId: bigint): Promise<number> {
    const payable = await this.account(tx, null, 'liabilities', '2100');
    if (!payable) return 0;
    const [row] = await tx.$queryRaw<{ due: Prisma.Decimal | null }[]>`select sum(l.credit_amount - l.debit_amount) as due from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id
      where ${all(this.owned('e'), sql`e.status = 'posted'`, sql`l.account_id = ${payable.id}`, sql`l.supplier_id = ${supplierId}`)}`;
    return round(Number(row?.due ?? 0));
  }

  /** A failed automatic entry stops the document with a clear message. A company with no chart of accounts does not keep books here yet, so its work goes on. */
  async guarded(work: Work, tenantId: bigint | null, post: () => Promise<void>): Promise<void> {
    try { await post(); } catch (error) {
      if (!(error instanceof Rejected)) throw error;
      this.log.error(`Automatic journal entry failed: ${error.message}`);
      if (!(await work.tx.chart_of_accounts.count({ where: { deleted_at: null, ...(tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] }) } }))) return;
      throw new ValidationError({ ledger: [`لم تتم العملية لأن القيد المحاسبي تعذّر إنشاؤه: ${error.message}`] });
    }
  }
}
