import { Injectable } from '@nestjs/common';
import { audit_logs, chart_of_accounts, Prisma } from '@prisma/client';
import { currentUser } from '../../common/context';
import { amount, called, Check, flag, formBody, nullable, sometimes, string, validForm, wrongFields } from '../../common/fields';
import { Cell, Imports, words, wrong } from '../../common/imports.service';
import { ClientRecords, Work } from '../clients/records.service';
import { flagged } from '../inventory/lookups';
import { LABELS, shownLogs } from './account-log';
import { ANALYSIS_COLUMNS, COLUMNS } from './account-sheets';
import { ChartService, defaultImpact, isDebit, LOGGED, ownOrShared } from './chart.service';
import { FinanceLists } from './lists';

type Account = chart_of_accounts;
type Row<T extends object> = Record<keyof T, string | null>;
type AccountRow = Row<typeof COLUMNS>;
type Data = Partial<Pick<Account, 'account_code' | 'account_name' | 'account_type' | 'parent_account_id' | 'branch_id' | 'is_active' | 'activity_type' | 'activity_type_other' | 'statement_impact' | 'description'>> & { opening_balance?: number };
interface Change { row: number; action: string; account: string; before: object | null; after: object | null }

const [MOST_ACCOUNTS, MOST_ANALYSES, SHOWN] = [1000, 5000, 200];
const squish = (value: string) => value.trim().replace(/\s+/gu, ' ');
/** Undoes a preview, and carries what it found. */
class Preview extends Error { constructor(readonly result: object) { super(); } }

/** The rows of a page under known titles, by their number in the file. Null: this is another page. */
function rowsOf<T extends object>([head = [], ...rows]: Cell[][], columns: T, needed: keyof T): Map<number, Row<T>> | null {
  const names = Object.keys(columns) as (keyof T)[];
  const keys = head.map((title) => names.find((name) => columns[name] === words(title).trim()));
  if (!keys.includes(needed)) return null;
  const read = rows.map((cells, i): [number, Row<T>] => [i + 2, Object.fromEntries(names.map((name) => [name, words(cells[keys.lastIndexOf(name)]).trim() || null])) as Row<T>]);
  return new Map(read.filter(([, row]) => Object.values(row).some((value) => value !== null)));
}

/**
 * The chart of accounts read from a sheet: all of it or nothing. A number that is there changes its account, and an empty cell changes nothing in it. App\Imports\ChartOfAccountsImport.
 * The preview does the same work and undoes it, so it shows what will be stored.
 */
@Injectable()
export class AccountsImport {
  constructor(private readonly sheets: Imports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly chart: ChartService) {}

  async run() {
    const pages = [...(await this.sheets.read(validForm, { confirm: sometimes(flag) })).values()];
    const confirmed = flagged(formBody().confirm);
    const first = <T>(read: (page: Cell[][]) => T | null) => pages.map(read).find((rows) => rows !== null) ?? null;
    const accounts = first((page) => rowsOf(page, COLUMNS, 'account_name'));
    const analyses = first((page) => rowsOf(page, ANALYSIS_COLUMNS, 'general'));
    if (!accounts && !analyses) wrong('أعمدة الملف غير مطابقة، استخدم النموذج المتاح للتحميل');
    if ((accounts?.size ?? 0) > MOST_ACCOUNTS || (analyses?.size ?? 0) > MOST_ANALYSES) wrong(`الحد الأقصى ${MOST_ACCOUNTS} حساب و${MOST_ANALYSES} تحليل في الملف الواحد`);
    if (!accounts?.size && !analyses?.size) wrong('الملف لا يحتوي على حسابات');
    type Result = Awaited<ReturnType<Reading['result']>>;
    try {
      const result = await this.sheets.together(() => this.records.transaction(async (work) => {
        const reading = new Reading(work, this.lists, this.records, this.chart);
        const errors: string[] = [];
        for (const [number, row] of accounts ?? []) { const error = await reading.account(row, number); if (error) errors.push(`صف ${number}: ${error}`); }
        for (const [number, row] of analyses ?? []) { const error = await reading.analysis(row); if (error) errors.push(`التحليلات، صف ${number}: ${error}`); }
        if (errors.length) wrong([...errors.slice(0, 20), ...(errors.length > 20 ? [`${errors.length - 20} أخطاء أخرى`] : [])].join('\n'));
        const found = await reading.result();
        if (!confirmed) throw new Preview(found);
        return found;
      }));
      return { confirmed, ...result };
    } catch (error) {
      if (error instanceof Preview) return { confirmed, ...(error.result as Result) };
      throw error;
    }
  }
}

class Reading {
  private readonly counts = { added: 0, updated: 0, same: 0, analyses: 0 };
  private readonly changes: Change[] = [];
  /** The row that spoke of each account. */
  private readonly seen = new Map<bigint, number>();
  private readonly mayEdit = currentUser().can('finance.chart_of_accounts.edit');
  private readonly locked: bigint | null;
  constructor(private readonly work: Work, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly chart: ChartService) { this.locked = lists.scope.locked(); }

  async result() {
    const changes = await shownLogs(this.lists.scope, this.changes.slice(0, SHOWN).map(({ before, after }) => ({ old_values: before, new_values: after, created_at: new Date() }) as unknown as audit_logs));
    return { errors: [], rows: this.changes.slice(0, SHOWN).map(({ row, action, account }, i) => ({ row, action, account, changes: changes[i]!.changes })), ...this.counts };
  }
  private find = (where: Prisma.chart_of_accountsWhereInput) => this.work.tx.chart_of_accounts.findFirst({ where: { AND: [ownOrShared(), where] }, orderBy: { id: 'asc' } });

  async account(row: AccountRow, number: number): Promise<string | null> {
    const long = (max: number): Check => (value, label) => string(max)(value, label);
    const errors = Object.values(await wrongFields(row, Object.fromEntries(([['account_code', long(20)], ['account_name', long(255)], ['opening_balance', amount(0, 9_999_999_999_999)], ['activity_type_other', long(100)]] as const).map(([name, check]) => [name, called(COLUMNS[name], nullable(check))])))).flat();
    if (errors.length) return errors.join('، ');
    const data: Record<string, unknown> = {};
    for (const name of ['account_code', 'account_name', 'activity_type_other', 'description'] as const) if (row[name] !== null) data[name] = row[name];
    if (row.opening_balance !== null) data.opening_balance = Number(row.opening_balance);
    for (const [field, options] of Object.entries(LABELS)) {
      const written = row[field as keyof AccountRow];
      if (written === null) continue;
      const key = Object.keys(options).find((one) => options[one] === written);
      if (key === undefined) {
        // JavaScript puts 0 before 1; the words are said the other way round.
        const said = Object.values(options);
        return `${COLUMNS[field as keyof AccountRow]} غير معروف. اكتب: ${('1' in options ? said.reverse() : said).join(' أو ')}`;
      }
      data[field] = '1' in options ? key === '1' : key;
    }
    const parent = row.parent_code ? await this.find({ account_code: row.parent_code, deleted_at: null }) : null;
    if (row.parent_code && !parent) return `الحساب العام ${row.parent_code} غير موجود في النظام ولا في صف سابق`;
    if (parent) data.parent_account_id = parent.id;
    if (row.branch) {
      const { tenantId } = currentUser();
      const branch = await this.work.tx.branches.findFirst({ where: { name: row.branch, deleted_at: null, ...(tenantId === null ? {} : { tenant_id: tenantId }) }, orderBy: { id: 'asc' } });
      if (!branch) return `الفرع «${row.branch}» غير موجود`;
      if (this.locked !== null && branch.id !== this.locked) return 'هذا الفرع خارج صلاحيتك';
      data.branch_id = branch.id;
    }
    const given = data as Data;

    // Without a number, the same name under the same general account is the same account: a file sent twice repeats nothing.
    const account = row.account_code ? await this.find({ account_code: row.account_code })
      : row.account_name === null ? null : await this.find({ account_name: row.account_name, parent_account_id: parent?.id ?? null, deleted_at: null, ...(given.account_type && { account_type: given.account_type }) });
    if (account?.deleted_at) return `الرقم ${row.account_code} محجوز لحساب في سلة المحذوفات، استعده أو غيّر الرقم`;
    // Numbers are unique in the whole database, other companies included.
    if (!account && row.account_code && (await this.work.tx.chart_of_accounts.count({ where: { account_code: row.account_code } }))) return `الرقم ${row.account_code} مستخدم من قبل، اختر رقماً آخر`;
    if (account && this.seen.has(account.id)) return `الحساب مكرر، مذكور في صف ${this.seen.get(account.id)}`;

    const type = given.account_type ?? account?.account_type ?? parent?.account_type;
    if (!account && !row.account_name) return 'اسم الحساب مطلوب';
    if (!type) return `اكتب نوع الحساب الرئيسي: ${Object.values(LABELS.account_type!).join(' أو ')}`;
    if (given.statement_impact && ![defaultImpact(type), 'cash_flow', 'equity_changes'].includes(given.statement_impact)) return '«يظهر في» لا يناسب نوع الحساب';
    if (given.activity_type === 'other' && !row.activity_type_other) return 'اكتب اسم النشاط الآخر';
    return account ? this.change(account, given, number) : this.add({ ...given, account_type: type }, parent, number);
  }

  private async add(data: Data & { account_type: string }, parent: Account | null, number: number): Promise<string | null> {
    const error = await this.chart.parentError(null, parent?.id ?? null, data.account_type);
    if (error) return error;
    const opening = data.opening_balance ?? 0;
    const account = await this.chart.create(this.work, {
      ...data, account_name: data.account_name!, tenant_id: currentUser().tenantId, account_code: data.account_code ?? (await this.chart.suggest(this.work.tx, data.account_type, parent)), opening_balance: opening, current_balance: opening,
      normal_balance: isDebit(data.account_type) ? 'Debit' : 'Credit',
    }, 'إضافة من ملف Excel');
    this.done('added', account, number, null, this.plain(account, ['account_type', 'parent_account_id', 'branch_id', 'opening_balance']));
    return null;
  }

  private async change(account: Account, data: Data, number: number): Promise<string | null> {
    const fields = Object.keys(LOGGED).filter((field) => { const [now, was] = [data[field as keyof Data], account[field as keyof Account]]; return now !== undefined && (field === 'opening_balance' ? Number(was) !== now : (was ?? null) !== now); });
    if (!fields.length) { this.done('same', account, number); return null; }
    if (!this.mayEdit) return `الحساب ${account.account_code} موجود، وتعديله يحتاج صلاحية تعديل الحسابات`;
    if (this.locked !== null && ![null, this.locked].includes((await this.lists.scope.moneyBranches()).get(account.id) ?? account.branch_id)) return 'هذا الحساب تابع لفرع خارج صلاحيتك';
    const changes = Object.fromEntries(fields.map((field) => [field, data[field as keyof Data]])) as Data;
    const errors = Object.values(await this.chart.changeErrors(account, { type: changes.account_type, parentId: changes.parent_account_id, active: changes.is_active })).flat();
    if (errors.length) return errors.join('، ');
    const saved = await this.chart.update(this.work, account, changes, 'تعديل من ملف Excel');
    this.done('updated', saved, number, this.plain(account, fields), this.plain({ ...account, ...changes }, fields));
    return null;
  }

  private plain = (row: object, fields: string[]) => Object.fromEntries(fields.map((field) => { const value = (row as Record<string, unknown>)[field]; return [field, typeof value === 'bigint' || value instanceof Prisma.Decimal ? Number(value) : value]; }));
  private done(action: 'added' | 'updated' | 'same', account: Account, number: number, before: object | null = null, after: object | null = null) {
    this.seen.set(account.id, number);
    this.counts[action]++;
    if (action !== 'same') this.changes.push({ row: number, action, account: `${account.account_code} ${account.account_name}`, before, after });
  }

  async analysis(row: Row<typeof ANALYSIS_COLUMNS>): Promise<string | null> {
    const account = row.account_code === null ? null : await this.find({ account_code: row.account_code, deleted_at: null });
    if (!account) return `الحساب ${row.account_code ?? ''} غير موجود`;
    if (!row.general) return 'التحليل العام مطلوب';
    if ([row.general, row.special].some((name) => [...(name ?? '')].length > 150)) return 'اسم التحليل أطول من 150 حرفاً';
    let [above, path]: [bigint | null, string] = [null, ''];
    for (const name of [row.general, row.special]) {
      if (!name) continue;
      const tidy = squish(name);
      let found: { id: bigint } | null = await this.work.tx.account_analyses.findFirst({ where: { account_id: account.id, parent_id: above, name: tidy } });
      if (!found) {
        if (!this.mayEdit) return 'إضافة التحليلات تحتاج صلاحية تعديل الحسابات';
        const now = this.records.now();
        found = await this.work.tx.account_analyses.create({ data: { account_id: account.id, parent_id: above, name: tidy, tenant_id: account.tenant_id ?? currentUser().tenantId, created_at: now, updated_at: now } });
        this.counts.analyses++;
        this.chart.log(this.work, account, 'analysis', null, null, `إضافة تحليل من ملف Excel: ${path}${tidy}`);
      }
      [above, path] = [found.id, `${tidy} › `];
    }
    return null;
  }
}
