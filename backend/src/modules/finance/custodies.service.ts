import { Injectable } from '@nestjs/common';
import { custodies, custody_expenses, Prisma } from '@prisma/client';
import { currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { NotificationsService } from '../../common/notifications.service';
import { round, sum } from '../../common/numbers';
import { ClientScope } from '../clients/client-scope';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { LedgerService, Line, Rejected } from './ledger.service';
import { VoucherService } from './voucher.service';

export const [CUSTODY, CUSTODY_EXPENSE] = ['App\\Models\\Custody', 'App\\Models\\CustodyExpense'];
const [GIVEN, SETTLED, RETURNED] = ['قيد تلقائي من اعتماد العهدة', 'قيد تلقائي من تسوية العهدة', 'قيد تلقائي من رد متبقي العهدة'];
type Change = Prisma.custodiesUncheckedUpdateInput;

/** Money given to employees, and its entries: App\Models\Custody with the custody part of JournalEntryService. */
@Injectable()
export class CustodiesService {
  constructor(private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly ledger: LedgerService, private readonly vouchers: VoucherService, private readonly notifications: NotificationsService) {}
  private now = () => this.scope.now();

  /** Runs a change on the custody as it is now, with nobody else changing it meanwhile. */
  change = <T>(id: bigint, work: (work: Work, custody: custodies) => Promise<T>) => this.records.transaction(async (own) => {
    await own.tx.$queryRaw`select id from custodies where id = ${id} for update`;
    const done = await work(own, await own.tx.custodies.findUniqueOrThrow({ where: { id } }));
    // Laravel keeps the counts of the list for two minutes.
    own.after.push(() => web().cache.forget('custody_index_stats'));
    return done;
  });
  /** What is left always follows from the other amounts. */
  async save(work: Work, custody: custodies, data: Change): Promise<custodies> {
    const { tx } = work;
    const saved = await tx.custodies.update({ where: { id: custody.id }, data: { ...data, updated_at: this.now() } });
    if (saved.status === 'approved' && custody.status !== 'approved') await this.ledger.assertOpen(work, this.now(), 'error');
    await tx.$executeRaw`update custodies set remaining_amount = amount + collected_amount - total_expenses where id = ${custody.id}`;
    await this.vouchers.issue(work, 'custody', custody.id);
    return tx.custodies.findUniqueOrThrow({ where: { id: custody.id } });
  }

  /** One series for each company and year, counting deleted ones too. */
  private async nextCode(tx: Tx, tenantId: bigint | null) {
    const prefix = `CUST-${this.now().getUTCFullYear()}-`;
    await tx.$executeRaw`select pg_advisory_xact_lock(hashtext(${`custody_code:${tenantId}`}))`;
    const [last] = await tx.$queryRaw<{ n: number | null }[]>`select max(substring(code from ${prefix.length + 1}::int for 9)::int)::int as n from custodies where tenant_id is not distinct from ${tenantId}::bigint and code ~ ${`^${prefix}[0-9]+$`}`;
    const next = (last?.n ?? 0) + 1;
    if (next > 9999) throw new Rejected('نفاد تسلسل أرقام العهد لهذا العام.');
    return prefix + String(next).padStart(4, '0');
  }
  async create(data: Omit<Prisma.custodiesUncheckedCreateInput, 'code' | 'status'>, active: boolean): Promise<custodies> {
    const [{ id, tenantId }, now] = [currentUser(), this.now()];
    const custody = await this.records.transaction(async (work) => {
      const { tx } = work;
      if (active) await this.ledger.assertOpen(work, now, 'error');
      const row = await tx.custodies.create({ data: {
        ...data, tenant_id: tenantId, code: await this.nextCode(tx, tenantId), status: active ? 'approved' : 'pending_admin_approval', remaining_amount: data.amount, created_by: id, created_at: now, updated_at: now,
        ...(active && { accountant_approved_by: id, accountant_approved_at: now, admin_approved_by: id, admin_approved_at: now }),
      } });
      await this.vouchers.issue(work, 'custody', row.id);
      if (active) await this.activate(work, row);
      work.after.push(() => web().cache.forget('custody_index_stats'));
      return row;
    });
    if (!active) await this.tell(custody, 'info', 'عهدة جديدة باسمك', `سُجّلت لك عهدة رقم ${custody.code} بمبلغ ${pounds(custody.amount)} ج.م. وتنتظر اعتماد الأدمن. ستتلقى إشعاراً عند التفعيل.`, 'عرض العهدة', 'tabler-wallet');
    return custody;
  }
  private async tell(custody: custodies, type: 'info' | 'success', title: string, message: string, label: string, icon: string) {
    await this.notifications.send([custody.employee_id], { type, title, message, path: `/custodies/${custody.id}`, label, icon, priority: type === 'success' ? 'high' : 'normal', meta: { custody_id: Number(custody.id) } });
  }
  tellReassigned = (custody: custodies) => this.tell(custody, 'info', 'تعيينك على عهدة', `تم تعيينك كصاحب عهدة ${custody.code}. يمكنك متابعة السجل من صفحة العهدة.`, 'عرض العهدة', 'tabler-user-plus');

  // Entries

  private employee = async (tx: Tx, { employee_id: id, tenant_id: tenantId }: custodies) => (await tx.users.findFirst({ where: { id, deleted_at: null, ...(tenantId !== null && { tenant_id: tenantId }) }, select: { name: true } }))?.name ?? 'موظف';
  private advances = (tx: Tx, { tenant_id: tenantId }: custodies) => this.ledger.needAccount(tx, tenantId, 'assets', '1300', 'عهدة موظفين');
  private costs = (tx: Tx, { tenant_id: tenantId }: custodies) => this.ledger.needAccount(tx, tenantId, 'expenses', '5200', 'مصروفات عامة');

  /** Money left the treasury: the final approval. One that has an entry already gets no other. */
  async activate(work: Work, custody: custodies) {
    if (!custody.payment_method) throw new ValidationError({ error: ['حدد طريقة الدفع من تعديل العهدة قبل اعتمادها'] });
    if (!(await work.tx.journal_entries.count({ where: { reference_type: CUSTODY, reference_id: custody.id } }))) await this.ledger.guarded(work, custody.tenant_id, () => this.give(work, custody));
    work.after.push(() => this.tell(custody, 'success', 'تم اعتماد عهدتك', `يمكنك الآن تسجيل الرسوم والأتعاب/المصروفات وإرفاق المستندات (فواتير، صور، PDF) للعهدة ${custody.code}.`, 'فتح العهدة', 'tabler-circle-check'));
  }
  async give(work: Work, custody: custodies, amount = Number(custody.amount), date = custody.admin_approved_at ?? custody.created_at ?? this.now()) {
    const { tx } = work;
    const label = `عهدة ${custody.code} - ${await this.employee(tx, custody)}`;
    await this.ledger.book(work, { tenantId: custody.tenant_id, date, description: label, narration: GIVEN, reference: [CUSTODY, custody.id], source: custody }, [
      { account: (await this.advances(tx, custody)).id, description: label, debit: amount, credit: 0 },
      { account: await this.ledger.payFrom(tx, custody.tenant_id, custody.payment_method, custody.bank_account_id, custody), description: `صرف عهدة ${custody.code}`, debit: 0, credit: amount },
    ], custody.cost_center_id);
  }
  private given = async (tx: Tx, custody: custodies) => (await this.ledger.live(tx, [CUSTODY, custody.id])).filter((entry) => entry.narration === GIVEN);
  /** After a correction the old entries are undone, and one with the new amount is dated today. */
  async giveAgain(work: Work, custody: custodies) {
    for (const entry of await this.given(work.tx, custody)) await this.ledger.reverse(work, entry);
    await this.give(work, custody, undefined, this.now());
  }

  /** An approved expense is taken from the custody and booked. */
  async spend(work: Work, custody: custodies, expense: custody_expenses): Promise<bigint> {
    const { tx } = work;
    const label = `مصروف عهدة ${custody.code} - ${expense.description}`;
    const advances = await this.advances(tx, custody);
    const costs = await this.ledger.account(tx, custody.tenant_id, 'expenses', '5200');
    if (!costs) throw new Rejected('يجب إعداد حسابي عهدة الموظفين (1300) والمصروفات العامة (5200) في دليل الحسابات');
    const amount = Number(expense.amount);
    await this.ledger.book(work, { tenantId: custody.tenant_id, date: expense.expense_date, description: label, narration: 'قيد تلقائي من اعتماد مصروف العهدة', reference: [CUSTODY_EXPENSE, expense.id], source: { custody_id: custody.id, cost_center_id: expense.cost_center_id, created_by: expense.created_by } }, [
      { account: expense.account_id ?? costs.id, analysis: expense.analysis_id, description: label, debit: amount, credit: 0, center: expense.cost_center_id ?? custody.cost_center_id },
      { account: advances.id, description: label, debit: 0, credit: amount, center: null },
    ]);
    return (await this.ledger.live(tx, [CUSTODY_EXPENSE, expense.id])).at(-1)!.id;
  }
  takeBack = async (work: Work, { id }: custody_expenses) => { for (const entry of await this.ledger.live(work.tx, [CUSTODY_EXPENSE, id])) await this.ledger.reverse(work, entry, false, 'إلغاء اعتماد مصروف عهدة'); };
  renewed = (work: Work, id: bigint) => this.vouchers.issue(work, 'custody_renewal', id);
  /** What was spent, once an expense was approved, taken back, or deleted. */
  async count(work: Work, custody: custodies) {
    const { _sum } = await work.tx.custody_expenses.aggregate({ where: { custody_id: custody.id, status: 'approved', deleted_at: null }, _sum: { amount: true } });
    if (Number(_sum.amount ?? 0) === Number(custody.total_expenses)) { await this.vouchers.issue(work, 'custody', custody.id); return custody; }
    return this.save(work, custody, { total_expenses: _sum.amount ?? 0 });
  }

  /** The second signature: old expenses that never had an entry are booked now, and what is left goes back where it came from. */
  async settle(work: Work, custody: custodies) {
    const { tx } = work;
    if (await tx.journal_entries.count({ where: { reference_type: CUSTODY, reference_id: custody.id, narration: SETTLED } })) return;
    const [advances, date, center] = [await this.advances(tx, custody), custody.settled_at ?? this.now(), custody.cost_center_id];
    const about = { tenantId: custody.tenant_id, date, reference: [CUSTODY, custody.id] as [string, bigint], source: custody };
    const approved = await tx.custody_expenses.findMany({ where: { custody_id: custody.id, status: 'approved', deleted_at: null }, orderBy: { id: 'asc' } });
    const old = approved.filter((row) => row.journal_entry_id === null);
    const spent = round(Number(custody.total_expenses) - sum(approved.filter((row) => row.journal_entry_id !== null).map((row) => row.amount)));
    const given = await this.given(tx, custody);
    if (spent > 0) {
      const costs = (await this.costs(tx, custody)).id;
      const name = await this.employee(tx, custody);
      const label = `تسوية عهدة ${custody.code} - ${name}`;
      const groups = new Map<string, Line>();
      const add = (account: bigint, analysis: bigint | null, at: bigint | null, amount: number) => {
        const key = `${account}-${analysis}-${at}`;
        const line = groups.get(key) ?? { account, analysis, center: at, description: `تسوية عهدة ${custody.code} - مصروفات مستهلكة - ${name}`, debit: 0, credit: 0 };
        groups.set(key, { ...line, debit: round(line.debit + amount) });
      };
      for (const row of old) add(row.account_id ?? costs, row.analysis_id, row.cost_center_id ?? center, Number(row.amount));
      const rest = round(spent - sum(old.map((row) => row.amount)));
      if (rest) add(costs, null, center, rest);
      await this.ledger.book(work, { ...about, description: label, narration: SETTLED }, [...groups.values(), { account: advances.id, description: label, debit: 0, credit: spent }], center);
    }
    const left = round(sum(given.map((entry) => entry.total_debit)) + Number(custody.collected_amount) - Number(custody.total_expenses));
    if (left > 0) {
      const last = given.at(-1);
      const line = last && (await tx.journal_entry_lines.findFirst({ where: { journal_entry_id: last.id, credit_amount: { gt: 0 } }, orderBy: { id: 'asc' } }));
      const cash = line?.account_id ?? (await this.ledger.cashAccount(tx, custody.tenant_id))?.id;
      if (!cash) throw new Rejected('يجب إعداد حساب عهدة موظفين (1300) وحساب نقدي في دليل الحسابات');
      const label = `رد متبقي العهدة ${custody.code}`;
      await this.ledger.book(work, { ...about, description: label, narration: RETURNED }, [{ account: cash, description: label, debit: left, credit: 0 }, { account: advances.id, description: label, debit: 0, credit: left }]);
    }
  }
}
export const pounds = (value: unknown) => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
