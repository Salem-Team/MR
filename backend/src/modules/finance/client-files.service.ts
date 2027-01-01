import { Injectable } from '@nestjs/common';
import { client_file_invoice_payments, client_file_invoices, client_files, Prisma } from '@prisma/client';
import { context, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { round, sum } from '../../common/numbers';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { day } from '../inventory/lookups';
import { LedgerService, Rejected } from './ledger.service';
import { FinanceLists } from './lists';
import { METHOD_LABELS, UNKNOWN } from './paper-form';
import { changesOf, PapersService } from './papers.service';
import { VoucherService } from './voucher.service';
import { inTurn } from '../../prisma/queue';

const PAYMENT = 'client_file_invoice_payment';
const STATUSES: Record<string, [label: string, color: string]> = { draft: ['مسودة', 'warning'], sent: ['مُرسلة', 'info'], partially_paid: ['مدفوعة جزئياً', 'orange'], paid: ['مدفوعة', 'success'], cancelled: ['ملغاة', 'error'] };
const CUSTODY_STATUSES: Record<string, string> = { pending_accountant_approval: 'في انتظار موافقة المحاسب', pending_admin_approval: 'في انتظار موافقة الأدمن', approved: 'معتمدة', closed: 'مغلقة', settled: 'مسواة', rejected: 'مرفوضة' };
const LINE_ENDS = '\n\n';
type Given<T> = Partial<Record<keyof T, unknown>>;
export type FileInvoice = client_file_invoices & { payments: client_file_invoice_payments[] };
/** Drafts count too: only a cancelled one is out. */
export const activeOf = (invoices: FileInvoice[]) => invoices.filter((invoice) => invoice.status !== 'cancelled');
export const rateOf = (part: number, whole: number) => (whole > 0 ? round((part / whole) * 100, 1) : 0);

/** App\Models\ClientFile, its invoices and what is paid for them. */
@Injectable()
export class ClientFilesService {
  constructor(private readonly records: ClientRecords, private readonly lists: FinanceLists, private readonly papers: PapersService, private readonly ledger: LedgerService, private readonly vouchers: VoucherService) {}

  // What the screens read

  async invoices(fileId: bigint): Promise<FileInvoice[]> {
    const { db } = context();
    const where = { ...this.papers.own(), client_file_id: fileId, deleted_at: null };
    const [invoices, payments] = [await db.client_file_invoices.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'asc' }] }), await db.client_file_invoice_payments.findMany({ where, orderBy: [{ payment_date: 'asc' }, { id: 'asc' }] })];
    return invoices.map((invoice) => ({ ...invoice, payments: payments.filter((payment) => payment.client_file_invoice_id === invoice.id) }));
  }
  async shown(invoices: FileInvoice[]) {
    const person = await this.lists.people(invoices.flatMap((invoice) => [invoice.created_by, ...invoice.payments.map((payment) => payment.created_by)]));
    return invoices.map((row) => {
      const [total, paid] = [Number(row.total_amount), Number(row.paid_amount)];
      const [status_label, status_color] = STATUSES[row.status] ?? [UNKNOWN, 'default'];
      return {
        id: row.id, invoice_number: row.invoice_number, fees_total: Number(row.fees_total), honorarium_total: Number(row.honorarium_total), total_amount: total, paid_amount: paid, remaining_amount: Math.max(0, round(total - paid)), payment_percent: total > 0 ? Math.min(100, round((paid / total) * 100, 0)) : 0,
        status: row.status, status_label, status_color, invoice_date: day(row.invoice_date), due_date: day(row.due_date), notes: row.notes, created_by_name: person(row.created_by)?.name ?? '—',
        payments: row.payments.map((payment) => ({
          id: payment.id, payment_number: payment.payment_number, amount: Number(payment.amount), payment_date: dayText(payment.payment_date), payment_method: payment.payment_method, method_label: METHOD_LABELS[payment.payment_method] ?? payment.payment_method, reference_number: payment.reference_number, notes: payment.notes,
          created_by_name: person(payment.created_by)?.name ?? '—',
        })),
      };
    });
  }
  /** What employees spent on the file from their custodies, whatever its state, by employee. */
  async employees(fileId: bigint) {
    const { db } = context();
    const own = this.papers.own();
    const custodies = await db.custodies.findMany({ where: { ...own, client_file_id: fileId, deleted_at: null }, orderBy: { id: 'asc' } });
    const spent = await db.custody_expenses.findMany({ where: { ...own, custody_id: { in: custodies.map((row) => row.id) }, deleted_at: null }, select: { custody_id: true, type: true, amount: true } });
    const person = await this.lists.named<{ id: bigint; name: string; email: string }>('users', 'id, name, email', custodies.map((row) => row.employee_id));
    return [...new Set(custodies.map((row) => row.employee_id))].map((id) => {
      const theirs = custodies.filter((row) => row.employee_id === id).map((row) => {
        const of = (type: string) => sum(spent.filter((one) => one.custody_id === row.id && one.type === type).map((one) => one.amount));
        return { id: row.id, code: row.code, amount: Number(row.amount), total_expenses: Number(row.total_expenses), status: row.status, status_label: CUSTODY_STATUSES[row.status] ?? UNKNOWN, fees: of('fees'), expenses: of('expenses') };
      });
      const [fees, expenses] = [sum(theirs.map((row) => row.fees)), sum(theirs.map((row) => row.expenses))];
      return { employee_id: id, employee_name: person(id)?.name ?? UNKNOWN, employee_email: person(id)?.email ?? '', total_fees: fees, total_expenses: expenses, total_amount: fees + expenses, custodies: theirs };
    });
  }
  /** Approved spending on the file, by kind. */
  async costs(fileId: bigint) {
    const { db } = context();
    const own = this.papers.own();
    const custodies = await db.custodies.findMany({ where: { ...own, client_file_id: fileId, deleted_at: null }, select: { id: true } });
    const rows = await db.custody_expenses.groupBy({ by: ['type'], where: { ...own, custody_id: { in: custodies.map((row) => row.id) }, deleted_at: null, status: 'approved' }, _sum: { amount: true } });
    const of = (type: string) => Number(rows.find((row) => row.type === type)?._sum.amount ?? 0);
    return { fees: of('fees'), expenses: of('expenses'), all: sum(rows.map((row) => row._sum.amount)) };
  }

  // Files

  private branchOf = async (tx: Tx, clientId: bigint | null) => (clientId === null ? null : (await tx.clients.findFirst({ where: { ...this.papers.own(), id: clientId, deleted_at: null }, select: { branch_id: true } }))?.branch_id ?? null);
  private perBranch = async (tx: Tx) => (await tx.system_settings.findFirst({ orderBy: { id: 'asc' } }))?.reset_file_numbering_per_branch ?? false;
  /** A file's number is used once in the whole system, or once in a branch when each branch counts its own. Deleted files keep theirs. */
  async isTaken(number: string, clientId: bigint | null, except: bigint | null): Promise<boolean> {
    const { db } = context();
    return (await db.client_files.count({ where: { file_number: number, ...(except !== null && { id: { not: except } }), ...((await this.perBranch(db)) && { branch_id: await this.branchOf(db, clientId) }) } })) > 0;
  }
  async nextFileNumber(tx: Tx, branch: bigint | null) {
    await inTurn(tx, 'client_files');
    const prefix = `${this.records.now().getUTCFullYear()}-`;
    const rows = await tx.$queryRaw<{ file_number: string; branch_id: bigint | null }[]>`select file_number, branch_id from client_files where starts_with(file_number, ${prefix}) for update`;
    const own = (await this.perBranch(tx)) ? rows.filter((row) => row.branch_id === branch) : rows;
    return prefix + String(Math.max(0, ...own.map((row) => parseInt(row.file_number.slice(prefix.length), 10) || 0)) + 1).padStart(4, '0');
  }
  private logFile = async (work: Work, file: client_files, action: 'created' | 'updated', words: string) => {
    if (file.client_id) await this.records.log(work, file.client_id, { action: `client_file_${action}`, description: `${words}: ${file.file_number}`, new: file.file_number, subject: ['ClientFile', file.id] });
  };
  create = (given: Given<client_files>) => this.records.transaction(async (work) => {
    const { tx } = work;
    const data = { ...given } as Partial<client_files>;
    const client = data.client_id ? await tx.clients.findFirst({ where: { ...this.papers.own(), id: data.client_id, deleted_at: null } }) : null;
    if (client) Object.assign(data, { client_phone: data.client_phone ?? client.phone, funder_name: data.funder_name ?? client.name, funder_address: data.funder_address ?? client.address });
    const branch = client?.branch_id ?? null;
    const file = await tx.client_files.create({ data: this.papers.stamped({ ...data, branch_id: branch, file_number: data.file_number || (await this.nextFileNumber(tx, branch)) }) });
    await this.logFile(work, file, 'created', 'تم إنشاء ملف تسوية');
    return file;
  });
  update = (before: client_files, given: Given<client_files>) => this.records.transaction(async (work) => {
    const changes: Partial<client_files> = changesOf(before, { ...before, ...given });
    if ('client_id' in changes) changes.branch_id = await this.branchOf(work.tx, changes.client_id ?? null);
    const file = Object.keys(changes).length ? await work.tx.client_files.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } }) : before;
    await this.logFile(work, file, 'updated', 'تم تحديث ملف تسوية');
  });

  /** The renewal is an event in the company's calendar too: made, moved or deleted with it. Pages that show the calendar learn of it when they next ask. */
  renew = (before: client_files, given: Pick<client_files, 'renewal_date' | 'renewal_title' | 'renewal_notes'>) => this.records.transaction(async ({ tx }) => {
    const now = this.records.now();
    const file = await tx.client_files.update({ where: { id: before.id }, data: { ...given, renewal_week_before_notified_at: null, renewal_due_notified_at: null, updated_at: now } });
    const linked = file.renewal_calendar_event_id;
    if (file.renewal_date === null) {
      if (linked === null) return;
      await tx.client_files.update({ where: { id: file.id }, data: { renewal_calendar_event_id: null } });
      const { count } = await tx.calendar_events.updateMany({ where: { id: linked, deleted_at: null }, data: { deleted_at: now, updated_at: now } });
      if (count) await tx.client_documents.updateMany({ where: { calendar_event_id: linked }, data: { calendar_event_id: null, updated_at: now } });
      return;
    }
    const client = file.client_id === null ? null : await tx.clients.findFirst({ where: { ...this.papers.own(), id: file.client_id, deleted_at: null }, select: { name: true, tenant_id: true } });
    const name = client?.name ?? file.funder_name ?? '';
    const { req } = web();
    const event = {
      tenant_id: file.tenant_id ?? client?.tenant_id ?? null, title: file.renewal_title || `تجديد ملف: ${file.file_number} — ${name}`, description: [(file.renewal_notes ?? '').trim(), name && `العميل: ${name}`, `${req.protocol}://${req.get('host')}/finance/client-files/${file.id}`].filter(Boolean).join(LINE_ENDS), type: 'reminder',
      start_date: file.renewal_date, end_date: new Date(file.renewal_date.getTime() + 86_399_000), color: '#0EA5E9', all_day: true, is_public: true, user_id: file.created_by, updated_at: now,
    };
    if (linked !== null && (await tx.calendar_events.updateMany({ where: { id: linked, deleted_at: null }, data: event })).count) return;
    const { id } = await tx.calendar_events.create({ data: { ...event, created_at: now } });
    await tx.client_files.update({ where: { id: file.id }, data: { renewal_calendar_event_id: id } });
  });

  // Invoices

  private total = (given: Pick<client_file_invoices, 'fees_total' | 'honorarium_total'>) => round(Number(given.fees_total) + Number(given.honorarium_total));
  createInvoice = (file: client_files, given: Given<client_file_invoices>) => this.records.transaction(async ({ tx }) => tx.client_file_invoices.create({
    data: this.papers.stamped(this.papers.rounded({ ...given, client_file_id: file.id, total_amount: this.total(given as client_file_invoices), invoice_number: await this.papers.nextNumber(tx, 'client_file_invoices', 'invoice_number', 'INV-FILE-', true) })) as Prisma.client_file_invoicesUncheckedCreateInput,
  }));
  async updateInvoice(before: client_file_invoices, given: Given<client_file_invoices>) {
    const changes = changesOf(before, this.papers.rounded({ ...before, ...given, total_amount: this.total(given as client_file_invoices) } as unknown as client_file_invoices));
    if (Object.keys(changes).length) await context().db.client_file_invoices.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } });
  }
  private reverse = (work: Work, id: bigint) => this.ledger.reverseLive(work, [PAYMENT, id]);
  removeInvoice = (invoice: client_file_invoices) => this.records.transaction(async (work) => {
    await this.lock(work.tx, invoice.id);
    for (const { id } of await work.tx.client_file_invoice_payments.findMany({ where: { client_file_invoice_id: invoice.id, deleted_at: null }, orderBy: [{ payment_date: 'asc' }, { id: 'asc' }] })) await this.reverse(work, id);
    await this.gone(work.tx, 'client_file_invoices', invoice.id);
  });
  private gone = async (tx: Tx, table: 'client_file_invoices' | 'client_file_invoice_payments', id: bigint) => { const now = this.records.now(); await tx.$executeRaw`update ${Prisma.raw(table)} set deleted_at = ${now}, updated_at = ${now} where id = ${id} and deleted_at is null`; };

  // Payments

  private lock = async (tx: Tx, id: bigint) => (await tx.$queryRaw<client_file_invoices[]>`select * from client_file_invoices where id = ${id} and deleted_at is null for update`)[0];
  /** What is paid, and the state that follows from it. */
  private async follow(tx: Tx, invoice: client_file_invoices) {
    const paid = round(Number((await tx.client_file_invoice_payments.aggregate({ where: { client_file_invoice_id: invoice.id, deleted_at: null }, _sum: { amount: true } }))._sum.amount ?? 0));
    const status = paid <= 0 ? (['paid', 'partially_paid'].includes(invoice.status) ? 'sent' : invoice.status) : paid >= Number(invoice.total_amount) ? 'paid' : 'partially_paid';
    const changes = changesOf(invoice, { ...invoice, paid_amount: new Prisma.Decimal(paid), status, paid_at: status === 'paid' ? invoice.paid_at ?? this.records.now() : null });
    if (Object.keys(changes).length) await tx.client_file_invoices.update({ where: { id: invoice.id }, data: { ...changes, updated_at: this.records.now() } });
  }
  /** Null when another request took what was left first. */
  pay = (file: client_files, invoiceId: bigint, given: Given<client_file_invoice_payments>) => this.records.transaction(async (work) => {
    const { tx } = work;
    const invoice = await this.lock(tx, invoiceId);
    if (!invoice || invoice.status === 'cancelled' || Number(given.amount) > round(Number(invoice.total_amount) - Number(invoice.paid_amount))) return null;
    await this.ledger.assertOpen(work, given.payment_date as Date, 'payment_date');
    const row = await tx.client_file_invoice_payments.create({
      data: this.papers.stamped(this.papers.rounded({ ...given, client_file_invoice_id: invoice.id, client_file_id: file.id, payment_number: await this.papers.nextNumber(tx, 'client_file_invoice_payments', 'payment_number', 'PAY-FILE-', true) })) as Prisma.client_file_invoice_paymentsUncheckedCreateInput,
    });
    await this.follow(tx, invoice);
    await this.papers.followCustodies(tx, row.custody_id);
    await this.ledger.guarded(work, row.tenant_id, () => this.post(work, file, invoice, row));
    await this.vouchers.issue(work, PAYMENT, row.id);
    return row;
  });
  private async post(work: Work, file: client_files, { tenant_id: tenantId, invoice_number: number }: client_file_invoices, row: client_file_invoice_payments) {
    const { tx } = work;
    const cash = row.custody_id === null ? await this.ledger.payFrom(tx, tenantId, row.payment_method, row.bank_account_id, row) : (await this.ledger.account(tx, tenantId, 'assets', '1300'))?.id;
    const income = await this.ledger.account(tx, tenantId, 'revenue', '4100');
    if (!cash || !income) throw new Rejected('يجب إعداد حسابي النقدية والإيرادات في دليل الحسابات');
    const amount = Number(row.amount);
    await this.ledger.book(work, { tenantId, date: row.payment_date, description: `دفعة على فاتورة ملف عميل ${number}`, reference: [PAYMENT, row.id], type: 'AutoPayment', source: row }, [
      { account: cash, description: `استلام دفعة — ${number}`, debit: amount, credit: 0 }, { account: income.id, description: `إيراد ملف عميل — ${number}`, debit: 0, credit: amount },
    ], row.cost_center_id ?? (await this.ledger.centerOfClient(tx, file.client_id)));
    const [entry] = await this.ledger.live(tx, [PAYMENT, row.id]);
    await tx.client_file_invoice_payments.update({ where: { id: row.id }, data: { journal_entry_id: entry!.id } });
  }
  removePayment = (invoiceId: bigint, payment: client_file_invoice_payments) => this.records.transaction(async (work) => {
    const { tx } = work;
    const invoice = await this.lock(tx, invoiceId);
    if (!invoice || !(await tx.client_file_invoice_payments.count({ where: { id: payment.id, deleted_at: null } }))) return;
    await this.ledger.assertNotClosed(tx, payment.payment_date);
    await this.reverse(work, payment.id);
    await this.gone(tx, 'client_file_invoice_payments', payment.id);
    await this.follow(tx, invoice);
    await this.papers.followCustodies(tx, payment.custody_id);
  });
}
