import { budgets, Prisma } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round, sum } from '../../common/numbers';
import { all, Sql } from '../clients/client-scope';
import type { Tx } from '../clients/records.service';
import type { ClientScope } from '../clients/client-scope';
import { metaOf } from '../clients/stages';
import { Books, NOT_CLOSING, ORIGINAL, Period, spanOf } from './books';
import { addDays, Day, daysBetween, monthEnd, monthStart, Range } from './days';
import type { FinanceScope } from './finance-scope';

const { sql } = Prisma;
type Money = Prisma.Decimal;
const EXPENSE_METHODS: Record<string, string> = { cash: 'نقد', bank_transfer: 'تحويل بنكي', instapay: 'إنستاباي', credit_card: 'بطاقة ائتمانية', cheque: 'شيك', online: 'دفع إلكتروني', other: 'أخرى' };
const METHODOLOGY = 'الربحية = المحصّل فعلياً من العميل في الفترة (دفعات كاملة وجزئية ودفعات فواتير ملفات العملاء) − (مصاريف المشروع المعتمدة/المدفوعة + مصروفات العهد + المرتبات + المواد والتكاليف الأخرى المرحّلة على مركز تكلفة المشروع + ضريبة ورسوم الفواتير). الهامش = الربح ÷ صافي الإيراد التشغيلي (قبل الضريبة). «الموازنة» و«فعليها» لمركز تكلفة المشروع عن مدة الموازنة نفسها.';
const OPEN = sql`i.status in ('sent', 'partially_paid', 'overdue')`;
export const egp = (amount: unknown, rate: unknown) => round(Number(amount ?? 0) * Number(rate ?? 1));
export const groupBy = <T, K>(rows: T[], key: (row: T) => K) => { const groups = new Map<K, T[]>(); for (const row of rows) groups.set(key(row), [...(groups.get(key(row)) ?? []), row]); return groups; };
type Totals = Record<'client_total' | 'tax_and_fees' | 'net_revenue' | 'expenses' | 'direct_expenses' | 'custody_expenses' | 'salaries' | 'other_costs' | 'deductions' | 'invoice_count' | 'revenue' | 'costs' | 'profit' | 'margin', number>;
export interface ProjectRow extends Totals { project_id: bigint; project_name: string; client_name: string | null; budget_amount: number | null; budget_actual: number | null }
const bucketOf = (late: number) => (late > 90 ? 'over_90' : late > 60 ? '61_90' : late > 30 ? '31_60' : 'current');

/** Reports read from papers rather than from the ledger alone: who owes, a client's account, expenses, and what each project earned. */
export class MoneyReports {
  constructor(private readonly books: Books, private readonly scope: FinanceScope, private readonly clients: ClientScope) {}
  private get branch() { return this.books.branch; }
  private rows = (table: string, alias: string, trashed = false) => this.scope.rows(table, alias, trashed);
  /** Papers of a branch by the branch of their entry, so that their figures agree with the statements. */
  private inBranch = (alias: Sql, reference: string) => (this.branch === null ? sql`true` : sql`${alias}.id in (select j.reference_id from journal_entries j where ${this.rows('journal_entries', 'j')} and j.reference_type = ${reference} and j.branch_id = ${this.branch})`);

  /** Unpaid invoices on a day, by how late they are. An invoice paid in full after that day is left out by its status, as in Laravel. */
  async receivable(day: Day) {
    const rows = await context().db.$queryRaw<{ invoice_number: string | null; client_name: string; invoice_date: Date; due_date: Date | null; total: Money; exchange_rate: Money; paid: Money | null; credited: Money | null }[]>`
      select i.invoice_number, i.client_name, i.invoice_date, i.due_date, i.total, i.exchange_rate, ${this.paidOf(day)} as paid, ${this.creditedOf(day)} as credited
      from invoices i where ${this.rows('invoices', 'i')} and ${OPEN} and i.invoice_date <= ${day}::date and ${this.inBranch(sql`i`, 'invoice')} order by i.id`;
    const totals: Record<string, number> = { not_due: 0, current: 0, '31_60': 0, '61_90': 0, over_90: 0 };
    const invoices = rows.flatMap((row) => {
      const [total, paid, credited] = [egp(row.total, row.exchange_rate), egp(row.paid, row.exchange_rate), egp(row.credited, row.exchange_rate)];
      const remaining = round(total - credited - paid);
      if (remaining <= 0) return [];
      const late = daysBetween(row.due_date ? dayText(row.due_date) : this.books.today, day);
      const age = late < 0 ? 'not_due' : bucketOf(late);
      totals[age]! += remaining;
      return [{ invoice_number: row.invoice_number, client_name: row.client_name, invoice_date: dayText(row.invoice_date), due_date: row.due_date ? dayText(row.due_date) : '', total, credited, paid, remaining, days_past_due: late, age_category: age }];
    });
    return { date: day, invoices, totals, grand_total: sum(Object.values(totals)) };
  }
  private paidOf = (day: Day | null) => sql`(select sum(p.amount) from payments p where p.invoice_id = i.id and p.status = 'completed' and ${this.rows('payments', 'p')} ${day ? sql`and p.payment_date <= ${day}::date` : Prisma.empty})`;
  private creditedOf = (day: Day | null) => sql`(select sum(c.amount) from credit_notes c where c.invoice_id = i.id and c.status = 'applied' and ${this.rows('credit_notes', 'c')} ${day ? sql`and c.issue_date <= ${day}::date` : Prisma.empty})`;

  /** What is left on clients, for the first page. Its branch is the invoice's own, not its entry's. */
  async owed(day: Day | null) {
    const rows = await context().db.$queryRaw<{ total: Money; exchange_rate: Money; due_date: Date | null; paid: Money | null; credited: Money | null }[]>`
      select i.total, i.exchange_rate, i.due_date, ${this.paidOf(day)} as paid, ${this.creditedOf(day)} as credited from invoices i
      where ${this.rows('invoices', 'i')} and ${OPEN} and ${this.scope.limit('invoices', this.branch, 'i')} ${day ? sql`and i.invoice_date <= ${day}::date` : Prisma.empty} order by i.id`;
    const open = rows.map((row) => ({ remaining: egp(Math.max(0, Number(row.total) - Number(row.credited ?? 0) - Number(row.paid ?? 0)), row.exchange_rate), late: row.due_date !== null && dayText(row.due_date) < this.books.today })).filter((row) => row.remaining > 0);
    const late = open.filter((row) => row.late);
    return { total: round(sum(open.map((row) => row.remaining))), overdue: round(sum(late.map((row) => row.remaining))), overdue_count: late.length };
  }

  /** Posted lines of what suppliers are owed, in order, without those that were reversed. */
  async payableLines(day: Day, db: Tx = context().db) {
    const accounts = (await this.books.allAccounts()).filter((one) => one.account_type === 'liabilities' && one.account_code.startsWith('2100')).sort((a, b) => (a.account_code < b.account_code ? -1 : 1));
    const account = accounts.find((one) => one.tenant_id !== null) ?? accounts[0];
    const found = account ? await db.$queryRaw<{ supplier_id: bigint | null; description: string | null; debit_amount: Money; credit_amount: Money; journal_entry_id: bigint; entry_number: string; entry_date: Date; reference_type: string | null; reference_id: bigint | null }[]>`
      select l.supplier_id, l.description, l.debit_amount, l.credit_amount, l.journal_entry_id, e.entry_number, e.entry_date, e.reference_type, e.reference_id from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id
      where ${this.rows('journal_entries', 'e')} and l.account_id = ${account.id} and e.status = 'posted' and e.entry_date <= ${day}::date and ${this.branch === null ? sql`true` : sql`l.branch_id = ${this.branch}`} order by e.entry_date, l.id` : [];
    // An entry and its reversal leave together, or the reversal would settle the oldest debt instead of its own.
    const entries = new Set(found.map((line) => line.journal_entry_id));
    const cancelled = new Set(found.filter((line) => line.reference_type === 'journal_entry_reversal' && entries.has(line.reference_id!)).flatMap((line) => [line.journal_entry_id, line.reference_id!]));
    return found.filter((line) => !cancelled.has(line.journal_entry_id));
  }
  /** What suppliers are owed: each payment settles the oldest entries, and what is left is aged from its due date. */
  async payable(day: Day, db: Tx = context().db) {
    const totals: Record<string, number> = { current: 0, '31_60': 0, '61_90': 0, over_90: 0 };
    const names = new Map((await db.$queryRaw<{ id: bigint; name: string }[]>`select s.id, s.name from suppliers s where ${this.rows('suppliers', 's', true)}`).map((row) => [row.id, row.name]));
    const due = new Map((await db.$queryRaw<{ key: string; due_date: Date | null }[]>`
      select 'supplier_invoice:' || s.id as key, s.due_date from supplier_invoices s where ${this.rows('supplier_invoices', 's')}
      union all select ${'App\\Models\\SupplyOrder:'} || s.supply_order_id, s.due_date from supplier_invoices s where ${this.rows('supplier_invoices', 's')} and s.supply_order_id is not null
      union all select 'progress_claim:' || c.id, c.due_date from progress_claims c where ${this.rows('progress_claims', 'c')} and c.direction = 'subcontractor' and c.due_date is not null`).map((row) => [row.key, row.due_date]));
    const invoices = [];
    for (const [supplier, lines] of groupBy(await this.payableLines(day, db), (line) => line.supplier_id ?? 0n)) {
      let paid = sum(lines.map((line) => line.debit_amount));
      for (const line of lines) {
        const total = Number(line.credit_amount);
        if (total <= 0) continue;
        const applied = Math.min(paid, total);
        paid -= applied;
        const remaining = round(total - applied);
        if (remaining <= 0) continue;
        const until = dayText(due.get(`${line.reference_type}:${line.reference_id}`) ?? line.entry_date);
        const late = daysBetween(until, day);
        const age = bucketOf(late);
        totals[age]! += remaining;
        invoices.push({
          invoice_number: line.entry_number, vendor_name: names.get(supplier) ?? 'بدون مورد', supplier_id: supplier || null, invoice_date: dayText(line.entry_date), due_date: until, total, paid: applied,
          reference_type: line.reference_type, reference_id: line.reference_id, remaining, days_past_due: late, age_category: age,
        });
      }
    }
    return { date: day, invoices, totals, grand_total: sum(Object.values(totals)) };
  }

  /** A client's account: what was billed, what was paid and what was credited, with a running balance. Null when the client cannot be seen. */
  async clientStatement(clientId: bigint, { start, end }: Range) {
    const { db } = context();
    const [client] = await db.$queryRaw<{ id: bigint; name: string; company: string | null; email: string | null; phone: string | null; address: string | null }[]>`
      select clients.id, clients.name, clients.company, clients.email, clients.phone, clients.address from clients where ${await this.clients.base()} and ${this.scope.limit('clients', this.scope.locked())} and clients.id = ${clientId}`;
    if (!client) return null;
    type Row = { date: Day; type: string; reference: string | null; description: string; debit: number; credit: number };
    const rows: Row[] = [];
    const add = (date: Date | Day, type: string, reference: string | null, description: string, debit: number, credit = 0) => rows.push({ date: typeof date === 'string' ? date : dayText(date), type, reference, description, debit, credit });

    for (const row of await db.$queryRaw<{ invoice_number: string; invoice_date: Date; total: Money; exchange_rate: Money }[]>`
      select i.invoice_number, i.invoice_date, i.total, i.exchange_rate from invoices i where ${this.rows('invoices', 'i')} and i.client_id = ${clientId} and i.status not in ('cancelled', 'draft') and i.invoice_date <= ${end}::date order by i.invoice_date, i.id`) {
      add(row.invoice_date, 'invoice', row.invoice_number, `فاتورة رقم ${row.invoice_number}`, egp(row.total, row.exchange_rate));
    }
    const visits = await db.$queryRaw<{ id: bigint; stage: string; meta: Prisma.JsonValue; assigned_at: Date | null; created_at: Date | null }[]>`
      select a.id, a.stage, a.meta, a.assigned_at, a.created_at from client_assignments a where ${this.rows('client_assignments', 'a')} and a.client_id = ${clientId} and a.stage in ('visit', 'price3d') order by a.id desc`;
    const visit = visits.find((row) => row.stage === 'visit' && (metaOf(row).fee_amount !== undefined && metaOf(row).fee_amount !== null || Boolean(metaOf(row).fee_free)));
    const design = visits.find((row) => row.stage === 'price3d' && metaOf(row).price_amount !== undefined && metaOf(row).price_amount !== null);
    // The client is charged for these below, so what they paid for them needs no second debit.
    const charged = [visit && `visit-fee-${visit.id}`, design && `price-3d-${design.id}`];
    for (const row of await db.$queryRaw<{ payment_number: string; payment_date: Date; amount: Money; rate: Money; description: string | null; invoice_id: bigint | null; invoice_number: string | null; is_advance: boolean; counter_account_id: bigint | null; account_type: string | null; idempotency_key: string | null }[]>`
      select p.payment_number, p.payment_date, p.amount, coalesce(i.exchange_rate, p.exchange_rate) as rate, p.description, p.invoice_id, p.invoice_number, p.is_advance, p.counter_account_id, a.account_type, p.idempotency_key
      from payments p left join invoices i on i.id = p.invoice_id and ${this.rows('invoices', 'i')} left join chart_of_accounts a on a.id = p.counter_account_id and a.deleted_at is null
      where ${this.rows('payments', 'p')} and p.client_id = ${clientId} and p.status = 'completed' and p.payment_date <= ${end}::date order by p.payment_date, p.id`) {
      const amount = egp(row.amount, row.rate);
      const key = row.idempotency_key ?? '';
      // Money for a service with no invoice is income at once: it is billed here too, or the client would look owed. Money kept for them really is theirs.
      const direct = row.counter_account_id === null || ['revenue', 'expenses'].includes(row.account_type ?? '');
      if (row.invoice_id === null && !row.is_advance && direct && !charged.includes(key)) add(row.payment_date, 'invoice', row.payment_number, row.description || 'خدمة محصلة بدون فاتورة', amount);
      add(row.payment_date, 'payment', row.payment_number, `مدفوعة رقم ${row.payment_number}${row.invoice_number ? ` - فاتورة ${row.invoice_number}` : /^(visit-fee|price-3d)-/.test(key) ? ` - ${row.description ?? ''}` : ''}`, 0, amount);
    }
    const ofClient = sql`f.client_file_id in (select x.id from client_files x where x.client_id = ${clientId} and x.deleted_at is null)`;
    for (const row of await db.$queryRaw<{ day: Date; invoice_number: string; total_amount: Money }[]>`
      select coalesce(f.invoice_date, f.created_at::date) as day, f.invoice_number, f.total_amount from client_file_invoices f where ${this.rows('client_file_invoices', 'f')} and ${ofClient} and f.status not in ('cancelled', 'draft') order by f.id`) {
      add(row.day, 'invoice', row.invoice_number, `فاتورة ملف العميل رقم ${row.invoice_number}`, Number(row.total_amount));
    }
    for (const row of await db.$queryRaw<{ payment_date: Date; payment_number: string; amount: Money }[]>`
      select f.payment_date, f.payment_number, f.amount from client_file_invoice_payments f where ${this.rows('client_file_invoice_payments', 'f')} and ${ofClient} order by f.id`) {
      add(row.payment_date, 'payment', row.payment_number, `مدفوعة رقم ${row.payment_number} - ملف العميل`, 0, Number(row.amount));
    }
    const stage = (row: (typeof visits)[number], key: string, type: string, description: string, debit: number, credit = 0) => {
      const { [key]: given } = metaOf(row);
      const date = typeof given === 'string' ? given : dayText(row.assigned_at ?? row.created_at!);
      if (date <= end) add(date, type, '', description, debit, credit);
    };
    if (visit && metaOf(visit).fee_amount !== undefined && metaOf(visit).fee_amount !== null) {
      const fee = float(metaOf(visit).fee_amount);
      stage(visit, 'fee_at', 'service', 'رسوم معاينة', fee);
      if (!metaOf(visit).fee_confirmed_at) stage(visit, 'fee_at', 'payment', 'رسوم معاينة محصّلة مع المهندس - بانتظار تأكيد المحاسب', 0, fee);
    }
    if (design) stage(design, 'price_at', 'service', 'عرض سعر 3D', float(metaOf(design).price_amount));
    // An advance is the client's from the day it was paid, and a claim's invoice comes after taking it off: what was used of it is settled here.
    for (const row of await db.$queryRaw<{ claim_date: Date; number: string; advance_deduction: Money }[]>`
      select c.claim_date, c.number, c.advance_deduction from progress_claims c where ${this.rows('progress_claims', 'c')} and c.direction = 'client' and c.client_id = ${clientId} and c.status = 'approved' and c.advance_deduction > 0 and c.claim_date <= ${end}::date order by c.id`) {
      add(row.claim_date, 'service', row.number, `أعمال مسددة من الدفعة المقدمة - مستخلص ${row.number}`, Number(row.advance_deduction));
    }
    for (const row of await db.$queryRaw<{ credit_note_number: string; issue_date: Date; amount: Money; exchange_rate: Money; reason: string | null }[]>`
      select c.credit_note_number, c.issue_date, c.amount, c.exchange_rate, c.reason from credit_notes c where ${this.rows('credit_notes', 'c')} and c.client_id = ${clientId} and c.status in ('approved', 'applied') and c.issue_date <= ${end}::date order by c.issue_date, c.id`) {
      add(row.issue_date, 'credit_note', row.credit_note_number, `إشعار ائتمان ${row.credit_note_number}${row.reason ? ` - ${row.reason}` : ''}`, 0, egp(row.amount, row.exchange_rate));
    }

    const order: Record<string, number> = { invoice: 0, service: 0, payment: 1, credit_note: 2 };
    rows.sort((a, b) => (a.date < b.date ? -1 : a.date > b.date ? 1 : order[a.type]! - order[b.type]!));
    let running = 0;
    const listed = rows.map((row) => ({ ...row, balance: round((running += row.debit - row.credit)) }));
    const opening = listed.filter((row) => row.date < start).at(-1)?.balance ?? 0;
    const shown = listed.filter((row) => row.date >= start && row.date <= end);
    return {
      client, start_date: start, end_date: end, opening_balance: round(opening), transactions: shown, total_debit: round(sum(shown.map((row) => row.debit))), total_credit: round(sum(shown.map((row) => row.credit))),
      closing_balance: round(shown.reduce((balance, row) => balance + (row.debit - row.credit), opening)),
    };
  }

  // Expenses

  private expensesIn = ({ start, end }: Range) => all(this.rows('expenses', 'x'), sql`x.expense_date between ${start}::date and ${end}::date`, sql`x.status in ('approved', 'paid')`);
  async expenseReport(asked: Period | null, given: Range | null, projectId: bigint | null = null, departmentId: bigint | null = null) {
    const period = given ? asked : asked ?? (await this.books.currentPeriod());
    const range = given ?? (period && spanOf(period));
    if (!range) return { by_category: [], by_project: [], by_department: [], by_payment_method: [], total: 0 };
    const rows = await context().db.$queryRaw<{ id: bigint; expense_number: string; description: string; category: string; payment_method: string | null; amount: Money; exchange_rate: Money; expense_date: Date; project_id: bigint | null; project: string | null; department_id: bigint | null; department: string | null }[]>`
      select x.id, x.expense_number, x.description, x.category, x.payment_method::text, x.amount, x.exchange_rate, x.expense_date, x.project_id, p.name as project, x.department_id, d.name as department from expenses x
      left join projects p on p.id = x.project_id and ${this.rows('projects', 'p')} left join departments d on d.id = x.department_id and ${this.rows('departments', 'd')}
      where ${this.expensesIn(range)} and ${this.inBranch(sql`x`, 'expense')} ${projectId === null ? Prisma.empty : sql`and x.project_id = ${projectId}`} ${departmentId === null ? Prisma.empty : sql`and x.department_id = ${departmentId}`} order by x.id`;
    const total = (group: typeof rows) => ({ count: group.length, total: sum(group.map((row) => egp(row.amount, row.exchange_rate))) });
    const groups = (key: (row: (typeof rows)[number]) => unknown) => [...groupBy(rows.filter((row) => key(row) !== null), key).values()];
    return {
      period, start_date: range.start, end_date: range.end, total_expenses: total(rows).total, total_count: rows.length,
      by_category: groups((row) => row.category).map((group) => ({
        category: group[0]!.category, ...total(group),
        expenses: group.map((row) => ({ id: row.id, expense_number: row.expense_number, description: row.description, amount: egp(row.amount, row.exchange_rate), date: dayText(row.expense_date), payment_method: row.payment_method })),
      })),
      by_project: groups((row) => row.project_id).map((group) => ({ project_id: group[0]!.project === null ? null : group[0]!.project_id, project_name: group[0]!.project, ...total(group) })),
      by_department: groups((row) => row.department_id).map((group) => ({ department_id: group[0]!.department === null ? null : group[0]!.department_id, department_name: group[0]!.department, ...total(group) })),
      by_payment_method: groups((row) => row.payment_method ?? '').map(([row, ...rest]) => ({ payment_method: row!.payment_method, label: row!.payment_method ? EXPENSE_METHODS[row!.payment_method] ?? 'غير محدد' : 'غير محدد', ...total([row!, ...rest]) })),
    };
  }
  /** Only the totals, the highest first. */
  expenseTotals = async (range: Range) => (await context().db.$queryRaw<{ category: string; count: bigint; total: Money }[]>`
    select x.category, count(*) as count, sum(x.amount * x.exchange_rate) as total from expenses x where ${this.expensesIn(range)} and ${this.inBranch(sql`x`, 'expense')} group by x.category order by total desc, x.category`).map((row) => ({ category: row.category, count: Number(row.count), total: Number(row.total) }));

  // Projects

  /** What came in for each project: completed payments and those of client files by their day, then what payments do not cover of an invoice marked paid, by its own day. */
  private async collected({ start, end }: Range) {
    const { db } = context();
    const projects = await db.$queryRaw<{ id: bigint; client_id: bigint }[]>`select p.id, p.client_id from projects p where ${this.rows('projects', 'p')} and p.client_id is not null order by p.id`;
    // A client with one project: a payment with no center belongs to it, as in its entry.
    const sole = new Map([...groupBy(projects, (row) => row.client_id)].filter(([, group]) => group.length === 1).map(([client, group]) => [client, group[0]!.id]));
    const centers = new Map((await db.$queryRaw<{ id: bigint; project_id: bigint }[]>`select c.id, c.project_id from cost_centers c where ${this.rows('cost_centers', 'c')} and c.project_id is not null`).map((row) => [row.id, row.project_id]));
    const rows: { project: bigint | null; amount: number; tax: number; invoice: string | null }[] = [];
    const projectOf = (center: bigint | null, client: bigint | null) => (center === null ? undefined : centers.get(center)) ?? (client === null ? undefined : sole.get(client)) ?? null;
    const taxIn = (amount: number, tax: Money | null, total: Money | null) => (Number(total ?? 0) > 0 ? (amount * Number(tax)) / Number(total) : 0);
    for (const row of await db.$queryRaw<{ amount: Money; exchange_rate: Money; cost_center_id: bigint | null; client_id: bigint | null; invoice: bigint | null; project_id: bigint | null; center: bigint | null; tax_amount: Money | null; total: Money | null }[]>`
      select p.amount, p.exchange_rate, p.cost_center_id, p.client_id, i.id as invoice, i.project_id, i.cost_center_id as center, i.tax_amount, i.total from payments p left join invoices i on i.id = p.invoice_id and ${this.rows('invoices', 'i')}
      where ${this.rows('payments', 'p')} and p.status = 'completed' and p.payment_date between ${start}::date and ${end}::date order by p.id`) {
      const amount = egp(row.amount, row.exchange_rate);
      rows.push({ project: row.project_id ?? projectOf(row.cost_center_id ?? row.center, row.client_id), amount, tax: taxIn(amount, row.tax_amount, row.total), invoice: row.invoice === null ? null : `i${row.invoice}` });
    }
    for (const row of await db.$queryRaw<{ amount: Money; cost_center_id: bigint | null; client_file_invoice_id: bigint; client_id: bigint | null }[]>`
      select f.amount, f.cost_center_id, f.client_file_invoice_id, x.client_id from client_file_invoice_payments f left join client_files x on x.id = f.client_file_id and x.deleted_at is null
      where ${this.rows('client_file_invoice_payments', 'f')} and f.payment_date between ${start}::date and ${end}::date order by f.id`) {
      rows.push({ project: projectOf(row.cost_center_id, row.client_id), amount: Number(row.amount), tax: 0, invoice: `f${row.client_file_invoice_id}` });
    }
    for (const row of await db.$queryRaw<{ id: bigint; project_id: bigint; total: Money; tax_amount: Money; exchange_rate: Money; paid: Money | null; credited: Money | null }[]>`
      select i.id, i.project_id, i.total, i.tax_amount, i.exchange_rate, ${this.paidOf(null)} as paid, ${this.creditedOf(null)} as credited from invoices i
      where ${this.rows('invoices', 'i')} and i.project_id is not null and i.status = 'paid' and i.invoice_date between ${start}::date and ${end}::date order by i.id`) {
      const rest = round(Number(row.total) - Number(row.credited ?? 0) - Number(row.paid ?? 0));
      const amount = egp(rest, row.exchange_rate);
      if (rest > 0) rows.push({ project: row.project_id, amount, tax: taxIn(amount, row.tax_amount, row.total), invoice: `i${row.id}` });
    }
    return groupBy(rows.filter((row) => row.project !== null), (row) => row.project!);
  }

  /** Recorded expenses of each project: by its own name, else by its cost center. */
  private directCosts = async (range: Range) => new Map((await context().db.$queryRaw<{ id: bigint; total: Money }[]>`
    select project_id as id, sum(amount) as total from (select coalesce(x.project_id, (select c.project_id from cost_centers c where c.id = x.cost_center_id)) as project_id, x.amount * x.exchange_rate as amount from expenses x where ${this.expensesIn(range)}) e where project_id is not null group by project_id`)
    .map((row) => [row.id, Number(row.total)]));
  /** Everything else charged to the center of a project. Entries of expenses are left out: they are counted above. */
  private ledgerCosts = async ({ start, end }: Range) => new Map((await context().db.$queryRaw<{ id: bigint; total: Money; custody: Money; salaries: Money }[]>`
    select id, sum(net) as total, sum(case when paper in ('App\\Models\\Custody', 'App\\Models\\CustodyExpense') then net else 0 end) as custody, sum(case when paper = 'salary' then net else 0 end) as salaries from (
      select c.project_id as id, coalesce(o.reference_type, e.reference_type, '') as paper, l.debit_amount - l.credit_amount as net from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id
      join chart_of_accounts a on a.id = l.account_id join cost_centers c on c.id = l.cost_center_id ${ORIGINAL}
      where ${this.rows('journal_entries', 'e')} and e.status = 'posted' and ${NOT_CLOSING} and e.entry_date between ${start}::date and ${end}::date and a.account_type = 'expenses' and c.project_id is not null) t where paper <> 'expense' group by id`)
    .map((row) => [row.id, { total: Number(row.total), custody: Number(row.custody), salaries: Number(row.salaries) }]));

  async profitability(asked: Period | null, given: Range | null, projectId: bigint | null = null) {
    const { db } = context();
    const period = given ? asked : asked ?? (await this.books.currentPeriod());
    const range = given ?? (period ? spanOf(period) : { start: monthStart(this.books.today), end: monthEnd(this.books.today) });
    const head = { period: period ? { id: period.id, name: null } : null, start_date: range.start, end_date: range.end, methodology: METHODOLOGY };
    const [collected, direct, ledger] = [await this.collected(range), await this.directCosts(range), await this.ledgerCosts(range)];
    const active = projectId === null ? [...new Set([...collected.keys(), ...direct.keys(), ...ledger.keys()])] : [projectId];
    if (!active.length) {
      return { ...head, total_client_invoiced: 0, total_tax_and_fees: 0, total_net_revenue: 0, total_expenses: 0, total_deductions: 0, projects: [], project_count: 0, total_revenue: 0, total_costs: 0, total_profit: 0 };
    }
    const projects = await db.$queryRaw<{ id: bigint; name: string; client: string | null; company: string | null }[]>`
      select p.id, p.name, clients.name as client, clients.company from projects p left join clients on clients.id = p.client_id and ${await this.clients.base()} and ${this.scope.limit('clients', this.scope.locked())}
      where ${this.rows('projects', 'p')} and ${this.branch === null ? sql`true` : sql`p.branch_id = ${this.branch}`} and p.id in (${Prisma.join(active)}) order by p.name, p.id`;
    const plans = (await db.$queryRaw<budgets[]>`select b.* from budgets b where ${this.rows('budgets', 'b')} and b.project_id is not null and b.type in ('project', 'expense', 'salaries') and b.year between ${Number(range.start.slice(0, 4))} and ${Number(range.end.slice(0, 4))} order by b.id`)
      .filter((plan) => { const span = budgetSpan(plan); return span.start <= range.end && addDays(span.end, 1) > range.start; });
    const rows: ProjectRow[] = [];
    for (const project of projects) {
      const income = collected.get(project.id) ?? [];
      const costs = ledger.get(project.id) ?? { total: 0, custody: 0, salaries: 0 };
      const clientTotal = round(sum(income.map((row) => row.amount)));
      const tax = round(sum(income.map((row) => row.tax)));
      const net = round(Math.max(0, clientTotal - tax));
      const [own, custody, salaries] = [round(direct.get(project.id) ?? 0), round(costs.custody), round(costs.salaries)];
      const other = round(costs.total - custody - salaries);
      const expenses = round(own + custody + salaries + other);
      const deductions = round(expenses + tax);
      const profit = round(clientTotal - deductions);
      if (projectId === null && Math.abs(clientTotal) < 0.01 && Math.abs(expenses) < 0.01) continue;
      rows.push({
        project_id: project.id, project_name: project.name, client_name: project.company ? `${project.client} (${project.company})`.trim() : project.client, client_total: clientTotal, tax_and_fees: tax, net_revenue: net,
        expenses, direct_expenses: own, custody_expenses: custody, salaries, other_costs: other, deductions, invoice_count: new Set(income.flatMap((row) => row.invoice ?? [])).size,
        ...(await this.projectBudget(plans.filter((plan) => plan.project_id === project.id))), revenue: clientTotal, costs: expenses, profit, margin: net > 0 ? round((profit / net) * 100) : 0,
      });
    }
    rows.sort((a, b) => b.profit - a.profit);
    const total = (key: keyof Totals | 'budget_amount' | 'budget_actual') => round(sum(rows.map((row) => row[key])));
    return {
      ...head, total_client_invoiced: total('client_total'), total_tax_and_fees: total('tax_and_fees'), total_net_revenue: total('net_revenue'), total_expenses: total('expenses'), total_direct_expenses: total('direct_expenses'),
      total_custody_expenses: total('custody_expenses'), total_salaries: total('salaries'), total_other_costs: total('other_costs'), total_deductions: round(total('expenses') + total('tax_and_fees')), total_budget: total('budget_amount'),
      total_budget_actual: total('budget_actual'), projects: rows, project_count: rows.length, total_revenue: total('client_total'), total_costs: total('expenses'), total_profit: total('profit'),
    };
  }

  /** A budget for the whole project replaces those of its items, and a yearly one those of its quarters, so nothing is counted twice. */
  private async projectBudget(plans: budgets[]): Promise<{ budget_amount: number | null; budget_actual: number | null }> {
    if (!plans.length) return { budget_amount: null, budget_actual: null };
    const whole = plans.filter((plan) => plan.type === 'project');
    const kept = whole.length ? whole : plans;
    const yearly = new Set(kept.filter((plan) => plan.quarter === null).map((plan) => plan.year));
    const used = kept.filter((plan) => !(plan.quarter && yearly.has(plan.year)));
    const actual = [];
    for (const plan of used) actual.push(await this.budgetActual(plan));
    return { budget_amount: round(sum(used.map((plan) => plan.amount))), budget_actual: round(sum(actual)) };
  }

  /** What was really spent or sold against a budget. A reversal follows the paper it cancels. */
  budgetLines = async (plan: budgets, branch: bigint | null = null): Promise<Sql> => {
    const { start, end } = budgetSpan(plan);
    const kind = {
      sales: sql`a.account_type = 'revenue'`, salaries: sql`a.account_type = 'expenses' and a.account_code like '5100%'`, training: sql`a.account_type = 'expenses' and a.account_code like '5900%'`,
      // Purchases: what moved the stock account, without what was issued to projects or came back from them.
      stores: sql`a.account_code like '1400%' and coalesce(o.reference_type, e.reference_type, '') not in ('stock_issue', 'stock_issue_return')`,
    }[plan.type] ?? sql`a.account_type = 'expenses'`;
    const family = plan.account_id === null ? null : new Set([plan.account_id]);
    if (family) for (const id of family) for (const child of await this.books.allAccounts()) if (child.parent_account_id === id) family.add(child.id);
    return sql`from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id ${ORIGINAL} where ${all(
      this.rows('journal_entries', 'e'), sql`e.status = 'posted'`, NOT_CLOSING, sql`e.entry_date between ${start}::date and ${end}::date`, kind, family ? sql`l.account_id in (${Prisma.join([...family])})` : sql`true`,
      // A project without a center has spent nothing; it never takes everyone's.
      plan.project_id !== null ? sql`l.cost_center_id = (select c.id from cost_centers c where c.project_id = ${plan.project_id} and c.deleted_at is null and ${this.scope.limit('cost_centers', this.scope.locked(), 'c')} order by c.id limit 1)` : branch === null ? sql`true` : sql`l.branch_id = ${branch}`,
    )}`;
  };
  async budgetActual(plan: budgets, branch: bigint | null = null): Promise<number> {
    const [row] = await context().db.$queryRaw<{ net: Money }[]>`select coalesce(sum(l.debit_amount - l.credit_amount), 0) as net ${await this.budgetLines(plan, branch)}`;
    return round(plan.type === 'sales' ? -Number(row!.net) : Number(row!.net));
  }

  /** The conditions both the revenue report and its totals read by. */
  revenueLines = ({ start, end }: Range, projectId: bigint | null, clientId: bigint | null) => {
    const type = sql`coalesce(o.reference_type, e.reference_type)`;
    const paper = sql`coalesce(o.reference_id, e.reference_id)`;
    const client = sql`coalesce(i.client_id, p.client_id, cf.client_id, pr.client_id)`;
    const project = sql`coalesce(i.project_id, cc.project_id)`;
    return { client, project, from: sql`from journal_entries e join journal_entry_lines l on l.journal_entry_id = e.id join chart_of_accounts a on a.id = l.account_id ${ORIGINAL}
      left join invoices i on i.id = ${paper} and ${type} = 'invoice' left join payments p on p.id = ${paper} and ${type} = 'payment' left join client_file_invoice_payments fp on fp.id = ${paper} and ${type} = 'client_file_invoice_payment'
      left join client_files cf on cf.id = fp.client_file_id left join cost_centers cc on cc.id = l.cost_center_id left join projects pr on pr.id = ${project}
      where ${this.books.posted(start, end, false)} and a.account_type = 'revenue' and ${projectId === null ? sql`true` : sql`${project} = ${projectId}`} and ${clientId === null ? sql`true` : sql`${client} = ${clientId}`}` };
  };
  /** Clients and projects by name, deleted ones included for old entries. */
  named = async (table: 'clients' | 'projects') => context().db.$queryRaw<{ id: bigint; name: string; deleted_at: Date | null }[]>`
    select ${Prisma.raw(table)}.id, ${Prisma.raw(table)}.name, ${Prisma.raw(table)}.deleted_at from ${Prisma.raw(table)} where ${this.rows(table, table, true)} and ${table === 'clients' ? await this.clients.visibleTo(currentUser()) : sql`true`} order by name`;
}

/** The quarter or the whole year a budget is for. */
export function budgetSpan({ year, quarter }: Pick<budgets, 'year' | 'quarter'>): Range {
  const start = `${year}-${String(quarter ? quarter * 3 - 2 : 1).padStart(2, '0')}-01`;
  return { start, end: monthEnd(start, quarter ? 2 : 11) };
}
