import { Injectable } from '@nestjs/common';
import { bank_instrument_movements, bank_instruments, cheques, Prisma } from '@prisma/client';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { round, sum } from '../../common/numbers';
import { ClientRecords, Work } from '../clients/records.service';
import { LedgerService } from './ledger.service';
import { PaperPostings } from './paper-postings.service';
import { PapersService } from './papers.service';
import { StockPostings } from './stock-postings.service';
import { SupplierPapers } from './supplier-papers.service';
import { VoucherService } from './voucher.service';

export const DIRECTIONS: Record<string, string> = { incoming: 'وارد', outgoing: 'صادر' };
export const CHEQUE_STATES: Record<string, string> = { in_hand: 'في الخزينة', deposited: 'تحت التحصيل', collected: 'محصّل', issued: 'صادر لم يُصرف', cleared: 'مصروف', bounced: 'مرتد', cancelled: 'ملغى' };
/** Where a cheque may go from each state. */
export const NEXT: Record<string, string[]> = { in_hand: ['deposited', 'collected', 'cancelled'], deposited: ['collected', 'bounced', 'in_hand'], collected: ['bounced'], issued: ['cleared', 'bounced', 'cancelled'], cleared: ['bounced'], bounced: [], cancelled: [] };

interface Kind { title: string; types: Record<string, string>; statuses: Record<string, string>; movements: Record<string, string> }
export const KINDS: Record<string, Kind> = {
  facility: {
    title: 'التسهيلات البنكية', types: { overdraft: 'حساب جاري مدين', loan: 'قرض', revolving: 'تسهيل متجدد', discount: 'خصم أوراق تجارية', other: 'أخرى' }, statuses: { active: 'ساري', closed: 'مغلق' },
    movements: { drawdown: 'سحب', repayment: 'قسط / سداد', fee: 'عمولة / فائدة / مصروف', amendment: 'تعديل أو تجديد' },
  },
  guarantee: {
    title: 'خطابات الضمان', types: { bid: 'ابتدائي', performance: 'نهائي (حسن تنفيذ)', advance: 'دفعة مقدمة', maintenance: 'صيانة', other: 'أخرى' }, statuses: { active: 'ساري', released: 'مسترد', called: 'مُسيَّل', cancelled: 'ملغى' },
    movements: { cover_hold: 'حجز غطاء', cover_release: 'تحرير غطاء', payment: 'تسييل لصالح المستفيد', forfeit: 'مصادرة الغطاء', fee: 'عمولة / مصروف', amendment: 'تعديل أو تجديد' },
  },
  lc: {
    title: 'الاعتمادات المستندية', types: { local: 'داخلي', foreign: 'خارجي' }, statuses: { requested: 'طلب فتح', opened: 'مفتوح', documents: 'مستندات واردة', settled: 'مسوّى', cancelled: 'ملغى' },
    movements: { cover_hold: 'حجز غطاء', cover_release: 'تحرير غطاء', payment: 'سداد للمستفيد', fee: 'عمولة / مصروف', amendment: 'تعديل' },
  },
};
/** Not entered while something is still used or held. */
export const FINAL = ['closed', 'released', 'called', 'settled', 'cancelled'];
export const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });
type Movements = Pick<bank_instrument_movements, 'type' | 'amount' | 'posted_on'>[];
/** In the paper's own currency. */
export function positionOf({ kind, amount }: Pick<bank_instruments, 'kind' | 'amount'>, movements: Movements) {
  const of = (type: string) => sum(movements.filter((row) => row.posted_on !== null && row.type === type).map((row) => row.amount));
  const used = round(kind === 'facility' ? of('drawdown') - of('repayment') : of('payment') + of('forfeit'));
  return { used, available: round(Number(amount) - used), cover: round(of('cover_hold') - of('cover_release') - of('forfeit')), fees: round(of('fee')) };
}
/** The same day some months later, or the last day of a shorter month. */
export function monthsLater(day: Date, months: number): Date {
  const [year, month] = [day.getUTCFullYear(), day.getUTCMonth() + months];
  return new Date(Date.UTC(year, month, Math.min(day.getUTCDate(), new Date(Date.UTC(year, month + 1, 0)).getUTCDate())));
}

/** Cheques, facilities, letters of guarantee and of credit, with their entries: the same parts of FinanceDocumentService. */
@Injectable()
export class BankPapers {
  constructor(
    private readonly ledger: LedgerService, private readonly postings: PaperPostings, private readonly papers: PapersService, private readonly suppliers: SupplierPapers, private readonly stock: StockPostings, private readonly records: ClientRecords, private readonly vouchers: VoucherService,
  ) {}

  /** Collecting or clearing a cheque makes the client's or supplier's payment; a bounce takes that payment back. */
  async moveCheque(work: Work, { id }: cheques, status: string, day: Date | null, bankId: bigint | null) {
    const { tx } = work;
    await tx.$queryRaw`select id from cheques where id = ${id} for update`;
    const before = await tx.cheques.findUniqueOrThrow({ where: { id } });
    if (!NEXT[before.status]!.includes(status)) throw wrong('error', `لا يمكن نقل الشيك من «${CHEQUE_STATES[before.status]}» إلى «${CHEQUE_STATES[status]}»`);
    const bank = bankId ?? before.bank_account_id;
    const settles = ['collected', 'cleared'].includes(status);
    if ((settles || status === 'deposited') && !bank) throw wrong('error', 'اختر الحساب البنكي');
    const now = this.records.now();
    const changes = { status, bank_account_id: bank, updated_at: now };
    if (settles) {
      const settled = day ?? new Date(dayText(now));
      await tx.cheques.update({ where: { id }, data: { ...changes, settled_at: settled, ...(await this.settle(work, { ...before, bank_account_id: bank }, settled)) } });
      return this.vouchers.issue(work, 'cheque', id);
    }
    await tx.cheques.update({ where: { id }, data: { ...changes, ...(before.settled_at && { payment_id: null, supplier_payment_id: null, settled_at: null }) } });
    if (!before.settled_at) return;
    const payment = before.payment_id && (await tx.payments.findFirst({ where: { id: before.payment_id, deleted_at: null } }));
    if (payment) await this.papers.removePayment(work, payment);
    const paid = before.supplier_payment_id && (await tx.supplier_payments.findUnique({ where: { id: before.supplier_payment_id } }));
    if (paid) await this.suppliers.removePayment(work, paid);
    await this.ledger.reverseLive(work, ['cheque', id]);
  }
  private async settle(work: Work, cheque: cheques, settled: Date): Promise<Partial<cheques>> {
    const { tx } = work;
    const { tenant_id: tenantId, amount } = cheque;
    const bank = await this.postings.moneyAccount(tx, tenantId, cheque.bank_account_id);
    const center = (await this.ledger.centerOfProject(tx, cheque.project_id)) ?? cheque.cost_center_id;
    const common = { tenant_id: tenantId, amount, payment_date: settled, payment_method: 'cheque', bank_account_id: cheque.bank_account_id, notes: `شيك رقم ${cheque.number}`, cost_center_id: center };
    if (cheque.client_id) {
      const client = await tx.clients.findUniqueOrThrow({ where: { id: cheque.client_id }, select: { name: true } });
      const invoice = cheque.invoice_id && (await tx.invoices.findFirst({ where: { id: cheque.invoice_id, deleted_at: null }, select: { invoice_number: true } }));
      const period = await this.ledger.periodForPosting(work, settled);
      // Without an invoice it is the client's money held ahead, not income.
      const payment = await this.papers.savePayment(work, null, {
        ...common, is_advance: !cheque.invoice_id, client_id: cheque.client_id, client_name: client.name, invoice_id: cheque.invoice_id, invoice_number: (invoice || null)?.invoice_number ?? null, currency: 'EGP', status: 'completed', processed_at: this.records.now(), reference_number: cheque.number,
        fiscal_period_id: period?.id ?? null,
      });
      return { payment_id: payment.id };
    }
    if (cheque.supplier_id) return { supplier_payment_id: (await this.suppliers.addPayment(work, { ...common, supplier_id: cheque.supplier_id, project_id: cheque.project_id })).id };
    const value = (cheque.direction === 'incoming' ? 1 : -1) * Number(amount);
    await this.ledger.entry(work, { tenantId, date: settled, label: `شيك ${DIRECTIONS[cheque.direction]} رقم ${cheque.number} - ${cheque.party_name ?? ''}`, reference: ['cheque', cheque.id], source: cheque }, [[bank, value], [cheque.account_id!, -value]], center);
    return {};
  }

  // Facilities, letters of guarantee and of credit

  movementsOf = ({ tx }: Pick<Work, 'tx'>, id: bigint) => tx.bank_instrument_movements.findMany({ where: { bank_instrument_id: id } });
  addMovement = ({ tx }: Work, given: Partial<Record<keyof bank_instrument_movements, unknown>>) => tx.bank_instrument_movements.create({ data: this.papers.stamped(this.papers.rounded(given)) as Prisma.bank_instrument_movementsUncheckedCreateInput });
  /** Locked, so that two movements at once never use more than there is. */
  async lock({ tx }: Work, id: bigint): Promise<bank_instruments> {
    await tx.$queryRaw`select id from bank_instruments where id = ${id} for update`;
    return tx.bank_instruments.findUniqueOrThrow({ where: { id } });
  }
  /** Posts a new movement, or one that was planned before. */
  async postMovement(work: Work, planned: bank_instrument_movements | null, given: Partial<Record<keyof bank_instrument_movements, unknown>>, day: Date) {
    const { tx } = work;
    const next = { ...planned, ...given } as bank_instrument_movements;
    const paper = await this.lock(work, next.bank_instrument_id);
    if (planned && (await tx.bank_instrument_movements.findUnique({ where: { id: planned.id } }))?.posted_on) throw wrong('error', 'الحركة مسجلة بالفعل');
    if (FINAL.includes(paper.status)) throw wrong('error', 'المستند مغلق: لا تُرحّل عليه حركات');
    const { type } = next;
    const position = positionOf(paper, await this.movementsOf(work, paper.id));
    const [most, message] = ({
      drawdown: [position.available, 'المبلغ أكبر من المتاح'], payment: [position.available, 'المبلغ أكبر من المتاح'], repayment: [position.used, 'المبلغ أكبر من المستخدم من التسهيل'], cover_hold: [round(Number(paper.amount) - position.cover), 'الغطاء أكبر من قيمة المستند'],
      cover_release: [position.cover, 'المبلغ أكبر من الغطاء المحجوز'], forfeit: [position.cover, 'المبلغ أكبر من الغطاء المحجوز'],
    } as Record<string, [number, string]>)[type] ?? [Infinity, ''];
    if (Number(next.amount) > most) throw wrong('error', `${message} (${most})`);
    // Forfeited cover was held before, so it does not pass through the bank.
    const forfeit = type === 'forfeit';
    const facts = { posted_on: day, tenant_id: paper.tenant_id, bank_account_id: forfeit ? null : next.bank_account_id ?? paper.bank_account_id };
    const row = planned ? await tx.bank_instrument_movements.update({ where: { id: planned.id }, data: { ...facts, updated_at: this.records.now() } }) : await this.addMovement(work, { ...given, ...facts });
    const { tenant_id: tenantId, project_id: project } = paper;
    const value = round(Number(row.amount) * Number(row.exchange_rate));
    const about = { tenantId, date: day, label: `${KINDS[paper.kind]!.movements[type]} - ${paper.number}`, reference: ['bank_instrument', row.id] as [string, bigint] };
    const center = await this.ledger.centerOfProject(tx, project);
    const system = async (key: Parameters<LedgerService['systemAccount']>[1]) => (await this.ledger.systemAccount(work, key)).id;
    if (forfeit) return this.ledger.entry(work, about, [[row.account_id!, value], [await system('guarantee_cover'), -value]], center);
    if (!row.bank_account_id) throw wrong('error', 'اختر الحساب البنكي الذي تمت عليه الحركة');
    const bank = await this.postings.moneyAccount(tx, tenantId, row.bank_account_id);
    const settles = type === 'payment' && paper.kind === 'lc';
    // A guarantee that is called is a loss of its project. A letter of credit pays what the supplier is owed.
    const other = type === 'payment' ? (settles ? (await this.stock.payable(work, tenantId)).id : await system('guarantee_loss')) : await system(({ drawdown: 'bank_loans', repayment: 'bank_loans', fee: 'bank_charges' } as const)[type as 'fee'] ?? 'guarantee_cover');
    const into = ['drawdown', 'cover_release'].includes(type) ? value : -value;
    await this.ledger.entry(work, about, [[bank, into], [other, -into, settles ? paper.supplier_id : null]], center);
    await this.vouchers.issue(work, 'bank_instrument', row.id);
  }
  async removeMovement(work: Work, { id, bank_instrument_id: of }: bank_instrument_movements) {
    const paper = await this.lock(work, of);
    await this.ledger.reverseLive(work, ['bank_instrument', id]);
    await work.tx.bank_instrument_movements.deleteMany({ where: { id } });
    const { used, cover } = positionOf(paper, await this.movementsOf(work, of));
    if (paper.status === 'called' && used <= 0) throw wrong('error', 'الخطاب حالته «مُسيَّل»؛ غيّر حالته قبل حذف حركة التسييل');
    if (cover < 0 || used < 0) throw wrong('error', 'احذف السداد أو تحرير الغطاء المترتب على هذه الحركة أولاً');
  }
}
