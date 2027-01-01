import { Injectable } from '@nestjs/common';
import { Prisma, progress_claims } from '@prisma/client';
import { currentUser } from '../../common/context';
import { float, round, sum } from '../../common/numbers';
import { all, Sql } from '../clients/client-scope';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { wrong } from './bank-papers.service';
import { LedgerService } from './ledger.service';
import { FinanceLists } from './lists';
import { PapersService } from './papers.service';
import { StockPostings } from './stock-postings.service';
import { SupplierPapers } from './supplier-papers.service';
import { inTurn } from '../../prisma/queue';

const { sql } = Prisma;
export interface ClaimItem { description: string; unit: string | null; contract_quantity: number; previous_quantity: number; quantity: number; unit_price: number; amount: number }
export type ClaimData = Partial<Record<keyof progress_claims, unknown>>;
export const itemsOf = (claim: Pick<progress_claims, 'items'>) => Object.values(claim.items as object) as ClaimItem[];
/** Later than any due date. */
export const everything = (today: string) => `${Number(today.slice(0, 4)) + 50}${today.slice(4)}`;

/** Progress claims of clients and of subcontractors, with their invoices and entries: App\Models\Finance\ProgressClaim and the same part of FinanceDocumentService. */
@Injectable()
export class ClaimsService {
  constructor(private readonly ledger: LedgerService, private readonly papers: PapersService, private readonly suppliers: SupplierPapers, private readonly stock: StockPostings, private readonly records: ClientRecords, private readonly lists: FinanceLists) {}

  /** Claims of the same party on the same project, but not cancelled ones. */
  series = (direction: string, project: bigint | null, supplier: bigint | null, more: Sql = sql`true`): Sql => all(this.lists.scope.rows('progress_claims', 't'), sql`t.direction = ${direction}`, sql`t.project_id = ${project}`, sql`t.status <> 'cancelled'`, direction === 'subcontractor' ? sql`t.supplier_id = ${supplier}` : sql`true`, more);
  private exists = async (tx: Tx, where: Sql) => (await tx.$queryRaw<unknown[]>`select 1 from progress_claims t where ${where} limit 1`).length > 0;
  private seriesOf = (claim: progress_claims, more: Sql) => this.series(claim.direction, claim.project_id, claim.supplier_id, more);
  isWaiting = (tx: Tx, direction: string, project: bigint, supplier: bigint | null) => this.exists(tx, this.series(direction, project, supplier, sql`t.status in ('draft', 'submitted')`));
  latest = async (tx: Tx, where: Sql) => (await tx.$queryRaw<progress_claims[]>`select t.* from progress_claims t where ${where} order by t.id desc limit 1`)[0] ?? null;
  advance = (work: Pick<Work, 'tx'>, direction: string, party: bigint | null) => {
    const { scope } = this.lists;
    return this.suppliers.advances(work, direction, party, { payments: scope.rows('payments', 't'), supplier_payments: scope.rows('supplier_payments', 't'), progress_claims: scope.rows('progress_claims', 't') });
  };

  /** The sums are counted here alone, and never taken from the form. */
  private counted(row: ClaimData): ClaimData {
    const items = (Object.values(row.items as object) as Partial<ClaimItem>[]).map((item) => ({
      description: item.description!, unit: item.unit ?? null, contract_quantity: float(item.contract_quantity), previous_quantity: float(item.previous_quantity), quantity: float(item.quantity), unit_price: float(item.unit_price), amount: round(float(item.quantity) * float(item.unit_price)),
    }));
    const gross = round(sum(items.map((item) => item.amount)));
    const part = (name: string) => round((gross * Number(row[`${name}_percent` as keyof ClaimData])) / 100);
    const [retention, tax, withholding] = [part('retention'), part('tax'), part('withholding')];
    const net = round(gross + tax - retention - withholding - Number(row.advance_deduction) - Number(row.other_deductions));
    if (row.direction === 'subcontractor' && net < 0) throw wrong('error', 'صافي مستخلص المقاول سالب: الخصومات أكبر من قيمة الأعمال');
    return { ...row, items, gross, retention_amount: retention, tax_amount: tax, withholding_amount: withholding, net };
  }
  async add({ tx }: Work, given: ClaimData): Promise<progress_claims> {
    const prefix = `${given.direction === 'client' ? 'MC-' : 'SC-'}${this.records.now().getUTCFullYear()}-`;
    // One series for the whole database. A deleted claim keeps its number.
    await inTurn(tx, 'progress_claims');
    const [last] = await tx.$queryRaw<{ number: string }[]>`select number from progress_claims where starts_with(number, ${prefix}) order by id desc limit 1 for update`;
    const number = prefix + String((parseInt(last?.number.slice(prefix.length) ?? '', 10) || 0) + 1).padStart(4, '0');
    return tx.progress_claims.create({ data: this.papers.stamped({ ...this.counted(given), number, status: 'draft' }) as unknown as Prisma.progress_claimsUncheckedCreateInput });
  }
  async change({ tx }: Work, claim: progress_claims, given: ClaimData): Promise<void> {
    const { items, ...rest } = this.counted({ ...claim, ...given });
    const { id: _id, created_at: _at, ...data } = rest;
    await tx.progress_claims.update({ where: { id: claim.id }, data: { ...data, items: items as Prisma.InputJsonValue, updated_at: this.records.now() } as Prisma.progress_claimsUncheckedUpdateInput });
  }
  private async lock({ tx }: Work, id: bigint): Promise<progress_claims> {
    await tx.$queryRaw`select id from progress_claims where id = ${id} for update`;
    return tx.progress_claims.findUniqueOrThrow({ where: { id } });
  }

  async approve(work: Work, { id }: progress_claims) {
    const { tx } = work;
    const claim = await this.lock(work, id);
    if (claim.status !== 'submitted') throw wrong('error', 'لا يُعتمد إلا مستخلص مقدم للاعتماد');
    if (await this.exists(tx, this.seriesOf(claim, sql`t.id < ${id} and t.status <> 'approved'`))) throw wrong('error', 'اعتمد المستخلص الأقدم في نفس المشروع أولاً');
    if (Number(claim.net) < 0) throw wrong('error', 'الخصومات أكبر من قيمة المستخلص');
    const client = claim.direction === 'client';
    const party = client ? claim.client_id : claim.supplier_id;
    // Two claims of one party never take back the same advance.
    if (party !== null) await tx.$queryRaw`select id from ${Prisma.raw(client ? 'clients' : 'suppliers')} where id = ${party} for update`;
    const available = await this.advance(work, claim.direction, party);
    if (Number(claim.advance_deduction) > available + 0.005) throw wrong('error', `خصم الدفعة المقدمة أكبر من المتاح (${available}). سجّل الدفعة المقدمة أولاً وعلّمها «دفعة مقدمة»`);
    const now = this.records.now();
    await tx.progress_claims.update({ where: { id }, data: { status: 'approved', approved_by: currentUser().id, approved_at: now, updated_at: now } });
    await (client ? this.postClient(work, claim) : this.postSubcontractor(work, claim));
  }
  private system = async (work: Work, key: Parameters<LedgerService['systemAccount']>[1]) => (await this.ledger.systemAccount(work, key)).id;
  private about = (claim: progress_claims, label: string, type = 'progress_claim', date = claim.claim_date) => ({ tenantId: claim.tenant_id, date, label, reference: [type, claim.id] as [string, bigint], source: claim });
  private income = async ({ tx }: Work, claim: progress_claims) => (await this.ledger.needAccount(tx, claim.tenant_id, 'revenue', '4100', 'الإيرادات')).id;
  /** What is left to pay is an ordinary invoice. This entry brings the income up to all the work done. */
  private async postClient(work: Work, claim: progress_claims) {
    const [retention, withholding, advance, tax] = [claim.retention_amount, claim.withholding_amount, claim.advance_deduction, claim.tax_amount].map(Number) as [number, number, number, number];
    const income = await this.income(work, claim);
    await this.bill(work, claim, Number(claim.net), claim.claim_date, claim.due_date, `مستخلص ${claim.number}`, tax);
    const lines: [bigint, number][] = [];
    if (retention) lines.push([await this.system(work, 'client_retention'), retention]);
    if (withholding) lines.push([await this.system(work, 'withholding_asset'), withholding]);
    if (advance) lines.push([await this.system(work, 'client_advances'), advance]);
    if (tax) lines.push([await this.system(work, 'vat_output'), -tax]);
    await this.ledger.entry(work, this.about(claim, `استقطاعات وضريبة مستخلص ${claim.number}`), [...lines, [income, tax - retention - withholding - advance]], await this.ledger.centerOfProject(work.tx, claim.project_id));
  }
  /** An advance is on the subcontractor's account since the day it was paid, so it is not taken off again here. */
  private async postSubcontractor(work: Work, claim: progress_claims) {
    const [retention, withholding, tax] = [claim.retention_amount, claim.withholding_amount, claim.tax_amount].map(Number) as [number, number, number];
    const { supplier_id: supplier } = claim;
    const { id: payable } = await this.stock.payable(work, claim.tenant_id);
    const lines: [bigint, number, (bigint | null)?][] = [[await this.system(work, 'subcontractor_cost'), Number(claim.gross) - Number(claim.other_deductions)]];
    if (tax) lines.push([await this.system(work, 'vat_input'), tax]);
    if (retention) lines.push([await this.system(work, 'subcontractor_retention'), -retention, supplier]);
    if (withholding) lines.push([await this.system(work, 'withholding_payable'), -withholding]);
    await this.ledger.entry(work, this.about(claim, `مستخلص مقاول ${claim.number}`), [...lines, [payable, -(Number(claim.net) + Number(claim.advance_deduction)), supplier]], await this.ledger.centerOfProject(work.tx, claim.project_id));
  }
  private async bill(work: Work, claim: progress_claims, amount: number, date: Date, due: Date | null, label: string, tax = 0) {
    if (amount < 0.01) return;
    const client = await work.tx.clients.findUniqueOrThrow({ where: { id: claim.client_id! }, select: { name: true, email: true, phone: true } });
    const period = await this.ledger.periodForPosting(work, date);
    const vat = Math.min(tax, amount);
    await this.papers.saveInvoice(work, null, {
      tenant_id: claim.tenant_id, progress_claim_id: claim.id, client_id: claim.client_id, client_name: client.name, client_email: client.email, client_phone: client.phone, contract_id: claim.contract_id, project_id: claim.project_id, items: [{ description: label, quantity: 1, rate: amount, amount }],
      ...Object.fromEntries(Object.entries({ subtotal: round(amount - vat), tax_rate: 0, tax_amount: vat, total: amount }).map(([key, value]) => [key, new Prisma.Decimal(value)])), currency: 'EGP', status: 'sent', invoice_date: date, due_date: due ?? date, description: label, sent_at: this.records.now(), fiscal_period_id: period?.id ?? null,
    });
  }
  /** Retention that is released is due from the client, or to the subcontractor. */
  async release(work: Work, { id }: progress_claims, amount: number, day: Date) {
    const { tx } = work;
    const claim = await this.lock(work, id);
    const { tenant_id: tenantId, supplier_id: supplier } = claim;
    if (claim.status !== 'approved' || amount > round(Number(claim.retention_amount) - Number(claim.retention_released))) throw wrong('error', 'المبلغ أكبر من المحتجز المتبقي في المستخلص');
    await tx.progress_claims.update({ where: { id }, data: { retention_released: round(Number(claim.retention_released) + amount), updated_at: this.records.now() } });
    const label = `إفراج عن محتجز مستخلص ${claim.number}`;
    const lines: [bigint, number, (bigint | null)?][] = [];
    if (claim.direction === 'client') {
      await this.bill(work, claim, amount, day, day, label);
      lines.push([await this.income(work, claim), amount], [await this.system(work, 'client_retention'), -amount]);
    } else lines.push([await this.system(work, 'subcontractor_retention'), amount, supplier], [(await this.stock.payable(work, tenantId)).id, -amount, supplier]);
    await this.ledger.entry(work, this.about(claim, label, 'progress_claim_retention', day), lines, await this.ledger.centerOfProject(tx, claim.project_id));
  }
  async cancel(work: Work, { id }: progress_claims) {
    const { tx } = work;
    const claim = await this.lock(work, id);
    if (claim.status !== 'approved') throw wrong('error', 'المستخلص غير معتمد');
    if (await this.exists(tx, this.seriesOf(claim, sql`t.id > ${id}`))) throw wrong('error', 'ألغِ المستخلص الأحدث في نفس المشروع أولاً');
    const bills = await tx.invoices.findMany({ where: { progress_claim_id: id, deleted_at: null }, orderBy: { id: 'asc' } });
    const of = { invoice_id: { in: bills.map((bill) => bill.id) }, deleted_at: null };
    if (await tx.payments.count({ where: { ...of, status: 'completed' } })) throw wrong('error', 'لا يمكن إلغاء مستخلص عليه تحصيل؛ غيّر حالة التحصيل إلى «ملغى» أولاً');
    if (await tx.credit_notes.count({ where: { ...of, status: { not: 'rejected' } } })) throw wrong('error', 'لا يمكن إلغاء مستخلص على فاتورته إشعار ائتمان');
    if (claim.direction === 'subcontractor' && ((await this.openOf(tx)).get(id) ?? 0) < Number(claim.net) + Number(claim.retention_released) - 0.005) throw wrong('error', 'لا يمكن إلغاء مستخلص مقاول مسدد كلياً أو جزئياً؛ احذف دفعاته أولاً');
    await tx.progress_claims.update({ where: { id }, data: { status: 'cancelled', retention_released: 0, updated_at: this.records.now() } });
    for (const bill of bills) await this.papers.removeInvoice(work, bill);
    await this.ledger.reverseLive(work, ['progress_claim', id]);
    await this.ledger.reverseLive(work, ['progress_claim_retention', id]);
  }
  /** What is still owed on each subcontractor's claim. */
  async openOf(tx: Tx): Promise<Map<bigint, number>> {
    const reports = this.lists.money(await this.lists.books(null));
    const open = new Map<bigint, number>();
    for (const row of (await reports.payable(everything(this.lists.today()), tx)).invoices) if (['progress_claim', 'progress_claim_retention'].includes(row.reference_type ?? '')) open.set(row.reference_id!, (open.get(row.reference_id!) ?? 0) + row.remaining);
    return open;
  }
}
