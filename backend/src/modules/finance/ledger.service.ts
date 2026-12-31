import { Injectable, Logger } from '@nestjs/common';
import { chart_of_accounts, fiscal_periods, journal_entries, Prisma } from '@prisma/client';
import { ActivityService } from '../../common/activity.service';
import { currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { round, sum } from '../../common/numbers';
import { setting } from '../../common/settings';
import { all, at, ClientScope } from '../clients/client-scope';
import type { Tx, Work } from '../clients/records.service';
import { ChartService, ownOrShared } from './chart.service';

const { sql } = Prisma;
const ENTRY = 'App\\Models\\Finance\\JournalEntry';
export const PERIOD = 'App\\Models\\Finance\\FiscalPeriod';
const REVERSAL = 'journal_entry_reversal';
const SYSTEM = {
  vat_input: [1270, 'assets', 'ضريبة قيمة مضافة على المشتريات'], vat_output: [2210, 'liabilities', 'ضريبة قيمة مضافة مستحقة'], retained_earnings: [3200, 'equity', 'أرباح مرحلة'],
  withholding_asset: [1260, 'assets', 'ضريبة خصم وإضافة لدى الغير'], guarantee_cover: [1700, 'assets', 'غطاء خطابات الضمان والاعتمادات'], withholding_payable: [2220, 'liabilities', 'ضريبة خصم وإضافة مستحقة'], subcontractor_retention: [2350, 'liabilities', 'محتجز ضمان أعمال المقاولين'],
  bank_loans: [2500, 'liabilities', 'قروض وتسهيلات بنكية'], subcontractor_cost: [5700, 'expenses', 'تكلفة مقاولي الباطن'], bank_charges: [5800, 'expenses', 'عمولات ومصروفات بنكية'], guarantee_loss: [5850, 'expenses', 'خسائر تسييل خطابات ضمان'],
  client_retention: [1250, 'assets', 'محتجز ضمان أعمال لدى العملاء'], client_advances: [2300, 'liabilities', 'دفعات مقدمة من العملاء'], employer_insurance: [5800, 'expenses', 'حصة صاحب العمل في التأمينات'], fx_difference: [5860, 'expenses', 'فروق أسعار العملات (أرباح وخسائر)'],
} as const;
const DEBIT_TYPES = ['assets', 'expenses'];
/** Ways of paying that go through a bank. */
export const NON_CASH = ['bank_transfer', 'instapay', 'cheque', 'online', 'credit_card'];
export interface MoneyAccount { id: bigint; account_name: string; bank_name: string; account_id: bigint; kind: string; currency: string }

/** The operation is not allowed as things stand. The screen that asked decides which field shows it, as with Laravel's InvalidArgumentException. */
export class Rejected extends Error {}

export type AccountType = 'assets' | 'liabilities' | 'expenses' | 'revenue';
type Account = chart_of_accounts;
/** `center` undefined takes the document's own center; null means none. */
export interface Line { account: bigint; description: string; debit: number; credit: number; center?: bigint | null; supplier?: bigint | null; analysis?: bigint | null }
/** What says which branch a document belongs to. */
export interface Source { branch_id?: bigint | null; client_file_id?: bigint | null; employee_id?: bigint | null; invoice_id?: bigint | null; custody_id?: bigint | null; cost_center_id?: bigint | null; project_id?: bigint | null; client_id?: bigint | null; user_id?: bigint | null; created_by?: bigint | null }
export interface EntryData { tenantId: bigint | null; date?: Date; description: string; narration?: string; reference: [type: string, id: bigint]; source?: Source; createdBy?: bigint; type?: string }

export type EntryLine = Omit<Prisma.journal_entry_linesUncheckedCreateInput, 'journal_entry_id'>;
const totals = (lines: EntryLine[]) => ({ total_debit: round(sum(lines.map((line) => line.debit_amount))), total_credit: round(sum(lines.map((line) => line.credit_amount))) });
const seconds = (time: Date) => time.toISOString().slice(0, 19).replace('T', ' ');
const pounds = (value: number) => value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/** Day 0 is the last day of the month before. */
const monthStart = (year: number, month: number, day = 1) => new Date(Date.UTC(year, month, day));

/** Journal entries of documents: App\Services\Finance\JournalEntryService. An entry is written and posted together, inside the document's own transaction. */
@Injectable()
export class LedgerService {
  private readonly log = new Logger('Ledger');

  constructor(private readonly scope: ClientScope, private readonly activity: ActivityService, private readonly chart: ChartService) {}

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
    return this.chart.create(work, { tenant_id: tenantId, account_code: code, account_name: name, account_type: type });
  }

  /** Accounts the system opens by itself, found by their key whatever their code became. */
  async systemAccount({ tx, after }: Work, key: keyof typeof SYSTEM): Promise<Account> {
    const { tenantId } = currentUser();
    const found = await tx.chart_of_accounts.findFirst({ where: { system_key: key, deleted_at: null, ...(tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] }) }, orderBy: { id: 'asc' } });
    if (found) return found;
    const [code, type, name] = SYSTEM[key];
    return this.openAccount({ tx, after }, code, type, name, key);
  }
  /** A new account with the first free code from this one up. */
  async openAccount(work: Work, code: number, type: string, name: string, key: string | null = null): Promise<Account> {
    while (await work.tx.chart_of_accounts.count({ where: { account_code: String(code) } })) code++;
    return this.chart.create(work, { tenant_id: currentUser().tenantId, account_code: String(code), account_name: name, account_type: type, system_key: key });
  }

  // Cost centers

  centerOfProject = async (tx: Tx, projectId: bigint | null | undefined) => (projectId ? (await tx.cost_centers.findFirst({ where: { project_id: projectId, deleted_at: null }, select: { id: true } }))?.id ?? null : null);
  /** The center of a paper: its own, its project's, else that of its client's only project. */
  centerOf = async (tx: Tx, paper: Source) => paper.cost_center_id ?? (await this.centerOfProject(tx, paper.project_id)) ?? this.centerOfClient(tx, paper.client_id ?? null);
  /** The center of the client's only project. With none or several there is no guessing. */
  async centerOfClient(tx: Tx, clientId: bigint | null) {
    if (clientId === null) return null;
    const projects = await tx.projects.findMany({ where: { ...this.own(), client_id: clientId, deleted_at: null }, take: 2, select: { id: true } });
    return projects.length === 1 ? this.centerOfProject(tx, projects[0]!.id) : null;
  }

  // Branches: App\Support\FinanceBranch

  private async branchIn(tx: Tx, table: 'cost_centers' | 'projects' | 'clients' | 'client_files' | 'custodies' | 'users', id: bigint | null | undefined): Promise<bigint | null> {
    if (!id) return null;
    const model = tx[table] as unknown as { findUnique(args: object): Promise<{ branch_id: bigint | null } | null> };
    return (await model.findUnique({ where: { id }, select: { branch_id: true } }))?.branch_id ?? null;
  }
  private async branchOf(tx: Tx, source: Source): Promise<bigint | null> {
    // A payment that names no client is of its invoice's.
    const invoice = source.invoice_id && !source.client_id ? await tx.invoices.findUnique({ where: { id: source.invoice_id }, select: { project_id: true, client_id: true } }) : null;
    return source.branch_id ?? (await this.branchIn(tx, 'cost_centers', source.cost_center_id)) ?? (await this.branchIn(tx, 'projects', source.project_id ?? invoice?.project_id)) ?? (await this.branchIn(tx, 'clients', source.client_id ?? invoice?.client_id))
      ?? (await this.branchIn(tx, 'client_files', source.client_file_id)) ?? (await this.branchIn(tx, 'custodies', source.custody_id)) ?? (await this.branchIn(tx, 'users', source.employee_id ?? source.user_id)) ?? this.branchIn(tx, 'users', source.created_by);
  }
  /** An account's branch is its treasury's or bank's, unless several share it, else its own. */
  private async branchOfAccount(tx: Tx, account: Account): Promise<bigint | null> {
    const banks = await tx.bank_accounts.findMany({ where: { account_id: account.id, deleted_at: null }, distinct: ['branch_id'], select: { branch_id: true } });
    return (banks.length === 1 ? banks[0]!.branch_id : null) ?? account.branch_id;
  }

  // Where the money is: App\Services\Finance\BankAccountChoice

  /** Active banks and treasuries tied to an account of the chart. */
  linked = (tx: Tx, tenantId: bigint | null, kind: 'bank' | 'cash' | null, where: Prisma.Sql = sql`true`) => tx.$queryRaw<MoneyAccount[]>`select b.id, b.account_name, b.bank_name, b.account_id, b.kind, b.currency from bank_accounts b join chart_of_accounts a on a.id = b.account_id
    where b.deleted_at is null and a.deleted_at is null and b.status = 'active' and (${this.owned('b')} or b.tenant_id is null) and ${kind === null ? sql`true` : sql`b.kind = ${kind}`} and (${tenantId}::bigint is null or a.tenant_id = ${tenantId}::bigint or a.tenant_id is null) and ${where} order by b.account_name, b.id`;
  /** The cash of a paper: its branch's only treasury, else the main cash. */
  async cashOf(tx: Tx, tenantId: bigint | null, source: Source): Promise<bigint | null> {
    const branch = await this.branchOf(tx, source);
    const own = branch === null ? [] : await tx.bank_accounts.findMany({ where: { AND: [ownOrShared()], deleted_at: null, kind: 'cash', status: 'active', branch_id: branch, account_id: { not: null } }, take: 2, select: { account_id: true } });
    return own.length === 1 ? own[0]!.account_id : (await this.cashAccount(tx, tenantId))?.id ?? null;
  }
  /** The account money leaves: the chosen bank or the only one, the chosen treasury, else the paper's cash. */
  async payFrom(tx: Tx, tenantId: bigint | null, method: string | null, bankId: bigint | null, source: Source): Promise<bigint> {
    if (NON_CASH.includes(method ?? '') || (method === 'other' && bankId)) {
      const banks = await this.linked(tx, tenantId, 'bank');
      const bank = bankId ? banks.find((row) => row.id === bankId) : banks.length === 1 ? banks[0] : undefined;
      if (!bank) throw new Rejected(banks.length ? 'يجب اختيار الحساب البنكي' : 'لا يوجد حساب بنكي نشط مربوط بدليل الحسابات');
      return bank.account_id;
    }
    const treasury = bankId ? (await this.linked(tx, tenantId, 'cash')).find((row) => row.id === bankId) : undefined;
    const cash = treasury?.account_id ?? (await this.cashOf(tx, tenantId, source));
    if (!cash) throw new Rejected('يجب إعداد حساب نقدي (1100) في دليل الحسابات');
    return cash;
  }

  // Periods

  async periodOf(tx: Tx, day: Date): Promise<fiscal_periods | null> {
    const covering = (owner: object) => tx.fiscal_periods.findFirst({ where: { ...owner, start_date: { lte: day }, end_date: { gte: day } }, orderBy: { id: 'asc' } });
    return (await covering(this.own())) ?? covering({ tenant_id: null });
  }
  private firstMonth = async () => Math.min(12, Math.max(1, Math.trunc(Number(await setting('accounting.fiscal_year_start_month')) || 0)));
  overlapping = (tx: Tx, start: Date, end: Date, but: bigint = 0n) => tx.fiscal_periods.findFirst({ where: { ...this.own(), id: { not: but }, start_date: { lte: end }, end_date: { gte: start } }, orderBy: { id: 'asc' } });
  /** The twelve periods of a year, counted from the company's first month. A month another period covers is left out. */
  async openYear(work: Work, year: number) {
    const first = await this.firstMonth();
    for (let number = 1; number <= 12; number++) {
      const [from, to] = [monthStart(year, first + number - 2), monthStart(year, first + number - 1, 0)];
      if ((await this.overlapping(work.tx, from, to)) || (await work.tx.fiscal_periods.count({ where: { ...this.own(), fiscal_year: year, period_number: number } }))) continue;
      await this.openPeriod(work, { fiscal_year: year, period_number: number, period_name: from.toLocaleString('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' }), start_date: from, end_date: to, status: 'Open' });
    }
  }
  async openPeriod(work: Work, data: Omit<Prisma.fiscal_periodsUncheckedCreateInput, 'tenant_id'>) {
    const now = this.now();
    // Numbered once in the whole database, whatever the company.
    if (await work.tx.fiscal_periods.count({ where: { fiscal_year: data.fiscal_year, period_number: data.period_number } })) throw new ValidationError({ period_number: ['رقم الفترة مستخدم في نفس السنة المالية'] });
    const period = await work.tx.fiscal_periods.create({ data: { ...this.own(), ...data, created_at: now, updated_at: now } });
    const { closed_by: _b, closed_at: _a, notes: _n, status, ...opened } = period;
    this.auditPeriod(work, period, 'created', null, this.plain({ ...opened, ...(data.status && { status }) }), 'تم إنشاء فترة محاسبية');
    this.periodsChanged(work);
  }
  /** Closes a period and counts its balances afresh. */
  async closePeriod(work: Work, period: fiscal_periods, notes: string | null = null) {
    const now = this.now();
    const by = currentUser().id;
    await work.tx.fiscal_periods.update({ where: { id: period.id }, data: { status: 'Closed', closed_by: by, closed_at: now, notes: notes ?? period.notes, updated_at: now } });
    const closed = { status: 'Closed', closed_by: Number(by) };
    this.auditPeriod(work, period, 'updated', this.plain({ status: period.status, closed_by: period.closed_by, closed_at: period.closed_at }), { ...closed, closed_at: seconds(now) }, 'تم إغلاق الفترة المحاسبية');
    this.auditPeriod(work, period, 'closed', { status: period.status }, this.plain({ ...closed, closed_at: now }), 'تم إغلاق الفترة المحاسبية');
    await this.recount(work, period);
    this.periodsChanged(work);
  }
  async reopenPeriod(work: Work, period: fiscal_periods) {
    const opened = { status: 'Open', closed_by: null, closed_at: null };
    await work.tx.fiscal_periods.update({ where: { id: period.id }, data: { ...opened, updated_at: this.now() } });
    this.auditPeriod(work, period, 'updated', this.plain({ status: period.status, closed_by: period.closed_by, closed_at: period.closed_at }), opened, 'تم إعادة فتح الفترة المحاسبية');
    this.periodsChanged(work);
  }
  async removePeriod(work: Work, period: fiscal_periods) {
    await work.tx.fiscal_periods.delete({ where: { id: period.id } });
    this.auditPeriod(work, period, 'deleted', this.plain(period), null, 'تم حذف فترة محاسبية');
    this.periodsChanged(work);
  }
  auditPeriod = (work: Work, period: Pick<fiscal_periods, 'id' | 'period_name'>, action: string, before: Record<string, unknown> | null, after: Record<string, unknown> | null, about: string) =>
    this.audit(work, { type: PERIOD, id: period.id, action, before, after, description: `${about}: ${period.period_name}` });
  /** Laravel keeps the list of periods for an hour. */
  periodsChanged = (work: Work) => work.after.push(async () => { for (const key of ['fiscal_periods_list', `fiscal_periods_list_${currentUser().tenantId ?? 'global'}`]) await web().cache.forget(key); });

  /** The first entry of a new year opens that year's twelve periods. Other years are opened on the periods screen. */
  async periodForPosting(work: Work, day: Date): Promise<fiscal_periods | null> {
    const { tx } = work;
    const found = await this.periodOf(tx, day);
    if (found) return found;
    const now = this.now();
    const first = await this.firstMonth();
    const start = monthStart(now.getUTCFullYear(), now.getUTCMonth() - ((now.getUTCMonth() + 1 - first + 12) % 12));
    const end = monthStart(start.getUTCFullYear(), start.getUTCMonth() + 12);
    if (day < start || day >= end || (await this.overlapping(tx, start, monthStart(end.getUTCFullYear(), end.getUTCMonth(), 0)))) return null;
    await this.openYear(work, start.getUTCFullYear());
    return this.periodOf(tx, day);
  }
  /** Refuses a paper that would post itself on a day that has no open period, and names the paper's own field. */
  assertOpen = async (work: Work, day: Date, field: string) => this.open(await this.periodForPosting(work, day), day, field);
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
  async nextNumber(tx: Tx): Promise<string> {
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
        account_id: account.id, description: line.description, debit_amount: line.debit, credit_amount: line.credit, line_order: index + 1, cost_center_id: own, supplier_id: line.supplier ?? null, analysis_id: line.analysis ?? null,
        branch_id: (await this.branchOfAccount(tx, account)) ?? (await this.branchIn(tx, 'cost_centers', own)) ?? branch,
      });
    }
    if (!period) throw new Rejected('لا توجد فترة محاسبية تغطي تاريخ القيد');
    for (const account of accounts.values()) {
      const own = rows.filter((row) => row.account_id === account.id);
      await this.ensureCash(tx, account, sum(own.map((row) => row.credit_amount)) - sum(own.map((row) => row.debit_amount)), day);
    }
    await this.post(work, {
      tenant_id: data.tenantId ?? tenantId ?? period.tenant_id, entry_date: day, description: data.description, narration: data.narration, entry_type: data.type ?? 'Adjustment', reference_type: data.reference[0], reference_id: data.reference[1], created_by: createdBy, branch_id: branch,
    }, rows, this.open(period, day));
  }

  /** An entry from amounts alone: above zero is a debit and below it a credit. Zero is left out. */
  async entry(work: Work, data: Pick<EntryData, 'tenantId' | 'date' | 'reference' | 'source'> & { label: string }, lines: [account: bigint, amount: number, supplier?: bigint | null][], center: bigint | null) {
    const rows = lines.map(([account, value, supplier = null]) => ({ account, description: data.label, supplier, debit: Math.max(round(value), 0), credit: Math.max(-round(value), 0) })).filter((line) => line.debit + line.credit >= 0.01);
    if (rows.length) await this.book(work, { ...data, description: data.label, narration: 'قيد تلقائي' }, rows, center);
  }

  /** Cancels a posted entry with its mirror, dated today, or on the entry's own day when a document is corrected and that period is open. */
  async reverse(work: Work, entry: journal_entries, onOriginalDate = false, reason = `عكس القيد رقم: ${entry.entry_number}`): Promise<journal_entries> {
    const { tx } = work;
    const original = await this.periodOf(tx, entry.entry_date);
    // The entry that closes a year is undone on its own day, while its periods are still closed.
    const closing = entry.entry_type === 'Closing';
    if (!closing && original?.status === 'Closed') this.open(original, entry.entry_date);
    const day = closing || (onOriginalDate && original?.status === 'Open') ? entry.entry_date : this.today();
    const period = closing ? original : (await this.periodForPosting(work, day)) ?? (entry.fiscal_period_id ? await tx.fiscal_periods.findUnique({ where: { id: entry.fiscal_period_id } }) : null);
    const lines = await tx.journal_entry_lines.findMany({ where: { journal_entry_id: entry.id }, orderBy: [{ line_order: 'asc' }, { id: 'asc' }] });
    return this.post(work, {
      ...(closing && { entry_type: 'Closing' }), tenant_id: entry.tenant_id, entry_date: day, description: `عكس قيد: ${entry.description}`, narration: reason, reference_type: REVERSAL, reference_id: entry.id, created_by: currentUser().id, branch_id: entry.branch_id,
    }, lines.map((line) => ({
      account_id: line.account_id, description: line.description, debit_amount: line.credit_amount, credit_amount: line.debit_amount, notes: `عكس: ${line.notes ?? ''}`, line_order: line.line_order, cost_center_id: line.cost_center_id, branch_id: line.branch_id,
      analysis_id: line.analysis_id, supplier_id: line.supplier_id, client_id: line.client_id,
    })), closing && period ? period : this.open(period, day));
  }
  async reverseLive(work: Work, reference: [string, bigint], onOriginalDate = false) {
    for (const entry of await this.live(work.tx, reference)) await this.reverse(work, entry, onOriginalDate);
  }

  /** The draft and the posting are one step here, so the audit trail has one row for each, without Laravel's rows for totals still being added up. */
  private async post(work: Work, data: Omit<Prisma.journal_entriesUncheckedCreateInput, 'entry_number'>, lines: EntryLine[], period: fiscal_periods): Promise<journal_entries> {
    const { tx } = work;
    const now = this.now();
    const [debit, credit] = [round(sum(lines.map((line) => line.debit_amount))), round(sum(lines.map((line) => line.credit_amount)))];
    if (debit !== credit) throw new Rejected('لا يمكن ترحيل قيد غير متوازن');
    const { id: userId } = currentUser();
    const entry = await tx.journal_entries.create({ data: {
      ...data, entry_number: await this.nextNumber(tx), status: 'posted', total_debit: debit, total_credit: credit, fiscal_period_id: period.id, posted_by: data.created_by ?? userId, posted_at: now, created_at: now, updated_at: now,
    } });
    await tx.journal_entry_lines.createMany({ data: lines.map((line) => ({ ...line, journal_entry_id: entry.id, created_at: now, updated_at: now })) });
    await this.moveAll(tx, lines, period, now);
    const { total_debit: _d, total_credit: _c, posted_by: _p, posted_at: _t, approved_by: _a, approved_at: _w, entry_type: _y, ...drafted } = entry;
    this.audit(work, { type: ENTRY, id: entry.id, action: 'created', after: { ...this.plain({ ...drafted, narration: data.narration, ...(data.entry_type && { entry_type: data.entry_type }), status: 'draft' }), entry_date: dayText(entry.entry_date) }, description: `تم إنشاء قيد محاسبي: ${entry.entry_number}` });
    this.audit(work, { type: ENTRY, id: entry.id, action: 'updated', before: { status: 'draft' }, after: { status: 'posted', posted_by: Number(entry.posted_by) }, description: 'تغيير الحالة من draft إلى posted - تم ترحيل القيد' });
    return entry;
  }
  /** Always in the same order, so that two entries never wait for each other. */
  private async moveAll(tx: Tx, lines: Pick<EntryLine, 'account_id' | 'debit_amount' | 'credit_amount'>[], period: fiscal_periods, now: Date) {
    for (const line of [...lines].sort((a, b) => (a.account_id < b.account_id ? -1 : 1))) await this.move(tx, BigInt(line.account_id), period, round(Number(line.debit_amount)), round(Number(line.credit_amount)), now);
  }

  // Entries written by hand: a draft that is reviewed, then posted

  /** Gives each line its branch, and refuses a center or an analysis that its account does not take. */
  async lined(tx: Tx, lines: EntryLine[], branch: bigint | null): Promise<EntryLine[]> {
    const rows = [];
    for (const line of lines) {
      const account = await tx.chart_of_accounts.findUniqueOrThrow({ where: { id: BigInt(line.account_id) } });
      const center = line.cost_center_id === null || line.cost_center_id === undefined ? null : BigInt(line.cost_center_id);
      const refuse = (message: string) => { throw new ValidationError({ lines: [message] }); };
      if (account.cost_center_policy === 'required' && center === null) refuse(`الحساب ${account.account_code} - ${account.account_name}: مركز التكلفة إلزامي`);
      if (account.cost_center_policy === 'not_accepted' && center !== null) refuse(`الحساب ${account.account_code} - ${account.account_name}: لا يقبل مركز تكلفة`);
      if (line.analysis_id && !(await tx.account_analyses.count({ where: { ...this.own(), id: BigInt(line.analysis_id), account_id: account.id } }))) refuse('التحليل المختار لا يتبع الحساب');
      rows.push({ ...line, branch_id: (await this.branchOfAccount(tx, account)) ?? (await this.branchIn(tx, 'cost_centers', center)) ?? branch });
    }
    return rows;
  }
  /** The branch of an entry that names none: its first line's center, else whoever writes it. */
  branchOfDraft = async (tx: Tx, lines: EntryLine[]) => { const center = lines[0]?.cost_center_id; return (await this.branchIn(tx, 'cost_centers', center ? BigInt(center) : null)) ?? this.branchIn(tx, 'users', currentUser().id); };

  async draft(work: Work, data: Omit<Prisma.journal_entriesUncheckedCreateInput, 'entry_number' | 'created_by'>, lines: EntryLine[]): Promise<journal_entries> {
    const { tx } = work;
    const now = this.now();
    const entry = await tx.journal_entries.create({ data: { tenant_id: currentUser().tenantId, ...data, created_by: currentUser().id, entry_number: await this.nextNumber(tx), status: 'draft', ...totals(lines), created_at: now, updated_at: now } });
    await tx.journal_entry_lines.createMany({ data: lines.map((line) => ({ ...line, journal_entry_id: entry.id, created_at: now, updated_at: now })) });
    this.auditEntry(work, entry, 'created', null, Object.fromEntries(Object.entries(this.shown(entry)).filter(([key]) => key in data || ['id', 'tenant_id', 'entry_number', 'created_by', 'created_at', 'updated_at'].includes(key))), 'تم إنشاء قيد محاسبي');
    return entry;
  }
  /** Rewrites a draft. An approval was of what it said before. */
  async rewrite(work: Work, entry: journal_entries, data: Prisma.journal_entriesUncheckedUpdateInput, lines: EntryLine[]) {
    const { tx } = work;
    const now = this.now();
    const next = await tx.journal_entries.update({ where: { id: entry.id }, data: { ...data, approved_by: null, approved_at: null, ...totals(lines), updated_at: now } });
    await tx.journal_entry_lines.deleteMany({ where: { journal_entry_id: entry.id } });
    await tx.journal_entry_lines.createMany({ data: lines.map((line) => ({ ...line, journal_entry_id: entry.id, created_at: now, updated_at: now })) });
    if (entry.approved_by !== null) this.auditEntry(work, entry, 'updated', { approved_by: Number(entry.approved_by) }, { approved_by: null }, 'تعديل قيد محاسبي');
    const [before, after] = [entry, next].map((row) => ({ total_debit: row.total_debit.toFixed(2), total_credit: row.total_credit.toFixed(2) }));
    if (before!.total_debit !== after!.total_debit || before!.total_credit !== after!.total_credit) this.audit(work, { type: ENTRY, id: entry.id, action: 'updated', before: before!, after: after!, description: 'تغيير في المبالغ' });
  }
  /** Posts a draft on the period of its day. The entry that closes a year falls in the last period, even when that is closed. */
  async postDraft(work: Work, { id }: Pick<journal_entries, 'id'>): Promise<void> {
    const { tx } = work;
    // Two people pressing at once: the second waits, then finds it posted, so no balance moves twice.
    await tx.$queryRaw`select id from journal_entries where id = ${id} for update`;
    const entry = await tx.journal_entries.findUniqueOrThrow({ where: { id }, include: { journal_entry_lines: { orderBy: [{ line_order: 'asc' }, { id: 'asc' }] } } });
    if (entry.status === 'posted') throw new Rejected('القيد مرحل بالفعل');
    if (entry.status !== 'draft') throw new Rejected('لا يمكن ترحيل إلا القيود المسودة');
    if (Number(entry.total_debit) !== Number(entry.total_credit)) throw new Rejected('لا يمكن ترحيل قيد غير متوازن');
    const { journal_entry_lines: lines } = entry;
    // An entry by hand is the accountant's own, and a reversal corrects: neither is held back by the cash there is.
    if (entry.reference_type && entry.reference_type !== REVERSAL) {
      for (const accountId of new Set(lines.map((line) => line.account_id))) {
        const own = lines.filter((line) => line.account_id === accountId);
        await this.ensureCash(tx, await tx.chart_of_accounts.findUniqueOrThrow({ where: { id: accountId } }), sum(own.map((line) => line.credit_amount)) - sum(own.map((line) => line.debit_amount)), entry.entry_date);
      }
    }
    const found = (await this.periodOf(tx, entry.entry_date)) ?? (entry.fiscal_period_id ? await tx.fiscal_periods.findUnique({ where: { id: entry.fiscal_period_id } }) : null) ?? (await this.periodForPosting(work, entry.entry_date));
    const period = entry.entry_type === 'Closing' && found ? found : this.open(found, entry.entry_date);
    const now = this.now();
    await this.moveAll(tx, lines, period, now);
    const { id: userId } = currentUser();
    await tx.journal_entries.update({ where: { id }, data: { status: 'posted', posted_by: userId, posted_at: now, fiscal_period_id: period.id, updated_at: now } });
    this.audit(work, { type: ENTRY, id, action: 'updated', before: { status: 'draft', posted_by: null }, after: { status: 'posted', posted_by: Number(userId) }, description: 'تغيير الحالة من draft إلى posted - تم ترحيل القيد' });
  }
  shown = (entry: journal_entries): Record<string, unknown> => ({ ...this.plain(entry), entry_date: dayText(entry.entry_date), total_debit: entry.total_debit.toFixed(2), total_credit: entry.total_credit.toFixed(2) });
  auditEntry = (work: Work, entry: Pick<journal_entries, 'id' | 'entry_number'>, action: string, before: Record<string, unknown> | null, after: Record<string, unknown> | null, about: string) =>
    this.audit(work, { type: ENTRY, id: entry.id, action, before, after, description: `${about}: ${entry.entry_number}` });

  /** Counts a closed period's balances afresh from its posted entries. */
  async recount({ tx }: Work, period: fiscal_periods) {
    const now = this.now();
    const whose = period.tenant_id === null ? this.owned('a') : sql`a.tenant_id = ${period.tenant_id}`;
    await tx.$executeRaw`insert into account_balances as b (account_id, fiscal_period_id, tenant_id, debit_balance, credit_balance, net_balance, created_at, updated_at)
      select a.id, ${period.id}, ${period.tenant_id}, coalesce(m.debit, 0), coalesce(m.credit, 0), case when a.normal_balance = 'Debit' then coalesce(m.debit, 0) - coalesce(m.credit, 0) else coalesce(m.credit, 0) - coalesce(m.debit, 0) end, ${at(now)}, ${at(now)}
      from chart_of_accounts a left join (select l.account_id, sum(l.debit_amount) as debit, sum(l.credit_amount) as credit from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id
        where e.fiscal_period_id = ${period.id} and e.status = 'posted' and ${period.tenant_id === null ? sql`true` : sql`e.tenant_id = ${period.tenant_id}`} group by 1) m on m.account_id = a.id
      where a.deleted_at is null and a.is_active and ${whose}
      on conflict (account_id, fiscal_period_id) do update set tenant_id = coalesce(b.tenant_id, excluded.tenant_id), debit_balance = excluded.debit_balance, credit_balance = excluded.credit_balance, net_balance = excluded.net_balance, updated_at = excluded.updated_at`;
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
    if (net) await this.chart.followBank(tx, account);
  }

  /** Cash never goes below zero, on the day or on any later one. A bank may be overdrawn. */
  async ensureCash(tx: Tx, account: Account, amount: number, day: Date) {
    if (amount < 0.01) return;
    const money = await tx.bank_accounts.findMany({ where: { account_id: account.id, deleted_at: null, status: { not: 'closed' }, ...ownOrShared() }, select: { kind: true, opening_balance: true } });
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
