import { Injectable } from '@nestjs/common';
import { client_material_returns, stock_counts, stock_movements, supplier_payments, supply_orders } from '@prisma/client';
import { web } from '../../common/context';
import { round } from '../../common/numbers';
import type { Work } from '../clients/records.service';
import { COUNT, Item, SUPPLY_ORDER } from '../inventory/stock.service';
import { EntryData, LedgerService, Rejected } from './ledger.service';

const ISSUE = 'stock_issue';
const ISSUE_RETURN = 'stock_issue_return';
const RECEIPT = 'stock_receipt';
const ADJUSTMENT = 'stock_adjustment';
const PAYMENT = 'supplier_payment';
const FROM_MOVEMENT = 'قيد تلقائي من حركة مخزون';
const worth = (item: Item, quantity: number) => round(Math.abs(quantity) * Number(item.purchase_price ?? 0));

/** Journal entries of stock and suppliers: App\Services\Finance\InventoryPostingService. Each runs inside the transaction of what it books. */
@Injectable()
export class StockPostings {
  constructor(private readonly ledger: LedgerService) {}

  private inventory = (work: Work, tenantId: bigint | null) => this.ledger.needAccount(work.tx, tenantId, 'assets', '1400', 'المخزون');
  payable = (work: Work, tenantId: bigint | null) => this.ledger.needAccount(work.tx, tenantId, 'liabilities', '2100', 'الموردين / الذمم الدائنة');

  /** Stock went out and nothing was charged, because the item has no price. */
  private warnNoCost({ name }: Item) {
    web().session.flash('warning', `تم الخصم بدون تكلفة: الصنف «${name}» ليس له سعر شراء، فلم يُسجل قيد ولم تُحمَّل تكلفة على المشروع. سجّل سعر الصنف.`);
  }

  /** Stock received by hand from a supplier. */
  async receipt(work: Work, movement: stock_movements, item: Item, supplier: bigint, unitPrice: number) {
    const amount = round(movement.quantity * unitPrice);
    if (amount <= 0) return;
    const { tenant_id: tenantId } = movement;
    const description = `استلام مخزون ${item.name}`;
    await this.ledger.book(work, { tenantId, description, narration: 'قيد تلقائي من استلام مخزون يدوي', reference: [RECEIPT, movement.id] }, [
      { account: (await this.inventory(work, tenantId)).id, description, debit: amount, credit: 0 },
      { account: (await this.payable(work, tenantId)).id, description, debit: 0, credit: amount, supplier },
    ]);
  }

  /** A supply order arrived. */
  async supplied(work: Work, { id, number, tenant_id: tenantId, supplier_id: supplier, project_id, client_id }: supply_orders, amount: number) {
    const reference: [string, bigint] = [SUPPLY_ORDER, id];
    if (amount <= 0 || (await this.ledger.live(work.tx, reference)).length) return;
    const [stock, payable] = [await this.inventory(work, tenantId), await this.payable(work, tenantId)];
    await this.ledger.book(work, { tenantId, description: `استلام أمر التوريد ${number}`, narration: 'قيد تلقائي من استلام أمر توريد', reference, source: { project_id, client_id } }, [
      { account: stock.id, description: `مخزون - ${number}`, debit: amount, credit: 0 }, { account: payable.id, description: `مورد - ${number}`, debit: 0, credit: amount, supplier },
    ]);
  }

  /** What was found or lost, against the account of stock differences. */
  async adjustment(work: Work, movement: stock_movements, item: Item) {
    const { quantity, tenant_id: tenantId } = movement;
    const amount = worth(item, quantity);
    if (amount <= 0) { if (quantity < 0) this.warnNoCost(item); return; }
    await this.ledger.guarded(work, tenantId, async () => this.difference(
      work, { tenantId, description: `تسوية مخزون ${item.name}`, narration: FROM_MOVEMENT, reference: [ADJUSTMENT, movement.id] }, quantity, amount,
      // Damage a client is responsible for carries the project, and joins its cost.
      (await this.ledger.centerOfProject(work.tx, movement.project_id)) ?? movement.cost_center_id,
    ));
  }
  async counted(work: Work, count: stock_counts, item: Item, difference: number) {
    const amount = worth(item, difference);
    if (amount > 0) await this.difference(work, { tenantId: count.tenant_id, description: `فرق جرد #${count.id} - ${item.name}`, narration: 'قيد تلقائي من اعتماد الجرد', reference: [COUNT, count.id], source: { created_by: count.created_by } }, difference, amount, null);
  }
  private async difference(work: Work, data: EntryData, quantity: number, amount: number, center: bigint | null) {
    // A count opens the stock account too when the books lack it; a movement asks for it.
    const stock = data.reference[0] === COUNT ? await this.ledger.accountOrCreate(work, data.tenantId, 'assets', '1400', 'المخزون') : await this.inventory(work, data.tenantId);
    const variance = await this.ledger.accountOrCreate(work, data.tenantId, 'expenses', '5600', 'فروقات الجرد');
    const [debit, credit] = quantity > 0 ? [stock, variance] : [variance, stock];
    await this.ledger.book(work, data, [{ account: debit.id, description: data.description, debit: amount, credit: 0, center }, { account: credit.id, description: data.description, debit: 0, credit: amount }]);
  }

  /** Stock issued to a client is a cost of their project. */
  issue = (work: Work, movement: stock_movements, item: Item) => this.cost(work, [ISSUE, movement.id], movement.tenant_id, item, movement.quantity, movement.client_id, `صرف مخزون ${item.name}`, movement.project_id, movement.cost_center_id);
  /** Material that came back takes its cost off again, from where the last issue had put it. One for a project says nothing of a return that has none. */
  async issueReturn(work: Work, row: client_material_returns, item: Item, quantity: number, projectId: bigint | null) {
    const last = await work.tx.$queryRaw<{ cost_center_id: bigint | null }[]>`select m.cost_center_id from stock_movements m join inventory_items i on i.id = m.item_id
      where m.tenant_id is not distinct from ${row.tenant_id} and m.type = 'out' and m.client_id = ${row.client_id} and m.project_id is null and i.deleted_at is null and i.name = ${item.name} and i.category is not distinct from ${item.category} and i.unit is not distinct from ${item.unit}
      and not exists (select 1 from stock_movements r where r.reference_type = 'stock_movement' and r.reference_id = m.id) order by m.id desc limit 1`;
    await this.cost(work, [ISSUE_RETURN, row.id], row.tenant_id, item, quantity, row.client_id, `مرتجع خامة ${item.name}`, projectId ?? row.project_id, last[0]?.cost_center_id ?? null);
  }
  private async cost(work: Work, reference: [string, bigint], tenantId: bigint | null, item: Item, quantity: number, clientId: bigint | null, description: string, projectId: bigint | null, chosen: bigint | null) {
    const out = reference[0] === ISSUE;
    const amount = worth(item, quantity);
    if (out && amount <= 0) this.warnNoCost(item);
    if (amount <= 0 || (await this.ledger.live(work.tx, reference)).length) return;
    const cost = await this.ledger.needAccount(work.tx, tenantId, 'expenses', '5400', 'تكلفة مواد المشاريع');
    const stock = await this.inventory(work, tenantId);
    // The project first, then the chosen center, then the client's only project.
    const center = (await this.ledger.centerOfProject(work.tx, projectId)) ?? chosen ?? (await this.ledger.centerOfClient(work.tx, clientId));
    const [debit, credit] = out ? [amount, 0] : [0, amount];
    await this.ledger.book(work, { tenantId, description, narration: FROM_MOVEMENT, reference }, [{ account: cost.id, description, debit, credit, center }, { account: stock.id, description, debit: credit, credit: debit }]);
  }

  /** A reversed movement takes every entry it had with it. */
  async reverseMovement(work: Work, { id, type, client_id: clientId }: stock_movements) {
    if (type === 'out' && clientId !== null) await this.ledger.reverseLive(work, [ISSUE, id]);
    if (type === 'in') await this.ledger.reverseLive(work, [RECEIPT, id]);
    await this.ledger.reverseLive(work, [ADJUSTMENT, id]);
  }
  reverseIssueReturn = (work: Work, id: bigint) => this.ledger.reverseLive(work, [ISSUE_RETURN, id]);

  /** A supplier was paid: from the chosen bank or treasury, else from the main cash. */
  async payment(work: Work, payment: supplier_payments) {
    const { tx } = work;
    const amount = Number(payment.amount);
    if (amount <= 0) return;
    const { tenant_id: tenantId } = payment;
    const bank = payment.bank_account_id === null ? null : await tx.bank_accounts.findFirst({ where: { id: payment.bank_account_id, deleted_at: null } });
    const cash = (payment.payment_method !== 'cash' || bank?.kind === 'cash' ? bank?.account_id : null) ?? (await this.ledger.cashAccount(tx, tenantId))?.id;
    if (!cash) throw new Rejected('يجب إعداد حساب نقدي/بنكي في دليل الحسابات');
    const { name } = await tx.suppliers.findUniqueOrThrow({ where: { id: payment.supplier_id } });
    await this.ledger.book(work, { tenantId, date: payment.payment_date, description: `دفعة مورد - ${name}`, narration: 'قيد تلقائي من دفعة مورد', reference: [PAYMENT, payment.id], source: payment, createdBy: payment.created_by ?? undefined }, [
      { account: (await this.payable(work, tenantId)).id, description: `سداد مورد - ${name}`, debit: amount, credit: 0, supplier: payment.supplier_id },
      { account: cash, description: `دفعة مورد - ${name}`, debit: 0, credit: amount },
    ], payment.cost_center_id ?? (await this.ledger.centerOfProject(tx, payment.project_id)));
  }
  reversePayment = (work: Work, id: bigint) => this.ledger.reverseLive(work, [PAYMENT, id]);
}
