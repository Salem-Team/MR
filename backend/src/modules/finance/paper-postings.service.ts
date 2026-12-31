import { Injectable } from '@nestjs/common';
import { cash_transfers, credit_notes, expenses, invoices, payments, Prisma } from '@prisma/client';
import { currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { round } from '../../common/numbers';
import type { Tx, Work } from '../clients/records.service';
import { ownOrShared } from './chart.service';
import { LedgerService, Line, NON_CASH, Rejected } from './ledger.service';

export const CREDIT_NOTE = 'App\\Models\\Finance\\CreditNote';
/** States in which an invoice is income, and an expense a cost. */
export const ISSUED = ['sent', 'paid', 'partially_paid', 'overdue'];
export const SPENT = ['approved', 'paid'];
type Money = Prisma.Decimal | number;
/** The books are in pounds: a paper's amount at its own rate. */
export const inPounds = (amount: Money, { exchange_rate: rate }: { exchange_rate: Prisma.Decimal }) => round(Number(amount) * Number(rate));
const debit = (account: bigint, description: string, amount: number, more: Partial<Line> = {}): Line => ({ account, description, debit: amount, credit: 0, ...more });
const credit = (account: bigint, description: string, amount: number, more: Partial<Line> = {}): Line => ({ account, description, debit: 0, credit: amount, ...more });

/** Journal entries of invoices, payments, expenses and cash transfers: AutoEntryService and FinanceDocumentService. Each paper has one live entry, reversed and written again when the paper changes. */
@Injectable()
export class PaperPostings {
  constructor(private readonly ledger: LedgerService) {}

  // Invoices

  /** `changed`: something other than the total moved, such as the day, the client or the project. */
  async invoice(work: Work, invoice: invoices, changed: boolean) {
    const { tx } = work;
    const issued = invoice.deleted_at === null && Number(invoice.total) > 0 && ISSUED.includes(invoice.status);
    await this.ledger.guarded(work, invoice.tenant_id, async () => {
      const live = await this.ledger.live(tx, ['invoice', invoice.id]);
      if (issued && live.length === 1 && !changed && Math.abs(Number(live[0]!.total_debit) - inPounds(invoice.total, invoice) - inPounds(invoice.retention_amount, invoice)) < 0.01) return;
      for (const entry of live) await this.ledger.reverse(work, entry, issued);
      if (issued) await this.issue(work, invoice);
    });
  }
  private async issue(work: Work, invoice: invoices) {
    const { tx } = work;
    const [owed, income] = [await this.ledger.account(tx, invoice.tenant_id, 'assets', '1200'), await this.ledger.account(tx, invoice.tenant_id, 'revenue', '4100')];
    if (!owed || !income) throw new Rejected('يجب إعداد حسابات الذمم المدينة والإيرادات في دليل الحسابات');
    const { invoice_number: number } = invoice;
    const total = inPounds(invoice.total, invoice);
    // The tax of a progress claim is in the claim's own entry.
    const tax = invoice.progress_claim_id ? 0 : inPounds(invoice.tax_amount, invoice);
    const kept = invoice.is_tax_invoice ? inPounds(invoice.retention_amount, invoice) : 0;
    const lines = [debit(owed.id, `ذمم مدينة - فاتورة ${number}`, total), credit(income.id, `إيرادات - فاتورة ${number}`, round(total + kept - tax))];
    if (tax > 0) lines.push(credit((await this.ledger.systemAccount(work, 'vat_output')).id, `ضريبة القيمة المضافة - فاتورة ${number}`, tax));
    if (kept > 0) lines.push(debit((await this.ledger.systemAccount(work, 'client_retention')).id, `محتجز ضمان أعمال - فاتورة ${number}`, kept));
    await this.ledger.book(work, {
      tenantId: invoice.tenant_id, date: invoice.invoice_date, description: `فاتورة ${number}`, narration: 'قيد تلقائي من الفاتورة', reference: ['invoice', invoice.id], type: 'AutoSales', source: invoice,
    }, lines, await this.ledger.centerOf(tx, invoice));
  }
  /** Another rate for an invoice: what settled it settles it at the new rate. */
  async settledAgain(work: Work, invoice: invoices, now: Date) {
    const { tx } = work;
    for (const payment of await tx.payments.findMany({ where: { invoice_id: invoice.id, status: 'completed', deleted_at: null }, orderBy: { id: 'asc' } })) await this.payment(work, payment, true);
    for (const row of await tx.credit_notes.findMany({ where: { invoice_id: invoice.id, deleted_at: null }, orderBy: { id: 'asc' } })) {
      const note = Number(row.exchange_rate) === Number(invoice.exchange_rate) ? row : await tx.credit_notes.update({ where: { id: row.id }, data: { exchange_rate: invoice.exchange_rate, updated_at: now } });
      const live = await this.ledger.live(tx, [CREDIT_NOTE, note.id]);
      if (!live.length) continue;
      await this.ledger.guarded(work, note.tenant_id, async () => {
        for (const entry of live) await this.ledger.reverse(work, entry, true);
        await this.creditNote(work, note, invoice);
      });
    }
  }
  /** Takes from the client's debt and from income. */
  async creditNote(work: Work, note: credit_notes, invoice: invoices | null) {
    const { tx } = work;
    const income = await this.ledger.needAccount(tx, note.tenant_id, 'revenue', '4100', 'إيرادات');
    const owed = await this.ledger.needAccount(tx, note.tenant_id, 'assets', '1200', 'الذمم المدينة');
    const amount = inPounds(note.amount, note);
    const live = invoice ? (await this.ledger.live(tx, ['invoice', invoice.id])).map((entry) => entry.id) : [];
    const posted = await tx.journal_entry_lines.findMany({ where: { journal_entry_id: { in: live } }, orderBy: { id: 'asc' } });
    const label = `إشعار ائتمان ${note.credit_note_number}`;
    const lines = [debit(income.id, `${label} - تخفيض إيرادات`, amount), credit(owed.id, `${label} - تخفيض ذمم مدينة`, amount)];
    if (invoice && Number(invoice.tax_amount) > 0) {
      const gross = Number(invoice.total) + Number(invoice.retention_amount);
      const { id: tax } = await this.ledger.systemAccount(work, 'vat_output');
      // An invoice posted with its tax gives back the same share of it.
      if (gross > 0 && (invoice.progress_claim_id || posted.some((line) => line.account_id === tax))) {
        const share = round(amount * Math.min(Number(invoice.tax_amount) / gross, 1));
        lines[0]!.debit = round(amount - share);
        lines.push(debit(tax, `${label} - عكس ضريبة`, share));
      }
    }
    await this.ledger.book(work, { tenantId: note.tenant_id, date: note.issue_date, description: label, narration: 'قيد تلقائي من تطبيق إشعار الائتمان', reference: [CREDIT_NOTE, note.id], source: note }, lines,
      posted.find((line) => line.cost_center_id !== null)?.cost_center_id ?? (invoice && (await this.ledger.centerOf(tx, invoice))));
  }

  /** Reverses what a paper has in the books, then posts it again if it is due. */
  private async sync(work: Work, [type, paper]: [string, payments | expenses], isDue: boolean, changed: boolean, make: () => Promise<void>) {
    const { tx } = work;
    const due = isDue && paper.deleted_at === null && Number(paper.amount) > 0;
    const live = await this.ledger.live(tx, [type, paper.id]);
    if (live.length ? due && !changed : !due) return;
    // A draft waiting for the accountant is that paper's entry already.
    if (!live.length && (await tx.journal_entries.count({ where: { reference_type: type === 'expense_payment' ? 'expense' : type, reference_id: paper.id, status: 'draft' } }))) return;
    await this.ledger.guarded(work, paper.tenant_id, async () => {
      for (const entry of live) await this.ledger.reverse(work, entry, due);
      if (due) await make();
    });
  }
  private bank = (tx: Tx, id: bigint | null) => (id === null ? null : tx.bank_accounts.findFirst({ where: { AND: [ownOrShared()], id, deleted_at: null } }));

  // Payments

  payment = (work: Work, payment: payments, changed: boolean) => this.sync(work, ['payment', payment], payment.status === 'completed', changed, () => this.collect(work, payment));
  private async collect(work: Work, payment: payments) {
    const { tx } = work;
    const { tenant_id: tenantId } = payment;
    const invoice = payment.invoice_id === null ? null : await tx.invoices.findFirst({ where: { id: payment.invoice_id, deleted_at: null } });
    // What a payment settles has to be in the books first.
    if (invoice) await this.invoice(work, invoice, false);
    const into = payment.custody_id ? (await this.ledger.needAccount(tx, tenantId, 'assets', '1300', 'عهدة موظفين')).id : (await this.bank(tx, payment.bank_account_id))?.account_id ?? (await this.ledger.cashOf(tx, tenantId, payment));
    if (!into) throw new Rejected('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
    const against = await this.against(work, payment, into);
    const received = inPounds(payment.amount, payment);
    const settled = invoice ? inPounds(payment.amount, invoice) : received;
    const number = payment.invoice_number ?? '';
    const lines = [debit(into, `استلام دفعة - فاتورة ${number}`, received), credit(against, `دفعة - فاتورة ${number}`, settled)];
    const difference = round(received - settled);
    if (Math.abs(difference) >= 0.01) lines.push({ account: (await this.ledger.systemAccount(work, 'fx_difference')).id, description: `فرق سعر العملة - فاتورة ${number}`, debit: Math.max(-difference, 0), credit: Math.max(difference, 0) });
    await this.ledger.book(work, { tenantId, date: payment.payment_date, description: `دفعة - ${payment.payment_number ?? ''}`, narration: 'قيد تلقائي من الدفعة', reference: ['payment', payment.id], type: 'AutoPayment', source: payment }, lines,
      payment.cost_center_id ?? (invoice && (await this.ledger.centerOf(tx, invoice))) ?? (await this.ledger.centerOfClient(tx, payment.client_id)));
  }
  /** What a payment is for: the client's debt, money held for the client, the account the accountant chose, else income. */
  private async against(work: Work, payment: payments, into: bigint): Promise<bigint> {
    const { tx } = work;
    if (payment.is_advance && !payment.invoice_id) return (await this.ledger.systemAccount(work, 'client_advances')).id;
    const chosen = payment.counter_account_id && !payment.invoice_id ? await tx.chart_of_accounts.findFirst({ where: { id: payment.counter_account_id, deleted_at: null } }) : null;
    const account = chosen ?? (await (payment.invoice_id ? this.ledger.account(tx, payment.tenant_id, 'assets', '1200') : this.ledger.account(tx, payment.tenant_id, 'revenue', '4100')));
    if (!account) throw new Rejected('يجب إعداد حسابي الذمم المدينة (1200) والإيرادات (4100) في دليل الحسابات');
    if (chosen?.id === into) throw new ValidationError({ counter_account_id: ['الحساب المقابل هو نفسه حساب الاستلام'] });
    return account.id;
  }

  // Expenses

  /** What was spent, and for a supplier's expense also its payment: from what is owed to the supplier to the cash. */
  async expense(work: Work, expense: expenses, changed: boolean, paymentChanged: boolean) {
    await this.sync(work, ['expense', expense], SPENT.includes(expense.status), changed, () => this.spend(work, expense));
    await this.sync(work, ['expense_payment', expense], expense.status === 'paid' && expense.supplier_id !== null, paymentChanged, () => this.paySupplier(work, expense));
  }
  private payable = (tx: Tx, tenantId: bigint | null) => this.ledger.needAccount(tx, tenantId, 'liabilities', '2100', 'الموردين / الذمم الدائنة');
  private async spend(work: Work, expense: expenses) {
    const { tx } = work;
    const { tenant_id: tenantId, supplier_id: supplier } = expense;
    const cost = (expense.account_id && (await tx.chart_of_accounts.findFirst({ where: { id: expense.account_id, deleted_at: null } }))) || (await this.ledger.account(tx, tenantId, 'expenses', '5200'));
    if (!cost) throw new Rejected('يجب إعداد حساب مصروف في دليل الحسابات');
    const from = supplier !== null ? (await this.payable(tx, tenantId)).id : (await this.bank(tx, expense.bank_account_id))?.account_id
      ?? (NON_CASH.includes(expense.payment_method) ? await this.ledger.payFrom(tx, tenantId, expense.payment_method, null, expense) : await this.ledger.cashOf(tx, tenantId, expense));
    if (!from) throw new Rejected('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
    const amount = inPounds(expense.amount, expense);
    await this.ledger.book(work, {
      tenantId, date: expense.expense_date, description: `مصروف - ${expense.expense_number ?? ''}`, narration: 'قيد تلقائي من المصروف', reference: ['expense', expense.id], type: 'AutoExpense', source: expense,
    }, [
      debit(cost.id, expense.description, amount, { analysis: expense.analysis_id }), credit(from, `${supplier !== null ? 'مستحق للمورد: ' : 'دفع مصروف: '}${expense.description}`, amount, { supplier }),
    ], await this.centerOf(tx, expense));
  }
  private centerOf = async (tx: Tx, expense: expenses) => expense.cost_center_id ?? this.ledger.centerOfProject(tx, expense.project_id);
  private async paySupplier(work: Work, expense: expenses) {
    const { tx } = work;
    const { tenant_id: tenantId, supplier_id: supplier } = expense;
    const amount = inPounds(expense.amount, expense);
    if ((await this.ledger.dueTo(tx, supplier!)) + 0.005 < amount) throw new Rejected('المستحق للمورد أقل من قيمة المصروف؛ راجع دفعات الموردين حتى لا يُسدد مرتين');
    const description = `سداد مصروف ${expense.expense_number}`;
    await this.ledger.book(work, { tenantId, date: expense.paid_at ?? expense.expense_date, description, narration: 'قيد تلقائي من سداد المصروف', reference: ['expense_payment', expense.id], type: 'AutoExpense', source: expense }, [
      debit((await this.payable(tx, tenantId)).id, description, amount, { supplier }), credit(await this.ledger.payFrom(tx, tenantId, expense.payment_method, expense.bank_account_id, expense), description, amount),
    ], await this.centerOf(tx, expense));
  }

  // Cash transfers

  /** An empty side is the main cash. */
  async moneyAccount(tx: Tx, tenantId: bigint | null, id: bigint | null): Promise<bigint> {
    if (id === null) return this.ledger.payFrom(tx, tenantId, 'cash', null, {});
    const found = (await this.ledger.linked(tx, tenantId, null)).find((row) => row.id === id);
    if (!found) throw new Rejected('الحساب البنكي أو الخزينة غير نشط أو غير مربوط بدليل الحسابات');
    return found.account_id;
  }
  async transfer(work: Work, row: cash_transfers) {
    const { tx } = work;
    const [from, to] = [await this.moneyAccount(tx, row.tenant_id, row.from_bank_account_id), await this.moneyAccount(tx, row.tenant_id, row.to_bank_account_id)];
    if (from === to) throw new Rejected('اختر حسابين مختلفين للتحويل');
    const banks = new Map((await tx.bank_accounts.findMany({ where: { id: { in: [row.from_bank_account_id, row.to_bank_account_id].filter((id) => id !== null) } } })).map((bank) => [bank.id, bank]));
    const [source, target] = [banks.get(row.from_bank_account_id!), banks.get(row.to_bank_account_id!)];
    if ((source?.currency ?? 'EGP') !== (target?.currency ?? 'EGP')) throw new Rejected('التحويل بين حسابين بعملتين مختلفتين غير مدعوم؛ سجّله بقيد يومية');
    const names = new Map((await tx.chart_of_accounts.findMany({ where: { id: { in: [from, to] } }, select: { id: true, account_name: true } })).map((account) => [account.id, account.account_name]));
    const description = `${transferType(source?.kind, target?.kind)} من ${names.get(from)} إلى ${names.get(to)}`;
    await this.ledger.book(work, { tenantId: row.tenant_id ?? currentUser().tenantId, date: row.transfer_date, description, narration: 'قيد تلقائي', reference: ['cash_transfer', row.id] }, [debit(to, description, Number(row.amount)), credit(from, description, Number(row.amount))],
      (await this.ledger.centerOfProject(tx, row.project_id)) ?? row.cost_center_id);
  }
  /** Taking a transfer back takes the money from whoever received it. */
  async undoTransfer(work: Work, row: cash_transfers) {
    const { tx } = work;
    for (const entry of await this.ledger.live(tx, ['cash_transfer', row.id])) {
      const line = await tx.journal_entry_lines.findFirst({ where: { journal_entry_id: entry.id, debit_amount: { gt: 0 } }, orderBy: { id: 'asc' }, include: { chart_of_accounts: true } });
      if (line) await this.ledger.ensureCash(tx, line.chart_of_accounts, Number(line.debit_amount), row.transfer_date);
    }
    await this.ledger.reverseLive(work, ['cash_transfer', row.id]);
  }
}
/** The main cash and a treasury are both cash. */
export function transferType(from: string | undefined, to: string | undefined): string {
  const [out, into] = [from, to].map((kind) => kind !== undefined && kind !== 'cash');
  return into && !out ? 'إيداع' : out && !into ? 'سحب' : 'تحويل';
}
