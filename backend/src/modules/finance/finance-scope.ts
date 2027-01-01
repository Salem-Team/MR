import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { CurrentUser } from '../../auth/current-user';
import { RateLimiter } from '../../auth/rate-limiter';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, formBody, text } from '../../common/fields';
import { NotFound, Refused, TooManyRequests } from '../../web/web-errors';
import { all, any, ClientScope, Sql } from '../clients/client-scope';

const { sql, raw } = Prisma;
const SESSION = 'finance_branch_id';
export const COLUMNS = new Map(Prisma.dmmf.datamodel.models.map((model) => [model.name, new Set(model.fields.map((field) => field.name))]));
/** Columns that tie a paper to a branch, and the table that holds the branch. */
const LINKS: Record<string, string> = {
  project_id: 'projects', client_id: 'clients', bank_account_id: 'bank_accounts', from_bank_account_id: 'bank_accounts', to_bank_account_id: 'bank_accounts', employee_id: 'users', user_id: 'users', created_by: 'users',
};
/** Papers that a user kept to one branch sees only when they are of that branch. */
const SCOPED = new Set([
  'invoices', 'payments', 'expenses', 'credit_notes', 'price_quotes', 'government_invoices', 'petty_cashes', 'journal_entries', 'vouchers', 'bank_accounts', 'cheques', 'cash_transfers', 'supplier_payments', 'supplier_invoices', 'liabilities',
  'progress_claims', 'bank_instruments', 'cost_centers', 'projects', 'clients', 'branches',
]);
/** A voucher holds only the number of its paper, so its branch is that of the paper. */
const VOUCHER_SOURCES: Record<string, string> = {
  payment: 'payments', client_file_invoice_payment: 'client_file_invoice_payments', expense: 'expenses', supplier_payment: 'supplier_payments', liability_payment: 'liability_payments', custody: 'custodies', custody_renewal: 'custody_renewals',
  salary: 'salaries', salary_advance_request: 'salary_advance_requests', petty_cash: 'petty_cashes', cheque: 'cheques', bank_instrument: 'bank_instrument_movements',
};
/** Kept by the company, or shared by every company when they name none. Laravel never writes whose the last three are. */
const SHARED = new Set(['chart_of_accounts', 'bank_accounts', 'client_files', 'petty_cashes', 'reconciliations', 'government_invoices']);
export const inList = (column: Sql, ids: (bigint | number | string)[]) => (ids.length ? sql`${column} in (${Prisma.join(ids)})` : sql`false`);

/** Shared between the branches, so they open for a user kept to one. */
const EVERY_BRANCH = new Set(['chart_of_accounts', 'account_analyses', 'fiscal_periods', 'budgets']);
/** What a form may choose that belongs to a branch. */
const CHOICES: Record<string, string> = {
  project_id: 'projects', client_id: 'clients', cost_center_id: 'cost_centers', bank_account_id: 'bank_accounts', from_bank_account_id: 'bank_accounts', to_bank_account_id: 'bank_accounts', invoice_id: 'invoices', contract_id: 'contracts', custody_id: 'custodies', supply_order_id: 'supply_orders',
};
/** Where the branch of a row is found when it names none itself. */
const OWNERS: [column: string, table: string][] = [['cost_center_id', 'cost_centers'], ['project_id', 'projects'], ['client_id', 'clients'], ['custody_id', 'custodies'], ['employee_id', 'users'], ['user_id', 'users'], ['created_by', 'users']];
const WRITES_A_MINUTE = 120;
const leaves = (value: unknown, path = ''): [path: string, value: unknown][] => (value !== null && typeof value === 'object' ? Object.entries(value).flatMap(([key, inner]) => leaves(inner, path && `${path}.${key}` || key)) : [[path, value]]);

/** Whose money papers a request may read: App\Support\FinanceBranch. */
@Injectable()
export class FinanceScope {
  constructor(private readonly clients: ClientScope, private readonly limiter: RateLimiter) {}

  /** A user tied to a branch sees only that branch, unless allowed to see them all. A branch manager always does. */
  locked = (user: CurrentUser = currentUser()): bigint | null => (user.facts.branchId !== null && (user.isBranchManager || !user.can('finance.branches.view_all')) ? user.facts.branchId : null);

  /** The branch the lists keep to. Only the finance screens do, as in Laravel: others share their lists without it. */
  viewing = (): bigint | null => (/^\/finance(\/|$)/.test(web().req.path) ? this.locked() : null);

  /** The branch on screen: the user's only one, else the chosen one, kept in the session. Null is all of them. */
  async current(): Promise<bigint | null> {
    const locked = this.locked();
    if (locked !== null) return locked;
    const { req, session } = web();
    if ('branch_id' in req.query) {
      const { branch_id: value } = req.query;
      const id = typeof value === 'string' ? /^\d{1,18}$/.exec(value)?.[0] : undefined;
      const [found] = id ? await context().db.$queryRaw<{ id: bigint }[]>`select b.id from branches b where ${this.rows('branches', 'b')} and b.id = ${BigInt(id)}` : [];
      session.put(SESSION, found ? Number(found.id) : null);
    }
    const kept = session.get(SESSION);
    return typeof kept === 'number' ? BigInt(kept) : null;
  }

  async picker() {
    const locked = this.locked();
    const options = await context().db.$queryRaw<{ id: bigint; name: string }[]>`select b.id, b.name from branches b where ${all(this.rows('branches', 'b'), this.limit('branches', locked, 'b'))} order by b.name`;
    return options.length ? { selected: await this.current(), locked: locked !== null, options } : null;
  }

  /** Papers of a branch: by their own branch, else by their project, client, bank or author. */
  limit = (table: string, branch: bigint | null, alias = table): Sql => sql`(${this.ofBranch(table, branch, alias)})`;
  private ofBranch(table: string, branch: bigint | null, alias: string): Sql {
    if (branch === null) return sql`true`;
    if (table === 'branches') return sql`${raw(alias)}.id = ${branch}`;
    if (table === 'vouchers') {
      return any(...Object.entries(VOUCHER_SOURCES).map(([type, source]) => sql`${raw(alias)}.source_type = ${type} and ${raw(alias)}.source_id in (select ${raw(source)}.id from ${raw(source)} where ${this.limit(source, branch)})`));
    }
    const columns = COLUMNS.get(table)!;
    if (columns.has('branch_id')) {
      const own = sql`${raw(alias)}.branch_id = ${branch}`;
      if (table === 'journal_entries') return any(own, sql`${raw(alias)}.id in (select journal_entry_id from journal_entry_lines where branch_id = ${branch})`);
      return table === 'chart_of_accounts' ? any(own, sql`${raw(alias)}.branch_id is null`) : own;
    }
    const links = Object.entries(LINKS).filter(([column]) => columns.has(column));
    return links.length ? any(...links.map(([column, source]) => sql`${raw(`${alias}.${column}`)} in (select id from ${raw(source)} where branch_id = ${branch})`)) : sql`true`;
  }

  /** Rows of the company that are not deleted. */
  private ofCompany(table: string, alias: string, trashed = false): Sql {
    const columns = COLUMNS.get(table)!;
    const own = this.clients.own(alias);
    return all(columns.has('tenant_id') ? (SHARED.has(table) ? any(own, sql`${raw(alias)}.tenant_id is null`) : own) : sql`true`, columns.has('deleted_at') && !trashed ? sql`${raw(alias)}.deleted_at is null` : sql`true`);
  }
  /** Rows this user may read: of the company, and of the user's branch when kept to one. A change counts and checks the papers of every branch, as in Laravel. */
  rows = (table: string, alias = table, trashed = false): Sql => all(this.ofCompany(table, alias, trashed), SCOPED.has(table) && web().req.method === 'GET' ? this.limit(table, this.viewing(), alias) : sql`true`);

  /** Clients a paper may name: old ones that name no company too, as in Laravel's Client::forFinanceContext(). Other lists leave those out. */
  payers = (alias: string): Sql => all(sql`${raw(alias)}.deleted_at is null`, any(this.clients.own(alias), sql`${raw(alias)}.tenant_id is null`));
  payer: Check = async (value, label) => (/^\d{1,18}$/.test(text(value)) && (await context().db.$queryRaw<unknown[]>`select 1 from clients t where ${this.payers('t')} and t.id = ${BigInt(text(value))}`).length ? null : `القيمة المختارة في ${label} غير موجودة.`);

  private async one<T>(table: string, id: bigint, where: Sql = sql`true`): Promise<T | null> {
    return (await context().db.$queryRaw<T[]>`select t.* from ${raw(table)} t where ${this.ofCompany(table, 't')} and t.id = ${id} and ${where}`)[0] ?? null;
  }
  /** The row the address names. A paper of another branch is refused. */
  async find<T>(table: string, id: string): Promise<T> {
    const row = /^\d{1,18}$/.test(id) ? await this.one<T>(table, BigInt(id)) : null;
    if (!row) throw new NotFound();
    if (!EVERY_BRANCH.has(table) && !(await this.one(table, BigInt(id), this.limit(table, this.locked(), 't')))) throw new Refused();
    return row;
  }
  /** A row that a form chooses. */
  chosen = (table: string, where?: Sql): Check => async (value, label) => (/^\d{1,18}$/.test(text(value)) && (await this.one(table, BigInt(text(value)), where)) ? null : `القيمة المختارة في ${label} غير موجودة.`);

  /** The same where Laravel checks against a list of ids. */
  among = (table: string, where?: Sql): Check => async (value, label) => ((await this.chosen(table, where)(value, label)) ? `قيمة ${label} غير مدعومة.` : null);

  /** Before every change: not too many in a minute, and a user kept to one branch names no other. What the changed row already names may stay. */
  async mayWrite(row: object | null = null) {
    const user = currentUser();
    if (!user.isSuperAdmin && this.limiter.hit(`finance:${context().company?.slug ?? ''}:${user.id}`, WRITES_A_MINUTE) < 0) throw new TooManyRequests(WRITES_A_MINUTE, 'تم تجاوز الحد المسموح لطلبات تعديل المالية. انتظر قليلاً ثم أعد المحاولة.');
    await this.keepsToBranch(row);
  }
  async keepsToBranch(row: object | null = null) {
    const locked = this.locked();
    if (locked === null) return;
    for (const [path, value] of leaves(formBody())) {
      const key = path.split('.').at(-1)!;
      if (!/^[1-9]\d{0,17}$/.test(text(value)) || (row && key in row && text(value) === String((row as Record<string, unknown>)[key]))) continue;
      if (await this.isForeign(key, BigInt(text(value)), locked)) throw new ValidationError({ [path]: ['هذا الاختيار تابع لفرع آخر، وصلاحيتك على فرعك فقط'] });
    }
  }
  private async isForeign(key: string, id: bigint, branch: bigint): Promise<boolean> {
    if (key === 'branch_id') return id !== branch;
    if (['account_id', 'offset_account_id'].includes(key)) return ![null, branch].includes((await this.moneyBranches()).get(id) ?? (await this.one<{ branch_id: bigint | null }>('chart_of_accounts', id))?.branch_id ?? null);
    const table = CHOICES[key];
    if (!table) return false;
    const columns = COLUMNS.get(table)!;
    const from = OWNERS.filter(([column]) => columns.has(column)).map(([column, owner]) => sql`(select o.branch_id from ${raw(owner)} o where o.id = t.${raw(column)})`);
    const [row] = await context().db.$queryRaw<{ branch: bigint | null }[]>`select coalesce(${Prisma.join([...(columns.has('branch_id') ? [sql`t.branch_id`] : []), ...from])}) as branch from ${raw(table)} t where ${table === 'clients' ? this.payers('t') : this.ofCompany(table, 't')} and t.id = ${id}`;
    // One that another of its links ties to the branch may be chosen.
    return row !== undefined && ![null, branch].includes(row.branch) && !(await this.one(table, id, this.limit(table, branch, 't')));
  }

  /** The branch of the treasury or bank behind an account. An account several branches share belongs to none. */
  async moneyBranches(): Promise<Map<bigint, bigint | null>> {
    const rows = await context().db.$queryRaw<{ account_id: bigint; branch_id: bigint | null; branches: bigint }[]>`
      select account_id, min(branch_id) as branch_id, count(distinct coalesce(branch_id, 0)) as branches from bank_accounts where deleted_at is null and account_id is not null group by account_id`;
    return new Map(rows.map((row) => [row.account_id, row.branches === 1n ? row.branch_id : null]));
  }
}
