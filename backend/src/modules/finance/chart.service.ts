import { Injectable } from '@nestjs/common';
import { chart_of_accounts, Prisma } from '@prisma/client';
import { ActivityService } from '../../common/activity.service';
import { context, currentUser } from '../../common/context';
import { round } from '../../common/numbers';
import { ClientScope } from '../clients/client-scope';
import type { Tx, Work } from '../clients/records.service';

type Account = chart_of_accounts;
type Data = Partial<Omit<Prisma.chart_of_accountsUncheckedCreateInput, 'id'>>;
export const ACCOUNT = 'App\\Models\\Finance\\ChartOfAccount';
const FIRST_DIGIT: Record<string, string> = { assets: '1', liabilities: '2', equity: '3', revenue: '4', expenses: '5' };
export const ACCOUNT_TYPES = Object.keys(FIRST_DIGIT);
/** Codes the automatic entries look for: such an account is never deleted, and its code is never suggested for another. */
const SYSTEM_CODES = ['1000', '1100', '1200', '1250', '1260', '1270', '1300', '1400', '1590', '1700', '2100', '2210', '2220', '2300', '2350', '2500', '3200', '4100', '5100', '5200', '5300', '5500', '5600', '5700', '5800', '5850', '5900'];
const REFERENCES: [table: string, column: string][] = [
  ['bank_accounts', 'account_id'], ['budgets', 'account_id'], ['expenses', 'account_id'], ['custody_expenses', 'account_id'], ['liabilities', 'account_id'], ['liabilities', 'offset_account_id'], ['supplier_invoices', 'account_id'], ['cheques', 'account_id'],
  ['payments', 'counter_account_id'], ['reconciliations', 'account_id'], ['bank_instrument_movements', 'account_id'],
];
/** What the log of the chart follows, with its label. */
export const LOGGED: Record<string, string> = {
  account_code: 'رقم الحساب', account_name: 'اسم الحساب', account_type: 'النوع', parent_account_id: 'يتبع', branch_id: 'الفرع', opening_balance: 'الرصيد الافتتاحي', is_active: 'الحالة', cost_center_policy: 'مركز التكلفة', analysis_type: 'نوع التحليل',
  activity_type: 'نوع النشاط', activity_type_other: 'اسم النشاط', statement_impact: 'يظهر في', accepts_costs: 'يقبل التكاليف', description: 'الوصف',
};
const ACTIONS: Record<string, string> = { created: 'إضافة', updated: 'تعديل', deleted: 'حذف', restored: 'استعادة', analysis: 'التحليلات' };

export const isDebit = (type: string) => ['assets', 'expenses'].includes(type);
export const defaultImpact = (type: string) => (['revenue', 'expenses'].includes(type) ? 'income_statement' : 'balance_sheet');
/** Fixed assets are investing, loans and equity financing, and the rest operations, suppliers, taxes and depreciation among them. */
export function defaultActivity(type: string, name: string): string {
  if (type === 'equity' || (type === 'liabilities' && /قرض|قروض|تمويل/.test(name))) return 'financing';
  return type === 'assets' && /معدات|[أا]ثاث|[أا]صول|استثمار/.test(name) && !/[إا]هلاك|متداول/.test(name) ? 'investing' : 'operating';
}
/** A code inside the parent's own range (1100 gives 1110, 1110 gives 1111), or the first free hundred of the type. */
export function freeCode(type: string, parent: string | null, codes: Iterable<string>): string {
  const taken = new Set([...codes, ...SYSTEM_CODES]);
  const base = parent ?? `${FIRST_DIGIT[type]}000`;
  const size = /^\d+$/.test(base) ? /0*$/.exec(base)![0].length : 0;
  for (let step = 10 ** (size - 1); size && step >= (parent === null ? 100 : 1); step = Math.floor(step / 10)) {
    for (let code = Number(base) + step; code < Number(base) + 10 ** size; code += step) if (!taken.has(String(code))) return String(code);
  }
  if (parent !== null) { let n = 1; while (taken.has(`${base}${n}`)) n++; return `${base}${n}`; }
  const [digit] = base;
  const last = [...codes].filter((code) => code.startsWith(digit!) && /^\d{4}$/.test(code)).sort().at(-1);
  let code = last ? Number(last) + 1 : Number(`${digit}000`);
  if (!String(code).startsWith(digit!)) code = Number(`${digit}0000`);
  while (taken.has(String(code))) code++;
  return String(code);
}

/** Rows of the company, and old ones that name none. */
export const ownOrShared = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] }; };
const same = (a: unknown, b: unknown) => (a instanceof Prisma.Decimal || b instanceof Prisma.Decimal ? Number(a) === Number(b) : (a ?? null) === (b ?? null));
const kept = (key: string, value: unknown) => (typeof value === 'bigint' ? Number(value) : key === 'opening_balance' ? Number(value).toFixed(2) : value ?? null);

/** Every change to an account goes through here, so that the rules and the log of App\Models\Finance\ChartOfAccount hold on every path. */
@Injectable()
export class ChartService {
  constructor(private readonly scope: ClientScope, private readonly activity: ActivityService) {}

  log = ({ after }: Pick<Work, 'after'>, account: Pick<Account, 'id' | 'account_code' | 'account_name'>, action: string, before: Record<string, unknown> | null = null, now: Record<string, unknown> | null = null, note = `${ACTIONS[action]} حساب`) =>
    after.push(() => this.activity.audit({ type: ACCOUNT, id: account.id, action, before, after: now, description: `${note} (${account.account_code} ${account.account_name})` }));

  /** Codes are unique in the whole database, deleted accounts included. */
  suggest = async (tx: Tx, type: string, parent: Pick<Account, 'account_code'> | null) => freeCode(type, parent?.account_code ?? null, (await tx.chart_of_accounts.findMany({ select: { account_code: true } })).map((row) => row.account_code));

  async create(work: Work, data: Data & { account_code: string; account_name: string; account_type: string }, note?: string): Promise<Account> {
    const now = this.scope.now();
    const parent = data.parent_account_id ? await work.tx.chart_of_accounts.findUnique({ where: { id: BigInt(data.parent_account_id) } }) : null;
    const activity = data.activity_type ?? defaultActivity(data.account_type, data.account_name);
    const account = await work.tx.chart_of_accounts.create({ data: {
      normal_balance: isDebit(data.account_type) ? 'Debit' : 'Credit', statement_impact: defaultImpact(data.account_type), accepts_costs: data.account_type === 'expenses', is_active: true, ...data,
      activity_type: activity, activity_type_other: activity === 'other' ? data.activity_type_other ?? null : null, ...(parent && { level: parent.level + 1 }), created_at: now, updated_at: now,
    } });
    this.log(work, account, 'created', null, Object.fromEntries(['account_code', 'account_name', 'account_type', 'parent_account_id', 'branch_id', 'opening_balance'].map((key) => [key, kept(key, account[key as keyof Account])])), note);
    return account;
  }

  async update(work: Work, account: Account, given: Data, note?: string): Promise<Account> {
    const { tx } = work;
    const data: Data = { ...given };
    const type = data.account_type ?? account.account_type;
    if ((data.activity_type ?? account.activity_type) !== 'other') data.activity_type_other = null;
    if (type !== account.account_type) {
      data.normal_balance = isDebit(type) ? 'Debit' : 'Credit';
      if ((data.statement_impact === undefined || data.statement_impact === account.statement_impact) && !['cash_flow', 'equity_changes'].includes(account.statement_impact ?? '')) data.statement_impact = defaultImpact(type);
    }
    // The balance is the opening one and what was posted, so it moves by the same difference.
    if (data.opening_balance !== undefined) data.current_balance = round(Number(account.current_balance) + Number(data.opening_balance) - Number(account.opening_balance));
    if (data.parent_account_id !== undefined && data.parent_account_id !== account.parent_account_id) {
      data.level = data.parent_account_id === null ? 1 : ((await tx.chart_of_accounts.findUnique({ where: { id: BigInt(data.parent_account_id) } }))?.level ?? 0) + 1;
    }
    const changes = Object.fromEntries(Object.entries(data).filter(([key, value]) => value !== undefined && !same(value, account[key as keyof Account]))) as Data;
    if (!Object.keys(changes).length) return account;
    const now = this.scope.now();
    const saved = await tx.chart_of_accounts.update({ where: { id: account.id }, data: { ...changes, updated_at: now } });
    if ('level' in changes) for (const child of await tx.chart_of_accounts.findMany({ where: { parent_account_id: account.id, deleted_at: null } })) await this.update(work, child, { level: saved.level + 1 });
    if ('current_balance' in changes || 'opening_balance' in changes) await this.followBank(tx, saved);
    const fields = Object.keys(LOGGED).filter((key) => key in changes);
    const of = (row: Account) => Object.fromEntries(fields.map((key) => [key, kept(key, row[key as keyof Account])]));
    if (fields.length) this.log(work, saved, 'updated', of(account), of(saved), note);
    return saved;
  }

  /** Why an account may not stand under another. */
  async parentError(account: Pick<Account, 'id'> | null, parentId: bigint | null, type: string): Promise<string | null> {
    if (!parentId) return null;
    const accounts = new Map((await context().db.chart_of_accounts.findMany({ where: { ...ownOrShared(), deleted_at: null }, select: { id: true, parent_account_id: true, account_type: true } })).map((row) => [row.id, row]));
    const parent = accounts.get(parentId);
    if (!parent) return 'الحساب الرئيسي غير موجود';
    if (parent.account_type !== type) return 'الحساب الرئيسي لازم يكون من نفس نوع الحساب';
    const seen = new Set<bigint>();
    for (let up: typeof parent | undefined = parent; up && !seen.has(up.id); up = up.parent_account_id === null ? undefined : accounts.get(up.parent_account_id)) {
      if (up.id === account?.id) return 'لا يمكن وضع الحساب تحت نفسه أو تحت حساب متفرع منه';
      seen.add(up.id);
    }
    return null;
  }
  /** What may not change in an account that stands, by field. */
  async changeErrors(account: Account, { type = account.account_type, parentId = account.parent_account_id, active = true }: { type?: string; parentId?: bigint | null; active?: boolean }): Promise<Record<string, string[]>> {
    const { db } = context();
    const parent = await this.parentError(account, parentId, type);
    return {
      ...(parent && { parent_account_id: [parent] }),
      ...(type !== account.account_type && (await db.chart_of_accounts.count({ where: { parent_account_id: account.id, deleted_at: null } })) > 0 && { account_type: ['لا يمكن تغيير نوع حساب تحته حسابات فرعية'] }),
      ...(account.is_active && !active && (await db.journal_entry_lines.count({ where: { account_id: account.id, journal_entries: { status: 'posted' } } })) > 0
        && { is_active: ['لا يمكن تعطيل حساب له حركات في قيود مرحّلة. حفاظاً على الدفاتر يرجى إبقاء الحساب نشطاً أو عدم استخدامه في قيود جديدة فقط.'] }),
    };
  }

  /** The balance of the bank or treasury behind an account follows it. An account shared by several cannot say which of them moved. */
  async followBank(tx: Tx, account: Account) {
    const banks = await tx.bank_accounts.findMany({ where: { account_id: account.id, deleted_at: null, ...ownOrShared() } });
    if (banks.length === 1) await tx.bank_accounts.update({ where: { id: banks[0]!.id }, data: { balance: round(Number(account.current_balance) + (Number(account.opening_balance) ? 0 : Number(banks[0]!.opening_balance))), updated_at: this.scope.now() } });
  }

  /** Why an account may not be deleted. Papers deleted since still name it, and may come back. */
  async deletionBlocker(account: Account): Promise<string | null> {
    const { db: tx } = context();
    if (await tx.journal_entry_lines.count({ where: { account_id: account.id } })) return 'لا يمكن حذف حساب يحتوي على معاملات';
    if (await tx.chart_of_accounts.count({ where: { parent_account_id: account.id, deleted_at: null } })) return 'لا يمكن حذف حساب يحتوي على حسابات فرعية';
    if (account.system_key || SYSTEM_CODES.includes(account.account_code)) return 'هذا حساب أساسي يستخدمه النظام في القيود التلقائية ولا يمكن حذفه';
    if (Math.abs(Number(account.opening_balance)) >= 0.01) return 'لا يمكن حذف حساب له رصيد افتتاحي';
    for (const [table, column] of REFERENCES) {
      const found = await tx.$queryRaw<unknown[]>`select 1 from ${Prisma.raw(table)} where ${Prisma.raw(column)} = ${account.id} limit 1`;
      if (found.length) return 'لا يمكن حذف حساب مستخدم في مستندات (خزينة أو بنك أو مصروف أو موازنة أو التزام)';
    }
    return null;
  }
}
