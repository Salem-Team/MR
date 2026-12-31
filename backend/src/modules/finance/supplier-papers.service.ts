import { Injectable } from '@nestjs/common';
import { liabilities, liability_payments, Prisma, supplier_invoices, supplier_payments, suppliers } from '@prisma/client';
import { currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, Check, date, every, exists, flag, integer, nullable, oneOf, parseDay, positive, required, sometimes, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { idOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { flagged, onField } from '../inventory/lookups';
import { SUPPLY_ORDER } from '../inventory/stock.service';
import { LedgerService, Rejected } from './ledger.service';
import { changesOf, PapersService } from './papers.service';
import { StockPostings } from './stock-postings.service';
import { VoucherService } from './voucher.service';

const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });
export const SUPPLIER_METHODS = ['cash', 'bank_transfer', 'instapay', 'cheque'];
/** Must be in a list the form offers. */
const listed = (...which: Parameters<typeof exists>): Check => async (value, label) => ((await exists(...which)(value, label)) ? `قيمة ${label} غير مدعومة.` : null);
type Given<T> = Partial<Record<keyof T, unknown>>;

/** What suppliers and others are owed and what they were paid: App\Models\SupplierPayment and the same parts of FinanceDocumentService. */
@Injectable()
export class SupplierPapers {
  constructor(private readonly ledger: LedgerService, private readonly papers: PapersService, private readonly stock: StockPostings, private readonly records: ClientRecords, private readonly vouchers: VoucherService) {}

  // Payments to suppliers

  /** The payment form, which the accounts and the stock both have. */
  async pay(supplier: suppliers) {
    const live = { ...this.papers.own(), deleted_at: null };
    const { tenantId } = currentUser();
    const bankOf = tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] };
    const body = await validForm({
      amount: required(every(amount(-Infinity, 9_999_999_999_999.99), positive)), payment_date: required(date), payment_method: required(oneOf(...SUPPLIER_METHODS)), bank_account_id: nullable(integer, exists('bank_accounts', bankOf)), notes: nullable(string(1000)),
      is_advance: sometimes(flag), project_id: nullable(integer, listed('projects', live)), cost_center_id: nullable(integer, listed('cost_centers', { ...live, is_active: true })),
    });
    const project = idOf(body.project_id);
    const method = text(body.payment_method);
    const advance = flagged(body.is_advance);
    await onField('amount', () => this.records.transaction(async (work) => {
      const { tx } = work;
      // Two payments at once never go beyond what is due.
      await tx.$queryRaw`select id from suppliers where id = ${supplier.id} for update`;
      const due = await this.ledger.dueTo(tx, supplier.id);
      if (!advance && float(body.amount) > due + 0.001) throw wrong('amount', `المبلغ أكبر من المستحق للمورد (${Math.max(0, due).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`);
      // Cash comes from a treasury, anything else from a bank.
      const bank = await tx.bank_accounts.findFirst({ where: { id: idOf(body.bank_account_id) ?? 0n, kind: method === 'cash' ? 'cash' : 'bank', deleted_at: null, ...bankOf }, select: { id: true } });
      await this.addPayment(work, {
        tenant_id: supplier.tenant_id, supplier_id: supplier.id, amount: new Prisma.Decimal(text(body.amount)), payment_date: parseDay(body.payment_date), payment_method: method, bank_account_id: bank?.id ?? null, notes: body.notes ?? null, is_advance: advance, project_id: project,
        cost_center_id: idOf(body.cost_center_id) ?? (await this.ledger.centerOfProject(tx, project)),
      });
    }));
  }
  async addPayment(work: Work, given: Given<supplier_payments>): Promise<supplier_payments> {
    await this.ledger.assertOpen(work, given.payment_date as Date, 'payment_date');
    const payment = await work.tx.supplier_payments.create({ data: this.papers.stamped(given) as Prisma.supplier_paymentsUncheckedCreateInput });
    await this.stock.payment(work, payment);
    await this.vouchers.issue(work, 'supplier_payment', payment.id);
    return payment;
  }
  unpay = (payment: supplier_payments) => onField('payment', () => this.records.transaction((work) => this.removePayment(work, payment)), true);
  async removePayment(work: Work, payment: supplier_payments) {
    const { tx } = work;
    await this.ledger.assertNotClosed(tx, payment.payment_date);
    if (!(await tx.supplier_payments.deleteMany({ where: { id: payment.id } })).count) return;
    await this.stock.reversePayment(work, payment.id);
    // Cheques this payment had settled are due again.
    await tx.cheques.updateMany({ where: { ...this.papers.own(), supplier_payment_id: payment.id, deleted_at: null }, data: { status: 'issued', supplier_payment_id: null, settled_at: null, updated_at: this.records.now() } });
  }

  // Invoices of suppliers

  async saveInvoice(work: Work, before: supplier_invoices | null, given: Given<supplier_invoices>) {
    const { tx } = work;
    const invoice = before === null ? await tx.supplier_invoices.create({ data: this.papers.stamped(this.papers.rounded(given)) as Prisma.supplier_invoicesUncheckedCreateInput })
      : await tx.supplier_invoices.update({ where: { id: before.id }, data: this.changed(before, given) });
    await this.postInvoice(work, invoice);
  }
  async postInvoice(work: Work, invoice: supplier_invoices) {
    const { tx } = work;
    const { id, tenant_id: tenantId, supplier_id: supplier } = invoice;
    await this.ledger.reverseLive(work, ['supplier_invoice', id], true);
    const base = round(Number(invoice.subtotal) - (invoice.supply_order_id === null ? 0 : await this.received(work, invoice.supply_order_id)));
    const tax = Number(invoice.tax_amount);
    const { name } = await tx.suppliers.findUniqueOrThrow({ where: { id: supplier } });
    await this.ledger.entry(work, { tenantId, date: invoice.invoice_date, label: `فاتورة مورد ${invoice.invoice_number} - ${name}`, reference: ['supplier_invoice', id], source: invoice }, [
      [invoice.account_id, base], ...(tax ? [[(await this.ledger.systemAccount(work, 'vat_input')).id, tax] as [bigint, number]] : []), [(await this.stock.payable(work, tenantId)).id, -(base + tax), supplier],
    ], (await this.ledger.centerOfProject(tx, invoice.project_id)) ?? invoice.cost_center_id);
  }
  /** What an order brought in is owed since the day it came, so the invoice adds only the difference. */
  private async received({ tx }: Work, order: bigint): Promise<number> {
    const posted = async (type: string) => sum((await this.ledger.live(tx, [type, order])).map((entry) => entry.total_debit));
    const received = (await posted(SUPPLY_ORDER)) - (await posted('supplier_return'));
    if (received <= 0) throw wrong('error', 'أمر التوريد لم يُستلم بعد؛ استلمه أولاً ثم سجّل فاتورته');
    return received;
  }
  async removeInvoice(work: Work, { id }: supplier_invoices) {
    await this.ledger.reverseLive(work, ['supplier_invoice', id]);
    await work.tx.supplier_invoices.update({ where: { id }, data: this.gone() });
  }

  // Liabilities

  async saveLiability(work: Work, before: liabilities | null, given: Given<liabilities>) {
    const { tx } = work;
    if (before && Number(given.amount) < (await this.paidOff(work, before.id))) throw wrong('error', 'المبلغ أقل من المسدد بالفعل');
    const changes = before && this.changed(before, given);
    const row = before === null ? await tx.liabilities.create({ data: this.papers.stamped(this.papers.rounded(given)) as Prisma.liabilitiesUncheckedCreateInput }) : await tx.liabilities.update({ where: { id: before.id }, data: changes! });
    if (changes && !['amount', 'account_id', 'offset_account_id', 'issue_date', 'project_id', 'cost_center_id'].some((key) => key in changes)) return;
    await this.postLiability(work, row);
  }
  async postLiability(work: Work, row: liabilities) {
    await this.ledger.reverseLive(work, ['liability', row.id], true);
    const { offset_account_id: against } = row;
    if (against !== null) await this.ledger.entry(work, { tenantId: row.tenant_id, date: row.issue_date, label: `التزام: ${row.description} - ${row.party}`, reference: ['liability', row.id], source: row }, [[against, Number(row.amount)], [row.account_id, -Number(row.amount)]], await this.centerOf(work, row));
  }
  private centerOf = async ({ tx }: Work, row: { cost_center_id: bigint | null; project_id: bigint | null }) => row.cost_center_id ?? this.ledger.centerOfProject(tx, row.project_id);
  private paidOff = async ({ tx }: Work, id: bigint) => Number((await tx.liability_payments.aggregate({ where: { liability_id: id }, _sum: { amount: true } }))._sum.amount ?? 0);
  async payLiability(work: Work, { id }: liabilities, given: Given<liability_payments>) {
    const { tx } = work;
    await tx.$queryRaw`select id from liabilities where id = ${id} for update`;
    const row = await tx.liabilities.findFirst({ where: { id, deleted_at: null } });
    if (!row) throw new Rejected('الالتزام غير موجود');
    if (Number(given.amount) > round(Number(row.amount) - (await this.paidOff(work, id)))) throw wrong('error', 'المبلغ أكبر من المتبقي على الالتزام');
    const payment = await tx.liability_payments.create({ data: this.papers.stamped(this.papers.rounded({ ...given, liability_id: id, tenant_id: row.tenant_id })) as Prisma.liability_paymentsUncheckedCreateInput });
    const paid = Number(payment.amount);
    await this.ledger.entry(work, { tenantId: row.tenant_id, date: payment.payment_date, label: `سداد التزام: ${row.description} - ${row.party}`, reference: ['liability_payment', payment.id], source: payment }, [
      [row.account_id, paid], [await this.ledger.payFrom(tx, row.tenant_id, payment.payment_method, payment.bank_account_id, {}), -paid],
    ], await this.centerOf(work, row));
    await this.vouchers.issue(work, 'liability_payment', payment.id);
  }
  async removeLiabilityPayment(work: Work, { id }: liability_payments) {
    await this.ledger.reverseLive(work, ['liability_payment', id]);
    await work.tx.liability_payments.deleteMany({ where: { id } });
  }
  async removeLiability(work: Work, { id }: liabilities) {
    const { tx } = work;
    await tx.$queryRaw`select id from liabilities where id = ${id} for update`;
    if (await tx.liability_payments.count({ where: { liability_id: id } })) throw wrong('error', 'لا يمكن حذف التزام عليه سداد؛ احذف السداد أولاً');
    await this.ledger.reverseLive(work, ['liability', id]);
    await tx.liabilities.update({ where: { id }, data: this.gone() });
  }

  private gone = () => { const now = this.records.now(); return { deleted_at: now, updated_at: now }; };
  /** Only what differs, and the time only when something does. */
  private changed<T extends object>(before: T, given: Given<T>): object { const changes = changesOf(before, this.papers.rounded(given)); return Object.keys(changes).length ? { ...changes, updated_at: this.records.now() } : {}; }

  /** What clients or a supplier paid ahead, less what approved claims took back of it. */
  async advances({ tx }: Pick<Work, 'tx'>, direction: string, party: bigint | null, limits: Record<'payments' | 'supplier_payments' | 'progress_claims', Prisma.Sql>): Promise<number> {
    const [row] = direction === 'client'
      ? await tx.$queryRaw<{ paid: Prisma.Decimal | null }[]>`select sum(t.amount * t.exchange_rate) as paid from payments t where ${limits.payments} and t.client_id is not distinct from ${party} and t.is_advance and t.invoice_id is null and t.status = 'completed'`
      : await tx.$queryRaw<{ paid: Prisma.Decimal | null }[]>`select sum(t.amount) as paid from supplier_payments t where ${limits.supplier_payments} and t.supplier_id is not distinct from ${party} and t.is_advance`;
    const [used] = await tx.$queryRaw<{ taken: Prisma.Decimal | null }[]>`select sum(t.advance_deduction) as taken from progress_claims t where ${limits.progress_claims} and t.direction = ${direction} and t.status = 'approved' and t.${Prisma.raw(direction === 'client' ? 'client_id' : 'supplier_id')} is not distinct from ${party}`;
    return round(Number(row?.paid ?? 0) - Number(used?.taken ?? 0));
  }
}
