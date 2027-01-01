import { Injectable } from '@nestjs/common';
import { bank_accounts, cash_transfers, credit_notes, expenses, invoices, payments, Prisma } from '@prisma/client';
import { currentUser } from '../../common/context';
import { announce, dashboardChanged } from '../../common/dashboard';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { text } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { setting } from '../../common/settings';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { ChartService, ownOrShared } from './chart.service';
import { LedgerService, NON_CASH } from './ledger.service';
import { inPounds, ISSUED, PaperPostings, SPENT } from './paper-postings.service';
import { VoucherService } from './voucher.service';
import { inTurn } from '../../prisma/queue';

const { raw } = Prisma;
type Data<T> = Partial<Record<keyof T, unknown>>;
export type InvoiceData = Data<invoices>;
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
export const money = (value: number) => value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/** Collected, or about to be. */
export const COLLECTING = ['pending', 'processing', 'completed'];
export const VAT_NUMBER = /^3\d{13}3$/;

const comparable = (value: unknown): unknown => (value instanceof Prisma.Decimal ? Number(value) : value instanceof Date ? value.getTime() : value !== null && typeof value === 'object' ? JSON.stringify(value) : value ?? null);
/** Whether any of these differ. A new paper differs in all. */
function moved<T extends object>(before: T | null, after: T, ...keys: (keyof T)[]) { return before === null || keys.some((key) => comparable(before[key]) !== comparable(after[key])); }
/** Only what a form really changed is stored. */
export const changesOf = <T extends object>(before: T, given: Data<T>) => Object.fromEntries(Object.entries(given).filter(([key, value]) => value !== undefined && comparable(value) !== comparable(before[key as keyof T])));

/** Every change to an invoice, a payment, an expense, a bank or a transfer goes through here, so that the rules of the App\Models\Finance models, their entries and the figures of the dashboard hold on every path. */
@Injectable()
export class PapersService {
  constructor(private readonly ledger: LedgerService, private readonly postings: PaperPostings, private readonly records: ClientRecords, private readonly chart: ChartService, private readonly vouchers: VoucherService) {}

  own = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };
  /** With whose it is, who made it and when. */
  stamped = <T extends object>(data: T) => { const now = this.records.now(); return { ...this.own(), created_by: currentUser().id, ...data, created_at: now, updated_at: now }; };

  /** The next number of the year, in a series of the company's own or one that all of them share. One another company took is passed over, as numbers are unique in the whole database. */
  async nextNumber(tx: Tx, table: 'invoices' | 'payments' | 'expenses' | 'credit_notes' | 'petty_cashes' | 'government_invoices' | 'price_quotes' | 'client_file_invoices' | 'client_file_invoice_payments', column: string, start: string, shared = false): Promise<string> {
    await inTurn(tx, table);
    const year = this.records.now().getUTCFullYear();
    const prefix = `${start}${year}-`;
    const { tenantId } = currentUser();
    const [last] = await tx.$queryRaw<{ number: string }[]>`select ${raw(column)} as number from ${raw(table)} where (${shared || tenantId === null} or tenant_id = ${tenantId}::bigint) and starts_with(${raw(column)}, ${prefix}) and (${shared} or extract(year from created_at) = ${year}) order by id desc limit 1 for update`;
    let next = parseInt(last?.number.slice(prefix.length) ?? '', 10) || 0;
    let number: string;
    do number = prefix + String(++next).padStart(4, '0');
    while ((await tx.$queryRaw<unknown[]>`select 1 from ${raw(table)} where ${raw(column)} = ${number}`).length);
    return number;
  }
  /** 1 for pounds. */
  rate(paper: { currency: string; exchange_rate: Prisma.Decimal }) { return paper.currency !== 'EGP' && Number(paper.exchange_rate) > 0 ? paper.exchange_rate : new Prisma.Decimal(1); }
  /** Sums and rates as their columns keep them, so that what is compared is what is stored. */
  rounded<T extends object>(row: T): T {
    return Object.fromEntries(Object.entries(row).map(([key, value]) => [key, value instanceof Prisma.Decimal ? value.toDecimalPlaces(key === 'exchange_rate' ? 6 : 2, Prisma.Decimal.ROUND_HALF_UP) : value])) as T;
  }

  // Invoices: App\Models\Finance\Invoice

  /** Lines, tax and what the client keeps back until the work is accepted. */
  withTotals(before: invoices | null, given: InvoiceData): InvoiceData {
    const next = { ...before, ...given } as invoices;
    const rate = Number(next.tax_rate ?? 0);
    const lines = Object.values(next.items ?? {}) as { quantity?: unknown; rate?: unknown }[];
    const subtotal = sum(lines.map((line) => { const line_total = float(line.quantity) * float(line.rate); return next.is_tax_invoice ? round(line_total) : line_total; }));
    const tax = next.is_tax_invoice ? round((subtotal * rate) / 100) : (subtotal * rate) / 100;
    const kept = next.is_tax_invoice ? round((subtotal * Number(next.retention_percent ?? 0)) / 100) : Number(next.retention_amount ?? 0);
    const [sub, vat, retention, total] = [subtotal, tax, kept, subtotal + tax - kept].map((value) => new Prisma.Decimal(round(value)));
    return { ...given, subtotal: sub, tax_amount: vat, retention_amount: retention, total };
  }

  async saveInvoice(work: Work, before: invoices | null, given: InvoiceData): Promise<invoices> {
    const { tx } = work;
    const next = this.rounded({ ...(before ?? { is_tax_invoice: false, retention_amount: new Prisma.Decimal(0), currency: 'EGP', exchange_rate: new Prisma.Decimal(1) }), ...given } as invoices);
    if (moved(before, next, 'currency', 'exchange_rate')) next.exchange_rate = this.rate(next);
    // The company's own details follow the settings until the invoice is issued.
    if (next.is_tax_invoice && (before === null || before.status === 'draft')) next.seller = await this.seller();
    const issued = ISSUED.includes(next.status) && Number(next.total) > 0;
    if (issued && (moved(before, next, 'total', 'invoice_date') || (before!.status !== next.status && !ISSUED.includes(before!.status)))) await this.ledger.assertOpen(work, next.invoice_date, 'invoice_date');
    const saved = before === null ? await this.addInvoice(tx, next) : await this.changeInvoice(tx, before, next);
    if (!saved) return before!;
    await this.countInvoice(tx, before, saved);
    if (before === null) await announce(work, saved.tenant_id, 'invoice', saved.id, saved.client_id, {
      title: `فاتورة جديدة: ${saved.invoice_number ?? 'N/A'}`, description: `فاتورة للعميل: ${(await this.clientName(tx, saved.client_id)) ?? 'غير محدد'}`, amount: Number(saved.total), status: saved.status,
    }, saved.created_at!);
    dashboardChanged(work, before === null ? saved.tenant_id : null);
    const facts = ['cost_center_id', 'project_id', 'client_id', 'invoice_date', 'tax_amount'] as const;
    if (moved(before, saved, ...facts, 'status', 'total', 'exchange_rate', ...(saved.is_tax_invoice ? ['subtotal', 'retention_amount'] as const : []))) await this.postings.invoice(work, saved, before !== null && moved(before, saved, ...facts));
    if (before !== null && moved(before, saved, 'exchange_rate')) await this.postings.settledAgain(work, saved, this.records.now());
    return saved;
  }
  private async addInvoice(tx: Tx, next: invoices): Promise<invoices> {
    const contract = !next.project_id && next.contract_id ? await tx.contracts.findUnique({ where: { id: next.contract_id }, select: { project_id: true } }) : null;
    const number = next.is_tax_invoice ? await this.nextTaxNumber(tx) : await this.nextNumber(tx, 'invoices', 'invoice_number', text(await setting('accounting.invoice_prefix')));
    return tx.invoices.create({ data: this.stamped({ ...next, invoice_number: number, ...(contract && { project_id: contract.project_id }) }) as Prisma.invoicesUncheckedCreateInput });
  }
  private async changeInvoice(tx: Tx, before: invoices, next: invoices): Promise<invoices | null> {
    const changes = changesOf(before, next);
    if (!Object.keys(changes).length) return null;
    const has = (...keys: (keyof invoices)[]) => keys.some((key) => key in changes);
    if (has('total', 'client_id', 'project_id') || (has('status') && ['draft', 'cancelled'].includes(next.status))) await this.assertNoClaim(tx, before);
    if (before.is_tax_invoice && before.status !== 'draft' && (next.status === 'draft' || (has('status') && before.status === 'cancelled') || has(
      'client_id', 'client_name', 'client_address', 'client_tax_number', 'client_commercial_register', 'items', 'subtotal', 'tax_rate', 'tax_amount', 'retention_percent', 'retention_amount', 'total', 'currency', 'invoice_date', 'invoice_number',
    ))) this.refuseIssued();
    if (has('currency') && ((await tx.payments.count({ where: { invoice_id: before.id, deleted_at: null } })) || (await tx.credit_notes.count({ where: { invoice_id: before.id, deleted_at: null } })))) refuse('currency', 'لا يمكن تغيير عملة فاتورة عليها مدفوعات أو إشعارات ائتمان');
    return tx.invoices.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } });
  }
  private refuseIssued = () => refuse('error', 'الفاتورة الضريبية الصادرة لا تُعدَّل ولا تُحذف؛ ألغِها وأصدر غيرها، أو سجّل لها إشعار ائتمان');
  /** What a progress claim bills changes only with the claim. */
  private async assertNoClaim(tx: Tx, { progress_claim_id: id }: invoices) {
    if (id !== null && (await tx.progress_claims.count({ where: { id, status: 'approved', deleted_at: null } }))) refuse('error', 'هذه فاتورة مستخلص معتمد؛ عدّلها بإلغاء المستخلص وإصدار غيره');
  }
  async removeInvoice(work: Work, invoice: invoices) {
    const { tx } = work;
    await this.assertNoClaim(tx, invoice);
    if (invoice.is_tax_invoice && invoice.status !== 'draft') this.refuseIssued();
    await this.ledger.assertNotClosed(tx, invoice.invoice_date);
    const now = this.records.now();
    const gone = await tx.invoices.update({ where: { id: invoice.id }, data: { deleted_at: now, updated_at: now } });
    await this.countInvoice(tx, invoice, gone);
    dashboardChanged(work, null);
    await this.postings.invoice(work, gone, true);
  }

  async invoiceBack(work: Work, invoice: invoices) {
    if (invoice.is_tax_invoice && invoice.status === 'draft') await work.tx.invoices.update({ where: { id: invoice.id }, data: { seller: await this.seller() } });
    await this.countInvoice(work.tx, null, invoice);
    dashboardChanged(work, null);
    await this.postings.invoice(work, invoice, false);
  }
  async paymentBack(work: Work, payment: payments) {
    const { tx } = work;
    await this.countPayment(tx, null, payment);
    await this.followCustodies(tx, payment.custody_id);
    if (payment.status === 'completed') {
      await this.moveBank(tx, payment.bank_account_id, Number(payment.amount), payment);
      await this.followInvoice(work, payment.invoice_id);
      const invoice = payment.invoice_id === null ? null : await tx.invoices.findFirst({ where: { ...this.own(), id: payment.invoice_id, deleted_at: null } });
      if (invoice && (await this.collected(tx, invoice.id)) > round(Number(invoice.total) - (await this.credited(tx, invoice.id)))) refuse('error', 'لا يمكن الاستعادة: المبلغ أكبر من المتبقي على الفاتورة');
    }
    await this.postings.payment(work, payment, true);
  }
  async expenseBack(work: Work, expense: expenses) {
    if (expense.status === 'paid') await this.moveExpense(work.tx, expense, -1);
    await this.postings.expense(work, expense, true, true);
  }
  async seller() {
    const of = async (key: string) => text(await setting(`tax_invoice.${key}`));
    return { name: await of('seller_name'), vat_number: await of('vat_number'), commercial_register: await of('commercial_register'), phone: await of('phone'), address: await of('address'), logo: await of('logo') };
  }
  async canIssueTax() { const { name, vat_number: number } = await this.seller(); return name !== '' && VAT_NUMBER.test(number); }
  /** A series of its own, one for the whole database. The number of a deleted invoice is not used again. */
  private async nextTaxNumber(tx: Tx): Promise<string> {
    await inTurn(tx, 'invoices');
    const prefix = text(await setting('tax_invoice.prefix'));
    const taken = (await tx.$queryRaw<{ number: string }[]>`select invoice_number as number from invoices where is_tax_invoice and starts_with(invoice_number, ${prefix}) order by id desc for update`).map((row) => row.number.slice(prefix.length)).filter((rest) => /^\d+$/.test(rest));
    return prefix + String(Math.max(Math.max(...taken.map(Number), 0) + 1, Math.trunc(float(await setting('tax_invoice.start_number'))))).padStart(5, '0');
  }

  /** Notes taken off an invoice. */
  credited = async (tx: Tx, invoiceId: bigint, but = 0n) => round(Number((await tx.credit_notes.aggregate({ where: { invoice_id: invoiceId, status: 'applied', deleted_at: null, id: { not: but } }, _sum: { amount: true } }))._sum.amount ?? 0));
  collected = async (tx: Tx, invoiceId: bigint, but = 0n) => round(Number((await tx.payments.aggregate({ where: { invoice_id: invoiceId, status: 'completed', deleted_at: null, id: { not: but } }, _sum: { amount: true } }))._sum.amount ?? 0));
  /** An invoice is paid, partly paid or back to sent by what was collected on it. */
  private async followInvoice(work: Work, id: bigint | null) {
    const { tx } = work;
    const invoice = id === null ? null : await tx.invoices.findFirst({ where: { ...this.own(), id, deleted_at: null } });
    if (!invoice || invoice.status === 'cancelled') return;
    const [paid, credited, total] = [await this.collected(tx, invoice.id), await this.credited(tx, invoice.id), Number(invoice.total)];
    const status = paid > 0 ? (paid >= round(total - credited) ? 'paid' : 'partially_paid') : invoice.status !== 'draft' && credited > 0 && credited >= total ? 'paid' : ['paid', 'partially_paid'].includes(invoice.status) ? 'sent' : null;
    if (status && status !== invoice.status) await this.saveInvoice(work, invoice, { status });
  }

  // Credit notes: App\Models\Finance\CreditNote

  /** A note on an invoice is of the same client and currency, and no more than is still to be collected. */
  private async assertNoteFits(tx: Tx, note: Pick<credit_notes, 'invoice_id' | 'client_id' | 'currency' | 'amount'>, but = 0n): Promise<invoices | null> {
    if (!note.invoice_id) return null;
    // A payment and a note at once: the second waits, then sees what the first left.
    await tx.$queryRaw`select id from invoices where id = ${note.invoice_id} for update`;
    const invoice = (await tx.invoices.findFirst({ where: { ...this.own(), id: note.invoice_id, deleted_at: null } })) ?? refuse('invoice_id', 'الفاتورة المرتبطة غير موجودة.');
    if (invoice.client_id && invoice.client_id !== note.client_id) refuse('invoice_id', 'الفاتورة لا تخص العميل المختار.');
    if (invoice.currency !== note.currency) refuse('currency', `عملة الإشعار يجب أن تطابق عملة الفاتورة (${invoice.currency}).`);
    const left = round(Number(invoice.total) - (await this.collected(tx, invoice.id)) - (await this.credited(tx, invoice.id, but)));
    if (round(Number(note.amount)) > left) refuse('amount', `المبلغ أكبر من المتبقي غير المحصل على الفاتورة (${money(Math.max(0, left))}).`);
    return invoice;
  }
  async saveNote({ tx }: Work, before: credit_notes | null, given: Data<credit_notes>): Promise<credit_notes> {
    const next = this.rounded({ ...(before ?? {}), ...given } as credit_notes);
    const invoice = await this.assertNoteFits(tx, next, before?.id);
    // It takes from the invoice at the invoice's own rate.
    next.exchange_rate = invoice?.exchange_rate ?? this.rate(next);
    next.invoice_number = invoice?.invoice_number ?? null;
    if (before === null) return tx.credit_notes.create({ data: this.stamped({ ...next, credit_note_number: await this.nextNumber(tx, 'credit_notes', 'credit_note_number', 'CN-') }) });
    const changes = changesOf(before, next);
    return Object.keys(changes).length ? tx.credit_notes.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } }) : before;
  }
  async applyNote(work: Work, id: bigint): Promise<credit_notes> {
    const { tx } = work;
    await tx.$queryRaw`select id from credit_notes where id = ${id} for update`;
    const note = await tx.credit_notes.findUniqueOrThrow({ where: { id } });
    if (!['pending', 'approved'].includes(note.status) || note.deleted_at) refuse('apply', 'الإشعار المصدر فقط (غير المسودة وغير المطبق) هو الذي يمكن اعتماده');
    const invoice = await this.assertNoteFits(tx, note, note.id);
    await this.ledger.assertOpen(work, note.issue_date, 'issue_date');
    const now = this.records.now();
    const applied = await tx.credit_notes.update({ where: { id }, data: { status: 'applied', approved_by: currentUser().id, approved_at: now, updated_at: now } });
    await this.ledger.guarded(work, note.tenant_id, () => this.postings.creditNote(work, applied, invoice));
    await this.followInvoice(work, note.invoice_id);
    return applied;
  }
  async removeNote({ tx }: Work, note: credit_notes) {
    await this.ledger.assertNotClosed(tx, note.issue_date);
    const now = this.records.now();
    await tx.credit_notes.update({ where: { id: note.id }, data: { deleted_at: now, updated_at: now } });
  }

  // Payments: App\Models\Finance\Payment

  async savePayment(work: Work, before: payments | null, given: Data<payments>): Promise<payments> {
    const { tx } = work;
    const next = this.rounded({ ...(before ?? { is_advance: false, exchange_rate: new Prisma.Decimal(1) }), ...given } as payments);
    if (moved(before, next, 'currency', 'exchange_rate')) next.exchange_rate = this.rate(next);
    if (next.invoice_id || next.is_advance) next.counter_account_id = null;
    if (before) this.assertFee(before, next);
    await this.assertFits(tx, before, next);
    const booked = this.isBooked(before, next);
    if (next.status === 'completed' && booked) await this.ledger.assertOpen(work, next.payment_date, 'payment_date');
    let saved: payments;
    if (before === null) saved = await tx.payments.create({ data: this.stamped({ ...next, payment_number: await this.nextNumber(tx, 'payments', 'payment_number', text(await setting('accounting.payment_prefix'))) }) });
    else {
      const changes = changesOf(before, next);
      saved = Object.keys(changes).length ? await tx.payments.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } }) : before;
    }
    if (saved !== before) {
      await this.countPayment(tx, before, saved);
      if (moved(before, saved, 'status', 'amount', 'payment_date', 'invoice_id', 'client_id', 'payment_method')) await this.announcePayment(work, saved);
    }
    if (booked) {
      if (before?.status === 'completed') await this.moveBank(tx, before.bank_account_id, -Number(before.amount), before);
      if (saved.status === 'completed') await this.moveBank(tx, saved.bank_account_id, Number(saved.amount), saved);
      for (const id of new Set([saved.invoice_id, before?.invoice_id ?? null])) await this.followInvoice(work, id);
    }
    if (saved.status !== 'completed') await this.reopenFee(tx, saved);
    if (booked) await this.postings.payment(work, saved, true);
    await this.vouchers.issue(work, 'payment', saved.id);
    if (before && saved !== before && saved.status !== 'completed') await this.uncollect(tx, saved.id);
    await this.followCustodies(tx, saved.custody_id, before?.custody_id ?? null);
    return saved;
  }
  async removePayment(work: Work, payment: payments) {
    const { tx } = work;
    await this.ledger.assertNotClosed(tx, payment.payment_date);
    const now = this.records.now();
    const gone = await tx.payments.update({ where: { id: payment.id }, data: { deleted_at: now, updated_at: now } });
    await this.countPayment(tx, payment, gone);
    await this.postings.payment(work, gone, true);
    await this.uncollect(tx, payment.id);
    await this.followCustodies(tx, payment.custody_id);
    if (payment.status === 'completed') {
      await this.moveBank(tx, payment.bank_account_id, -Number(payment.amount), payment);
      await this.followInvoice(work, payment.invoice_id);
    }
    await this.reopenFee(tx, payment);
  }
  /** Whether this change touches the books. */
  private isBooked = (before: payments | null, next: payments) => (before?.status === 'completed') !== (next.status === 'completed') || (next.status === 'completed' && moved(
    before, next, 'amount', 'exchange_rate', 'currency', 'payment_date', 'bank_account_id', 'invoice_id', 'custody_id', 'cost_center_id', 'client_id', 'is_advance', 'counter_account_id',
  ));
  /** Money confirmed on the client's journey is changed there. */
  private assertFee(before: payments, next: payments) {
    if (!/^(visit-fee|price-3d|stage-amount)-\d+/.test(before.idempotency_key ?? '')) return;
    if (moved(before, next, 'amount')) refuse('amount', 'لا يمكن تعديل مبلغ مسجل من رحلة العميل من هنا. ألغِ الدفعة ثم أكد الاستلام من جديد.');
    if (next.status === 'completed' && before.idempotency_key!.includes(':void:')) refuse('status', 'هذه الدفعة أُلغيت وأُعيد فتح تأكيد الاستلام؛ سجّل الاستلام من رحلة العميل بدلاً من إعادة تفعيلها.');
  }
  /** In the invoice's own currency, and no more than is left on it. */
  private async assertFits(tx: Tx, before: payments | null, next: payments) {
    if (!next.invoice_id) return;
    // Two payments at once: the second waits, then sees what the first left.
    await tx.$queryRaw`select id from invoices where id = ${next.invoice_id} for update`;
    const invoice = await tx.invoices.findFirst({ where: { ...this.own(), id: next.invoice_id, deleted_at: null } });
    if (!invoice) return;
    if (moved(before, next, 'currency', 'invoice_id') && invoice.currency !== next.currency) refuse('currency', `عملة الدفعة يجب أن تكون نفس عملة الفاتورة (${invoice.currency})`);
    if (!COLLECTING.includes(next.status) || !moved(before, next, 'amount', 'invoice_id', 'status')) return;
    const left = round(Math.max(0, Number(invoice.total) - (await this.credited(tx, invoice.id)) - (await this.collected(tx, invoice.id, before?.id))));
    if (round(Number(next.amount)) > left) refuse('amount', `المبلغ أكبر من المتبقي على الفاتورة (${money(left)}).`);
  }
  /** A fee taken back waits on the client's journey to be confirmed again. */
  private async reopenFee(tx: Tx, payment: payments) {
    const key = payment.idempotency_key ?? '';
    const [, kind, stage] = /^(visit-fee|price-3d)-(\d+)$/.exec(key) ?? [];
    if (!kind && !/^stage-amount-\d+-f_[a-z0-9]{8}$/.test(key)) return;
    const now = this.records.now();
    if (kind) {
      const [link, ...rest] = kind === 'visit-fee' ? ['fee_payment_id', 'fee_confirmed_at', 'fee_confirmed_by'] : ['payment_id', 'paid_at', 'paid_by'];
      await tx.$queryRaw`select id from client_assignments where id = ${BigInt(stage!)} for update`;
      const row = await tx.client_assignments.findUnique({ where: { id: BigInt(stage!) } });
      const meta = (row?.meta ?? {}) as Record<string, unknown>;
      if (row && BigInt(Math.trunc(float(meta[link]))) === payment.id) {
        const open = Object.fromEntries(Object.entries(meta).filter(([name]) => name !== link && !rest.includes(name)));
        await tx.client_assignments.update({ where: { id: row.id }, data: { meta: { ...open, reopened_at: this.records.iso(now) }, updated_at: now } });
      }
    }
    await tx.payments.update({ where: { id: payment.id }, data: { idempotency_key: `${key}:void:${payment.id}`, updated_at: now } });
  }
  /** A cheque whose collection was taken back is at the bank again. */
  private uncollect = (tx: Tx, paymentId: bigint) => tx.cheques.updateMany({ where: { payment_id: paymentId, deleted_at: null }, data: { status: 'deposited', payment_id: null, settled_at: null, updated_at: this.records.now() } });
  /** What an employee holds includes what was collected into it. */
  async followCustodies(tx: Tx, ...ids: (bigint | null)[]) {
    for (const id of new Set(ids)) {
      const custody = id === null ? null : await tx.custodies.findFirst({ where: { id, deleted_at: null } });
      if (!custody) continue;
      const [row] = await tx.$queryRaw<{ total: Prisma.Decimal }[]>`select coalesce((select sum(amount * exchange_rate) from payments where custody_id = ${custody.id} and status = 'completed' and deleted_at is null), 0) + coalesce((select sum(amount) from client_file_invoice_payments where custody_id = ${custody.id} and deleted_at is null), 0) as total`;
      const collected = round(Number(row!.total));
      const changes = changesOf(custody, { collected_amount: collected, remaining_amount: round(Number(custody.amount) + collected - Number(custody.total_expenses)) });
      if (Object.keys(changes).length) await tx.custodies.update({ where: { id: custody.id }, data: { ...changes, updated_at: this.records.now() } });
    }
  }

  // Expenses: App\Models\Finance\Expense

  async saveExpense(work: Work, before: expenses | null, given: Data<expenses>): Promise<expenses> {
    const { tx } = work;
    const now = this.records.now();
    const next = this.rounded({ ...(before ?? { supplier_id: null, exchange_rate: new Prisma.Decimal(1) }), ...given } as expenses);
    if (moved(before, next, 'currency', 'exchange_rate')) next.exchange_rate = this.rate(next);
    // The day a supplier was really paid is the day of that entry.
    if (next.supplier_id !== null && moved(before, next, 'status', 'supplier_id')) {
      if (next.status !== 'paid') [next.paid_at, next.paid_by] = [null, null];
      else if (!next.paid_at) [next.paid_at, next.paid_by] = [before === null || before.status === 'paid' ? next.expense_date : now, currentUser().id];
    }
    next.payment_method ??= 'cash';
    // The cost of a project is always on the project's own center.
    next.cost_center_id = (await this.ledger.centerOfProject(tx, next.project_id)) ?? next.cost_center_id;
    const [cost, payment] = [this.costMoved(before, next), this.payingMoved(before, next)];
    if (SPENT.includes(next.status) && (cost || payment)) await this.ledger.assertOpen(work, next.expense_date, 'expense_date');
    let saved: expenses;
    if (before === null) saved = await tx.expenses.create({ data: this.stamped({ ...next, expense_number: await this.nextNumber(tx, 'expenses', 'expense_number', text(await setting('accounting.expense_prefix'))) }) });
    else {
      const changes = changesOf(before, next);
      if (!Object.keys(changes).length) return before;
      saved = await tx.expenses.update({ where: { id: before.id }, data: { ...changes, updated_at: now } });
      if (saved.status === 'paid' && before.status !== 'paid') await this.moveExpense(tx, saved, -1);
    }
    if (cost || payment) await this.postings.expense(work, saved, cost, payment);
    await this.vouchers.issue(work, 'expense', saved.id);
    return saved;
  }
  async removeExpense(work: Work, expense: expenses) {
    const { tx } = work;
    await this.ledger.assertNotClosed(tx, expense.expense_date);
    const now = this.records.now();
    const gone = await tx.expenses.update({ where: { id: expense.id }, data: { deleted_at: now, updated_at: now } });
    await this.postings.expense(work, gone, true, true);
    if (expense.status === 'paid') await this.moveExpense(tx, expense, 1);
  }
  private moveExpense = async (tx: Tx, expense: expenses, sign: 1 | -1) => { if (NON_CASH.includes(expense.payment_method)) await this.moveBank(tx, expense.bank_account_id, sign * Number(expense.amount), expense); };
  private costMoved(before: expenses | null, next: expenses) {
    const live = SPENT.includes(next.status);
    return live !== SPENT.includes(before?.status ?? '') || (live && moved(before, next, 'amount', 'exchange_rate', 'expense_date', 'account_id', 'analysis_id', 'cost_center_id', 'project_id', 'supplier_id', ...(next.supplier_id ? [] : ['bank_account_id' as const])));
  }
  private payingMoved(before: expenses | null, next: expenses) {
    const paid = (row: expenses | null) => row?.status === 'paid' && row.supplier_id !== null;
    return paid(next) !== paid(before) || (paid(next) && moved(before, next, 'amount', 'exchange_rate', 'supplier_id', 'bank_account_id', 'payment_method', 'paid_at', 'cost_center_id', 'project_id'));
  }

  // Banks and treasuries: App\Models\Finance\BankAccount

  /** A bank alone on its account has the balance of the account. One that shares it keeps a balance of its own. */
  followsBooks = async (tx: Tx, bank: Pick<bank_accounts, 'account_id'> & { id?: bigint }) => bank.account_id !== null && !(await tx.bank_accounts.count({ where: { AND: [ownOrShared()], account_id: bank.account_id, deleted_at: null, id: { not: bank.id ?? 0n } } }));
  async bookBalance(tx: Tx, bank: Pick<bank_accounts, 'account_id' | 'opening_balance'>): Promise<number> {
    const account = await tx.chart_of_accounts.findFirst({ where: { id: bank.account_id!, deleted_at: null } });
    return round(Number(account?.current_balance ?? 0) + (Number(account?.opening_balance ?? 0) ? 0 : Number(bank.opening_balance ?? 0)));
  }
  private async moveBank(tx: Tx, id: bigint | null, amount: number, paper: { exchange_rate: Prisma.Decimal }) {
    const bank = id === null ? null : await tx.bank_accounts.findFirst({ where: { AND: [ownOrShared()], id, deleted_at: null } });
    if (!bank || (await this.followsBooks(tx, bank))) return;
    await tx.bank_accounts.update({ where: { id: bank.id }, data: { balance: { increment: bank.currency === 'EGP' ? inPounds(amount, paper) : amount }, updated_at: this.records.now() } });
  }
  async saveBank(work: Work, before: bank_accounts | null, given: Data<bank_accounts>): Promise<bank_accounts> {
    const { tx } = work;
    const next = this.rounded({ ...(before ?? { opening_balance: new Prisma.Decimal(0), balance: new Prisma.Decimal(0), kind: 'bank', status: 'active', branch_id: null }), ...given } as bank_accounts);
    if (before === null) {
      const cash = next.kind === 'cash';
      // Without an account it could not be chosen for any payment, so it gets one.
      next.account_id ??= (await this.ledger.openAccount(work, cash ? 1101 : 1151, 'assets', next.account_name)).id;
      if (cash) { next.bank_name ??= 'خزينة'; next.account_number ??= '-'; }
      if (!Number(next.balance)) next.balance = next.opening_balance;
    }
    const follows = await this.followsBooks(tx, next);
    if (follows) next.balance = new Prisma.Decimal(await this.bookBalance(tx, next));
    let saved: bank_accounts;
    if (before === null) saved = await tx.bank_accounts.create({ data: this.stamped(next) });
    else {
      const changes = changesOf(before, next);
      if (!Object.keys(changes).length) return before;
      saved = await tx.bank_accounts.update({ where: { id: before.id }, data: { ...changes, updated_at: this.records.now() } });
    }
    // The whole balance is its branch's, what was posted before included.
    if (saved.account_id && (before === null ? saved.branch_id : moved(before, saved, 'branch_id', 'account_id'))) await this.moveLines(tx, saved.account_id);
    // The opening balance typed here is that of the account, or the balance sheet would miss it.
    if (follows && (before === null ? Number(saved.opening_balance) : moved(before, saved, 'opening_balance') || (moved(before, saved, 'account_id') && Number(saved.opening_balance)))) {
      const account = await tx.chart_of_accounts.findFirst({ where: { AND: [ownOrShared()], id: saved.account_id!, deleted_at: null } });
      if (account) await this.chart.update(work, account, { opening_balance: saved.opening_balance });
    }
    return saved;
  }
  private async moveLines(tx: Tx, accountId: bigint) {
    const banks = await tx.bank_accounts.findMany({ where: { account_id: accountId, deleted_at: null }, distinct: ['branch_id'], select: { branch_id: true } });
    await tx.$executeRaw`update journal_entry_lines set branch_id = ${banks.length === 1 ? banks[0]!.branch_id : null} where account_id = ${accountId}`;
  }

  // Cash transfers: App\Models\Finance\CashTransfer

  async addTransfer(work: Work, given: Data<cash_transfers>) {
    const row = await work.tx.cash_transfers.create({ data: this.stamped(this.rounded(given)) as Prisma.cash_transfersUncheckedCreateInput });
    await this.postings.transfer(work, row);
  }
  async removeTransfer(work: Work, row: cash_transfers) {
    await this.postings.undoTransfer(work, row);
    const now = this.records.now();
    await work.tx.cash_transfers.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
  }

  // The dashboard, which Laravel still draws

  private clientName = async (tx: Tx, id: bigint | null) => (id === null ? null : (await tx.clients.findFirst({ where: { id, deleted_at: null }, select: { name: true } }))?.name ?? null);
  private async count(tx: Tx, tenantId: bigint, day: string, { made = 0, billed = 0, paid = 0 }) {
    const now = this.records.now().toISOString().slice(0, 19);
    await tx.$executeRaw`insert into dashboard_daily_metrics as m (tenant_id, stat_date, tasks_completed_count, invoices_created_count, invoices_total, payments_total, revenue_sum, created_at, updated_at)
      values (${tenantId}, ${day}::date, 0, ${made}::int, ${billed}::numeric, ${paid}::numeric, ${paid}::numeric, ${now}::timestamp, ${now}::timestamp)
      on conflict (tenant_id, stat_date) do update set invoices_created_count = m.invoices_created_count + excluded.invoices_created_count, invoices_total = m.invoices_total + excluded.invoices_total,
        payments_total = m.payments_total + excluded.payments_total, revenue_sum = m.revenue_sum + excluded.revenue_sum, updated_at = excluded.updated_at`;
  }
  private async countInvoice(tx: Tx, before: invoices | null, after: invoices) {
    const { tenant_id: tenantId } = after;
    if (!tenantId) return;
    const gone = after.deleted_at !== null;
    const billed = round((gone ? 0 : inPounds(after.total, after)) - (before ? inPounds(before.total, before) : 0));
    const made = gone ? -1 : before ? 0 : 1;
    if (made || billed) await this.count(tx, tenantId, dayText(after.created_at ?? this.records.now()), { made, billed });
    await tx.dashboard_summary_cache.deleteMany({ where: { tenant_id: tenantId } });
  }
  private async countPayment(tx: Tx, before: payments | null, after: payments) {
    const { tenant_id: tenantId } = after;
    if (!tenantId) return;
    const days = new Map<string, number>();
    const add = (row: payments, sign: number) => { const day = dayText(row.payment_date); days.set(day, round((days.get(day) ?? 0) + sign * inPounds(row.amount, row))); };
    if (before?.status === 'completed') add(before, -1);
    if (after.status === 'completed' && after.deleted_at === null) add(after, 1);
    for (const [day, paid] of days) if (paid) await this.count(tx, tenantId, day, { paid });
    await tx.dashboard_summary_cache.deleteMany({ where: { tenant_id: tenantId } });
  }
  private async announcePayment(work: Work, payment: payments) {
    const { tx } = work;
    const invoice = payment.invoice_id === null ? null : await tx.invoices.findFirst({ where: { id: payment.invoice_id, deleted_at: null } });
    const [name, number] = [(await this.clientName(tx, payment.client_id)) ?? 'غير محدد', payment.invoice_number ?? invoice?.invoice_number ?? 'N/A'];
    const day = payment.payment_date;
    await announce(work, payment.tenant_id, 'payment', payment.id, payment.client_id ?? invoice?.client_id ?? null, {
      title: `دفعة: ${number}`, description: `دفعة من العميل: ${name}`, amount: Number(payment.amount), status: payment.status, client_name: name, invoice_number: number,
      payment_date_label: `${String(day.getUTCDate()).padStart(2, '0')} ${day.toLocaleString('en-US', { month: 'short', timeZone: 'UTC' })} ${day.getUTCFullYear()}`, payment_method: payment.payment_method,
    }, new Date(day.getTime() + 43_200_000));
    dashboardChanged(work, payment.tenant_id, false);
  }
}
