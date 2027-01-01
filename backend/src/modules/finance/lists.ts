import { Injectable } from '@nestjs/common';
import { bank_accounts, chart_of_accounts, Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { amount, every, nullable, oneOf, parseDay, plainForm, required, Rule, text } from '../../common/fields';
import { pageOf } from '../../common/paginate';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { asked } from '../inventory/lookups';
import { Books, Period } from './books';
import type { Day, Range } from './days';
import { FinanceScope } from './finance-scope';
import { LedgerService, NON_CASH } from './ledger.service';
import { MoneyReports } from './money-reports';
import { wholeId } from './paper-form';

const { sql, raw } = Prisma;
/** A day in the address. One that cannot be read is taken as not sent. */
export const askedDay = (name: string): Day | null => { const day = parseDay(asked(name)); return day && dayText(day); };
export const askedRange = (): Range | null => { const [start, end] = [askedDay('start_date'), askedDay('end_date')]; return start && end ? { start, end } : null; };
const titleOf = (bank: { account_name: string; bank_name: string | null }) => `${bank.account_name} - ${bank.bank_name ?? ''}`.replace(/^[ -]+|[ -]+$/g, '');
export type Option = { id: bigint; name: string };

/** What the finance screens choose from, and the reports for the branch on screen. */
@Injectable()
export class FinanceLists {
  constructor(readonly scope: FinanceScope, readonly clientScope: ClientScope, private readonly ledger: LedgerService) {}

  today = (): Day => dayText(this.clientScope.now());
  books = async (branch?: bigint | null) => new Books(this.scope, branch === undefined ? await this.scope.current() : branch, this.today());
  money = (books: Books) => new MoneyReports(books, this.scope, this.clientScope);

  /** How money that was received came in. Anything but cash needs a bank that the chart of accounts knows, or it would be posted to the cash. */
  async receiptRules(method: unknown, prefix = ''): Promise<Record<string, Rule>> {
    const nonCash = NON_CASH.includes(text(method));
    const banks = nonCash ? (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id)) : [];
    const active = wholeId(this.scope.chosen('bank_accounts', sql`t.status = 'active'`));
    return {
      [`${prefix}payment_method`]: nullable(oneOf('cash', 'other', ...NON_CASH)),
      [`${prefix}bank_account_id`]: nonCash ? { presence: 'required', checks: [every(active, oneOf(...banks))] } : nullable(active),
    };
  }
  /** What the accountant received, and how. */
  receipt = () => plainForm(async (body) => ({ amount: required(amount(-Infinity, Infinity)), ...(await this.receiptRules(body.payment_method)) }));

  names = async (table: 'suppliers' | 'branches' | 'departments', order = 'name') => context().db.$queryRaw<Option[]>`select t.id, t.name from ${raw(table)} t where ${this.scope.rows(table, 't')} order by ${raw(order)}, t.id`;
  private visibleClients = async () => all(await this.clientScope.base(), this.scope.limit('clients', this.scope.viewing()));
  clients = async () => context().db.$queryRaw<Option[]>`select clients.id, clients.name from clients where ${await this.visibleClients()} order by name, id`;
  clientRegister = async () => context().db.$queryRaw<object[]>`select clients.id, clients.name, clients.company, clients.sort_order from clients where ${await this.visibleClients()} order by sort_order, id`;
  projects = async (order = 'name') => context().db.$queryRaw<(Option & { code: string | null })[]>`select t.id, t.name, t.code from projects t where ${this.scope.rows('projects', 't')} order by ${raw(order)}, t.id`;
  projectNames = async () => (await this.projects()).map(({ id, name }) => ({ id, name }));
  periods = async () => context().db.$queryRaw<Period[]>`select t.* from fiscal_periods t where ${this.scope.rows('fiscal_periods', 't')} order by t.fiscal_year desc, t.period_number desc, t.id`;

  accounts = async (where: Sql = sql`t.is_active`) => context().db.$queryRaw<Pick<chart_of_accounts, 'id' | 'account_code' | 'account_name' | 'account_type' | 'analysis_type'>[]>`
    select t.id, t.account_code, t.account_name, t.account_type, t.analysis_type from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't')} and ${where} order by t.account_code, t.id`;
  accountNames = async (where: Sql) => (await this.accounts(where)).map(({ id, account_code, account_name }) => ({ id, account_code, account_name }));
  /** Active ones, and those already chosen even if stopped since. */
  costCenters = async (chosen: (bigint | null)[] = []) => {
    const kept = chosen.filter((id) => id !== null);
    return context().db.$queryRaw<object[]>`select t.id, t.code, t.name, t.project_id from cost_centers t where ${this.scope.rows('cost_centers', 't')} and (t.is_active ${kept.length ? sql`or t.id in (${Prisma.join(kept)})` : Prisma.empty}) order by t.name, t.id`;
  };
  /** Accounts an entry may be written on. One that sums up others takes none, unless it already has some to be moved. */
  taking = sql`t.is_active and (not exists (select 1 from chart_of_accounts c where c.parent_account_id = t.id and c.deleted_at is null) or exists (select 1 from journal_entry_lines l where l.account_id = t.id))`;
  postable = () => this.accounts(this.taking);
  /** One page of a table with the number of all its rows. */
  async page<T>(table: string, where: Sql, order: Sql, perPage: number): Promise<{ rows: T[]; total: number }> {
    const { db } = context();
    const rows = await db.$queryRaw<T[]>`select t.* from ${raw(table)} t where ${where} order by ${order} limit ${perPage} offset ${(pageOf(web().req) - 1) * perPage}`;
    const [count] = await db.$queryRaw<{ n: bigint }[]>`select count(*) as n from ${raw(table)} t where ${where}`;
    return { rows, total: Number(count!.n) };
  }
  /** The column the address sorts by, when it is one of these. */
  sorted = (columns: string[], then: Sql) => (columns.includes(asked('sort')) ? sql`t.${raw(asked('sort'))} ${raw(asked('direction') === 'asc' ? 'asc nulls first' : 'desc nulls last')}, ${then}` : then);
  /** The newest first, unless the address says otherwise. */
  newest = (columns: string[]) => { const column = columns.includes(asked('sort')) ? asked('sort') : 'created_at'; return sql`t.${raw(column)} ${raw(asked('direction') === 'asc' ? 'asc nulls first' : 'desc nulls last')}, t.id desc`; };
  /** How many papers of a table are in each of these states. */
  states = (table: string, ...states: string[]) => this.statesOf(table, this.scope.rows(table, 't'), ...states);
  async statesOf(table: string, where: Sql, ...states: string[]) {
    const rows = await context().db.$queryRaw<{ status: string; n: bigint }[]>`select t.status, count(*) as n from ${raw(table)} t where ${where} group by t.status`;
    const counts = new Map(rows.map((row) => [row.status, Number(row.n)]));
    return { total: [...counts.values()].reduce((all, n) => all + n, 0), ...Object.fromEntries(states.map((state) => [state, counts.get(state) ?? 0])) };
  }
  /** Rows behind ids, by id. */
  async named<T extends { id: bigint }>(table: string, columns: string, ids: (bigint | null)[], trashed = false): Promise<(id: bigint | null) => T | null> {
    const wanted = [...new Set(ids.filter((id) => id !== null))];
    const found = new Map(wanted.length ? (await context().db.$queryRaw<T[]>`select ${raw(columns)} from ${raw(table)} t where ${this.scope.rows(table, 't', trashed)} and t.id in (${Prisma.join(wanted)})`).map((row) => [row.id, row]) : []);
    return (id) => (id === null ? null : found.get(id) ?? null);
  }
  /** Clients a quote or a credit note may name, in the order of the register. */
  payers = async (columns: string) => context().db.$queryRaw<object[]>`select ${raw(columns)} from clients where ${all(this.scope.payers('clients'), await this.clientScope.visibleTo(currentUser()), this.scope.limit('clients', this.scope.viewing()))} order by sort_order, id`;
  /** Clients in the order of the register, with these columns. */
  register = async (columns: string) => context().db.$queryRaw<object[]>`select ${raw(columns)} from clients where ${await this.visibleClients()} order by sort_order, id`;
  /** Banks and treasuries that may be used, for a form to choose from. */
  banks = async (where: Sql = sql`true`) => context().db.$queryRaw<Pick<bank_accounts, 'id' | 'account_name' | 'bank_name' | 'account_number' | 'balance' | 'currency'>[]>`
    select t.id, t.account_name, t.bank_name, t.account_number, t.balance, t.currency from bank_accounts t where ${this.scope.rows('bank_accounts', 't')} and t.status = 'active' and ${where} order by t.account_name, t.id`;
  private linked = (kind: 'bank' | null) => this.ledger.linked(context().db, currentUser().tenantId, kind, this.scope.limit('bank_accounts', this.scope.viewing(), 'b'));
  /** Banks tied to an account of the chart, for a form to choose from. */
  bankChoices = async () => (await this.linked('bank')).map((bank) => ({ value: bank.id, title: titleOf(bank) }));
  /** The same with the treasuries. */
  moneyChoices = async () => (await this.linked(null)).map((bank) => ({ value: bank.id, kind: bank.kind, title: bank.kind === 'cash' ? `خزينة: ${bank.account_name}` : titleOf(bank) }));
  /** Custodies that are open. A branch manager reaches those of the branch's own people. */
  openCustodies(): Sql {
    const { isBranchManager, facts } = currentUser();
    return isBranchManager && facts.branchId !== null ? sql`t.status = 'approved' and t.employee_id in (select id from users where branch_id = ${facts.branchId})` : sql`t.status = 'approved'`;
  }
  async collectableCustodies() {
    const rows = await context().db.$queryRaw<{ id: bigint; code: string; employee_id: bigint }[]>`select t.id, t.code, t.employee_id from custodies t where ${this.scope.rows('custodies', 't')} and ${this.openCustodies()} order by t.code, t.id`;
    const people = await this.people(rows.map((row) => row.employee_id));
    return rows.map((row) => ({ value: row.id, title: `${row.code} — ${people(row.employee_id)?.name ?? '—'}` }));
  }
  /** Money of such a client is on one of the projects, and the user says which. */
  hasManyProjects = async (clientId: bigint) => { const { tenantId } = currentUser(); return (await context().db.projects.count({ where: { ...(tenantId !== null && { tenant_id: tenantId }), client_id: clientId, deleted_at: null } })) > 1; };
  /** Names of the people behind ids. */
  people = async (ids: (bigint | null)[]) => {
    const wanted = ids.filter((id) => id !== null);
    const found = new Map(wanted.length ? (await context().db.$queryRaw<Option[]>`select t.id, t.name from users t where ${this.scope.rows('users', 't')} and t.id in (${Prisma.join(wanted)})`).map((row) => [row.id, row]) : []);
    return (id: bigint | null) => (id === null ? null : found.get(id) ?? null);
  };
  /** What the user may do with the rows of a screen. */
  can = (slug: string) => { const user = currentUser(); return Object.fromEntries(['create', 'edit', 'delete'].map((name) => [name, user.hasFullAccess || user.can(`finance.${slug}.${name}`)])); };

  analyses = async () => (await context().db.$queryRaw<{ id: bigint; account_id: bigint; label: string }[]>`
    select t.id, t.account_id, case when p.id is null then t.name else p.name || ' › ' || t.name end as label from account_analyses t left join account_analyses p on p.id = t.parent_id and ${this.scope.rows('account_analyses', 'p')} where ${this.scope.rows('account_analyses', 't')} order by t.id`)
    .sort((a, b) => (a.label < b.label ? -1 : a.label > b.label ? 1 : 0));
}
