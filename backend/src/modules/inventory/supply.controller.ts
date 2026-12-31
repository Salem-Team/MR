import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { Prisma, supply_orders, suppliers } from '@prisma/client';
import type { Response } from 'express';
import { RequireAnyPermission, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, Check, date, every, exists, flag, integer, nullable, oneOf, parseDay, positive, required, sometimes, string, text, validForm } from '../../common/fields';
import { float } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any, at, ClientScope } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { LedgerService } from '../finance/ledger.service';
import { StockPostings } from '../finance/stock-postings.service';
import { asked, contains, DAY, day, DELAYED_AFTER_DAYS, flagged, Lookups, onField, OPEN_ORDERS } from './lookups';
import { StockService, SUPPLY_ORDER } from './stock.service';

const { sql } = Prisma;
const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });
const OPEN = sql`status in ('requested', 'ordered')`;
/** Must be in a list the form offers. */
const listed = (...which: Parameters<typeof exists>): Check => async (value, label) => ((await exists(...which)(value, label)) ? `قيمة ${label} غير مدعومة.` : null);
const SUPPLIER_FIELDS = ['name', 'phone', 'email', 'contact_person', 'category', 'address', 'notes', 'status', 'kind', 'tax_number', 'commercial_register'];
const SUPPLIER_PAPERS = ['supplier_invoices', 'supplier_payments', 'progress_claims', 'expenses', 'cheques', 'bank_instruments', 'journal_entry_lines'] as const;
/** What an order asks for. Orders older than that column take what is missing now. */
export const orderedQuantity = (m: { quantity: Prisma.Decimal; available_qty: Prisma.Decimal; ordered_qty: Prisma.Decimal | null }) => Number(m.ordered_qty ?? (Number(m.quantity) - Number(m.available_qty) || m.quantity));

/** Supply orders, suppliers and what was paid to them. Receiving an order, import and export stay in Laravel. */
@Controller('inventory')
@Screen('signed-in')
export class SupplyController {
  constructor(
    private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly ledger: LedgerService, private readonly lookups: Lookups, private readonly scope: ClientScope,
  ) {}

  private delayedBefore = () => new Date(this.stock.now().getTime() - DELAYED_AFTER_DAYS * DAY);
  private isDelayed = (row: supply_orders, before = this.delayedBefore()) => OPEN_ORDERS.includes(row.status) && row.requested_at < before;

  @Get('supply') @RequireAnyPermission('warehouses.supply_orders.view', 'warehouses.suppliers.view')
  index(@Res() _res: Response) {
    const user = currentUser();
    const [orders, suppliers, edits] = ['supply_orders.view', 'suppliers.view', 'supply_orders.edit'].map((slug) => user.can(`warehouses.${slug}`));
    const none = { data: [], total: 0 };
    return this.web.page('Inventory/Supply/Index', {
      tab: !orders || (suppliers && web().req.query.tab === 'suppliers') ? 'suppliers' : 'orders', orders: () => (orders ? this.orders() : none), suppliers: () => (suppliers ? this.suppliers() : none),
      // Whoever edits orders chooses a supplier, even without seeing the suppliers' list.
      supplierOptions: () => (edits ? this.lookups.list('suppliers', sql`status = 'active'`) : []), orderStats: () => (orders ? this.stats() : null), filters: filtersOf(web().req, ['search', 'status', 's_search', 's_status']),
      projects: () => (edits ? this.stock.projects() : []),
    });
  }

  private async orders() {
    const { req } = web();
    const before = this.delayedBefore();
    const where = [this.lookups.own('supply_orders')];
    const status = asked('status');
    if (status === 'delayed') where.push(sql`${OPEN} and requested_at < ${at(before)}`);
    else if (status === 'in_progress') where.push(sql`${OPEN} and requested_at >= ${at(before)}`);
    else if (status) where.push(sql`status = ${status}`);
    if (asked('search')) {
      const like = `%${asked('search')}%`;
      where.push(any(sql`number ilike ${like}`, sql`exists (select 1 from clients where clients.id = supply_orders.client_id and clients.name ilike ${like} and ${await this.scope.base()})`,
        sql`exists (select 1 from suppliers s where s.id = supply_orders.supplier_id and s.name ilike ${like} and s.deleted_at is null and ${this.lookups.own('s')})`));
    }
    const perPage = perPageOf(req);
    const { rows, total } = await this.lookups.page<supply_orders>('supply_orders', all(...where), sql`id desc`, perPage, 'orders_page');
    const materials = await this.materials(rows);
    const [client, supplier] = await Promise.all([this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('suppliers', rows.map((row) => row.supplier_id))]);
    return paginate(req, rows.map((row) => {
      const own = materials.filter((m) => m.supply_order_id === row.id);
      return {
        id: row.id, number: row.number, status: row.status, notes: row.notes, client: client(row.client_id)?.name ?? null, client_id: row.client_id, project_id: row.project_id, supplier_id: row.supplier_id, supplier: supplier(row.supplier_id)?.name ?? null,
        materials_count: own.length, requested_at: day(row.requested_at), is_delayed: this.isDelayed(row, before), materials: own.map((m) => ({ id: m.id, name: m.name, quantity: orderedQuantity(m), unit: m.unit, availability: m.availability })),
      };
    }), total, perPage, 'orders_page');
  }
  private materials = (rows: { id: bigint }[]) => context().db.client_materials.findMany({ where: { ...this.stock.own(), supply_order_id: { in: rows.map((row) => row.id) } }, orderBy: { id: 'asc' } });

  private async suppliers() {
    const { req } = web();
    const where = [this.lookups.own('suppliers'), sql`suppliers.deleted_at is null`];
    if (asked('s_status')) where.push(sql`status = ${asked('s_status')}`);
    if (asked('s_search')) where.push(contains(asked('s_search'), 'name', 'phone', 'contact_person', 'category'));
    const perPage = perPageOf(req);
    const { rows, total } = await this.lookups.page<suppliers>('suppliers', all(...where), sql`name, id`, perPage, 'suppliers_page');
    const counts = await context().db.supply_orders.groupBy({ by: ['supplier_id'], where: { ...this.stock.own(), supplier_id: { in: rows.map((row) => row.id) } }, _count: true });
    return paginate(req, rows.map((row) => ({ ...row, supply_orders_count: counts.find((found) => found.supplier_id === row.id)?._count ?? 0 })), total, perPage, 'suppliers_page');
  }

  private async stats() {
    const before = at(this.delayedBefore());
    const [row] = await context().db.$queryRaw<Record<'received' | 'in_progress' | 'delayed', bigint>[]>`select count(*) filter (where status = 'received') as received, count(*) filter (where ${OPEN} and requested_at >= ${before}) as in_progress,
      count(*) filter (where ${OPEN} and requested_at < ${before}) as delayed from supply_orders where ${this.lookups.own('supply_orders')}`;
    const { received, in_progress, delayed } = row!;
    return { total: received + in_progress + delayed, received, in_progress, delayed };
  }

  // Orders

  @Put('supply/orders/:id') @RequirePermission('warehouses.supply_orders.edit')
  async updateOrder(@Res() _res: Response, @Param('id') id: string) {
    const order = await this.order(id);
    const body = await validForm({ supplier_id: nullable(integer), notes: nullable(string()), project_id: nullable(integer) });
    const supplier = idOf(body.supplier_id) || null;
    if (supplier && !(await context().db.suppliers.count({ where: { ...this.stock.own(), id: supplier, deleted_at: null } }))) throw wrong('supplier_id', 'المورد غير موجود');
    if (!OPEN_ORDERS.includes(order.status) && supplier !== order.supplier_id) throw wrong('supplier_id', 'لا يمكن تغيير المورد بعد الاستلام أو الإلغاء');
    const moves = 'project_id' in body && (idOf(body.project_id) || null) !== order.project_id;
    const project = moves ? await this.lookups.projectOfClient(order.client_id, idOf(body.project_id)) : order.project_id;
    await this.records.transaction(async ({ tx }) => {
      const now = this.stock.now();
      await tx.supply_orders.update({ where: { id: order.id }, data: { ...('supplier_id' in body && { supplier_id: supplier }), ...('notes' in body && { notes: body.notes as string | null }), project_id: project, updated_at: now } });
      // What was already received goes to the new project with it.
      if (moves) await tx.stock_movements.updateMany({ where: { ...this.stock.own(), reference_type: SUPPLY_ORDER, reference_id: order.id }, data: { project_id: project, updated_at: now } });
    });
    return this.web.back({ success: 'تم تحديث أمر التوريد' });
  }

  @Post('supply/orders/:id/cancel') @RequirePermission('warehouses.supply_orders.edit')
  async cancel(@Res() _res: Response, @Param('id') id: string) {
    const order = await this.order(id);
    await this.records.transaction(async (work) => {
      const { tx } = work;
      const now = this.stock.now();
      const { count } = await tx.supply_orders.updateMany({ where: { id: order.id, status: 'requested' }, data: { status: 'cancelled', updated_at: now } });
      if (!count) throw wrong('status', 'لا يمكن إلغاء الأمر إلا وهو في حالة مطلوب');
      const where = { ...this.stock.own(), supply_order_id: order.id };
      for (const material of await tx.client_materials.findMany({ where: { ...where, reserved_qty: { gt: 0 } }, orderBy: { id: 'asc' } })) {
        await this.stock.releaseMaterial(tx, material);
        await this.stock.hold(tx, material, 0);
      }
      await tx.client_materials.updateMany({ where, data: { supply_order_id: null, updated_at: now } });
      await this.records.log(work, order.client_id, { action: 'supply_order_cancelled', description: `إلغاء أمر التوريد ${order.number}` });
    });
    return this.web.back({ success: 'تم إلغاء أمر التوريد' });
  }

  @Delete('supply/orders/:id') @RequirePermission('warehouses.supply_orders.delete')
  async destroyOrder(@Res() _res: Response, @Param('id') id: string) {
    const order = await this.order(id);
    const { count } = await context().db.supply_orders.deleteMany({ where: { id: order.id, status: 'cancelled' } });
    if (!count) throw wrong('status', 'يمكن حذف الأوامر الملغاة فقط');
    return this.web.back({ success: 'تم حذف أمر التوريد' });
  }

  private async order(id: string) {
    const order = await context().db.supply_orders.findFirst({ where: { ...this.stock.own(), id: BigInt(id) } });
    if (!order) throw new NotFound();
    return order;
  }

  // Suppliers

  @Post('supply/suppliers') @RequirePermission('warehouses.suppliers.create')
  async storeSupplier(@Res() _res: Response) {
    const now = this.stock.now();
    await context().db.suppliers.create({ data: { ...(await this.supplierForm()), tenant_id: currentUser().tenantId, created_at: now, updated_at: now } as Prisma.suppliersUncheckedCreateInput });
    return this.web.back({ success: 'تم إضافة المورد بنجاح' });
  }

  @Put('supply/suppliers/:id') @RequirePermission('warehouses.suppliers.edit')
  async updateSupplier(@Res() _res: Response, @Param('id') id: string) {
    const supplier = await this.supplier(id);
    await context().db.suppliers.update({ where: { id: supplier.id }, data: { ...(await this.supplierForm()), updated_at: this.stock.now() } });
    return this.web.back({ success: 'تم تحديث المورد بنجاح' });
  }

  @Delete('supply/suppliers/:id') @RequirePermission('warehouses.suppliers.delete')
  async destroySupplier(@Res() _res: Response, @Param('id') id: string) {
    const { id: key } = await this.supplier(id);
    const { db } = context();
    if (await db.supply_orders.count({ where: { ...this.stock.own(), supplier_id: key } })) throw wrong('supplier', 'لا يمكن حذف مورد لديه أوامر توريد');
    for (const table of SUPPLIER_PAPERS) {
      if ((await db.$queryRaw<unknown[]>`select 1 from ${Prisma.raw(table)} where supplier_id = ${key} limit 1`).length) throw wrong('supplier', 'لا يمكن حذف مورد له فواتير أو دفعات أو مستخلصات أو قيود. غيّر حالته إلى غير نشط');
    }
    const now = this.stock.now();
    await db.suppliers.update({ where: { id: key }, data: { deleted_at: now, updated_at: now } });
    return this.web.back({ success: 'تم حذف المورد' });
  }

  private async supplier(id: string) {
    const supplier = await context().db.suppliers.findFirst({ where: { ...this.stock.own(), id: BigInt(id), deleted_at: null } });
    if (!supplier) throw new NotFound();
    return supplier;
  }
  private async supplierForm(): Promise<Prisma.suppliersUncheckedUpdateInput> {
    const [short, long] = [nullable(string(50)), nullable(string(255))];
    const body = await validForm({
      name: required(string(255)), phone: short, email: nullable((value, label) => (/^[^\s@]+@[^\s@]+$/.test(text(value)) ? null : `صيغة ${label} غير صحيحة.`), string(255)), contact_person: long, category: long, address: long, notes: nullable(string()),
      status: required(oneOf('active', 'inactive')), kind: sometimes(oneOf('supplier', 'subcontractor')), tax_number: short, commercial_register: short,
    });
    return Object.fromEntries(SUPPLIER_FIELDS.filter((key) => key in body).map((key) => [key, body[key]]));
  }

  // What was paid

  @Post('supply/suppliers/:id/payments') @RequirePermission('warehouses.suppliers.edit')
  async pay(@Res() _res: Response, @Param('id') id: string) {
    const supplier = await this.supplier(id);
    const live = { ...this.stock.own(), deleted_at: null };
    const { tenantId, id: me } = currentUser();
    const bankOf = tenantId === null ? {} : { OR: [{ tenant_id: tenantId }, { tenant_id: null }] };
    const body = await validForm({
      amount: required(every(amount(-Infinity, 9_999_999_999_999.99), positive)), payment_date: required(date), payment_method: required(oneOf('cash', 'bank_transfer', 'instapay', 'cheque')), bank_account_id: nullable(integer, exists('bank_accounts', bankOf)), notes: nullable(string(1000)),
      is_advance: sometimes(flag), project_id: nullable(integer, listed('projects', live)), cost_center_id: nullable(integer, listed('cost_centers', { ...live, is_active: true })),
    });
    const project = idOf(body.project_id);
    const method = text(body.payment_method);
    await onField('amount', () => this.records.transaction(async (work) => {
      const { tx } = work;
      // Two payments at once never go beyond what is due.
      await tx.$queryRaw`select id from suppliers where id = ${supplier.id} for update`;
      const due = await this.ledger.dueTo(tx, supplier.id);
      if (!flagged(body.is_advance) && float(body.amount) > due + 0.001) throw wrong('amount', `المبلغ أكبر من المستحق للمورد (${Math.max(0, due).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`);
      // Cash comes from a treasury, anything else from a bank.
      const bank = await tx.bank_accounts.findFirst({ where: { id: idOf(body.bank_account_id) ?? 0n, kind: method === 'cash' ? 'cash' : 'bank', deleted_at: null, ...bankOf }, select: { id: true } });
      const center = idOf(body.cost_center_id) ?? (await this.ledger.centerOfProject(tx, project));
      const now = this.stock.now();
      await this.ledger.assertOpen(work, parseDay(body.payment_date)!, 'payment_date');
      await this.postings.payment(work, await tx.supplier_payments.create({ data: {
        tenant_id: supplier.tenant_id, supplier_id: supplier.id, amount: text(body.amount), payment_date: parseDay(body.payment_date)!, payment_method: method, bank_account_id: bank?.id ?? null, notes: (body.notes as string | undefined) ?? null, created_by: me,
        is_advance: flagged(body.is_advance), project_id: project, cost_center_id: center, created_at: now, updated_at: now,
      } }));
    }));
    return this.web.back({ success: 'تم تسجيل دفعة المورد' });
  }

  @Delete('supply/suppliers/:id/payments/:payment') @RequirePermission('warehouses.suppliers.edit')
  async unpay(@Res() _res: Response, @Param('id') id: string, @Param('payment') paymentId: string) {
    const supplier = await this.supplier(id);
    const payment = await context().db.supplier_payments.findFirst({ where: { ...this.stock.own(), id: BigInt(paymentId) } });
    if (!payment) throw new NotFound();
    if (payment.supplier_id !== supplier.id) throw new NotFound(NOT_FOUND_MESSAGE);
    await onField('payment', () => this.records.transaction(async (work) => {
      const { tx } = work;
      await this.ledger.assertNotClosed(tx, payment.payment_date);
      if (!(await tx.supplier_payments.deleteMany({ where: { id: payment.id } })).count) return;
      await this.postings.reversePayment(work, payment.id);
      // Cheques this payment had settled are due again.
      await tx.cheques.updateMany({ where: { ...this.stock.own(), supplier_payment_id: payment.id }, data: { status: 'issued', supplier_payment_id: null, settled_at: null, updated_at: this.stock.now() } });
    }), true);
    return this.web.back({ success: 'تم حذف الدفعة وعكس قيدها' });
  }

  // What the technical office asked for and the stock lacks

  @Get('shortages') @RequireAnyPermission('workflow.materials.manage', 'workflow.materials.view')
  shortages(@Res() _res: Response) {
    const { db } = context();
    return this.web.page('TechnicalOffice/Shortages', {
      shortages: async () => {
        const rows = await db.client_materials.findMany({ where: { ...this.stock.own(), availability: { not: 'available' } }, orderBy: { id: 'desc' }, take: 500, include: { supply_orders: { select: { number: true, status: true } } } });
        const client = await this.lookups.named('clients', rows.map((row) => row.client_id));
        return rows.map((m) => ({
          id: m.id, client_id: m.client_id, client: client(m.client_id)?.name ?? null, name: m.name, unit: m.unit, quantity: Number(m.quantity), missing: float(m.quantity.minus(m.available_qty)), order_number: m.supply_orders?.number ?? null, order_status: m.supply_orders?.status ?? null,
        }));
      },
      orders: () => this.shortageOrders(), suppliers: () => this.lookups.list('suppliers'), canCost: !currentUser().isMoneyBlind,
      clients: async () => (await this.openClients()).slice(0, 200), stockItems: () => this.stock.options(),
      warehouses: () => db.warehouses.findMany({ where: { ...this.stock.own(), is_active: true, deleted_at: null }, orderBy: { id: 'asc' }, select: { id: true, name: true } }), tab: web().req.query.tab === 'orders' ? 'orders' : 'shortages',
    });
  }

  private openStage = () => all(this.scope.own('a'), sql`a.stage = 'materials'`, sql`a.completed_at is null`);
  /** Clients at the materials stage whom the user may work on, the latest to arrive first. */
  private async openClients() {
    const user = currentUser();
    const rows = await context().db.$queryRaw<{ id: bigint; name: string }[]>`select clients.id, clients.name from client_assignments a join clients on clients.id = a.client_id and ${await this.scope.base()}
      where ${this.openStage()} and ${user.isAdmin ? sql`true` : sql`(${this.scope.heldBy(user)})`} order by a.assigned_at desc, a.id desc`;
    return [...new Map(rows.map((row) => [row.id, row])).values()];
  }
  /** Clients whose materials were approved, for those allowed to change them after that. */
  private async approvedClients(ids: bigint[]): Promise<Set<bigint>> {
    if (!ids.length || !currentUser().can('workflow.materials.edit_approved')) return new Set();
    const rows = await context().db.$queryRaw<{ client_id: bigint; approved: boolean | null }[]>`select distinct on (a.client_id) a.client_id, a.completed_at is not null and (a.meta::jsonb -> 'returned') = 'false'::jsonb as approved from client_assignments a
      where ${this.scope.own('a')} and a.stage = 'materials' and a.client_id = any(${ids}::bigint[]) and not exists (select 1 from client_assignments o where o.client_id = a.client_id and o.stage = 'materials' and o.completed_at is null) order by a.client_id, a.id desc`;
    return new Set(rows.filter((row) => row.approved).map((row) => row.client_id));
  }
  private async shortageOrders() {
    const user = currentUser();
    const rows = await context().db.supply_orders.findMany({ where: this.stock.own(), orderBy: { id: 'desc' }, take: 200 });
    const before = this.delayedBefore();
    const [client, supplier, materials, open, approved] = await Promise.all([
      this.lookups.named('clients', rows.map((row) => row.client_id)), this.lookups.named('suppliers', rows.map((row) => row.supplier_id)), this.materials(rows), this.openClients(), this.approvedClients(rows.map((row) => row.client_id)),
    ]);
    const mine = new Set(open.map((row) => row.id));
    return rows.map((row) => {
      const acts = mine.has(row.client_id) || (OPEN_ORDERS.includes(row.status) && client(row.client_id) !== null && approved.has(row.client_id));
      const own = materials.filter((m) => m.supply_order_id === row.id);
      return {
        can_act: acts, can_edit: row.status === 'requested' && (acts || user.isAdmin || row.requested_by === user.id), id: row.id, number: row.number, client: client(row.client_id)?.name ?? null, status: row.status, materials_count: own.length, supplier_id: row.supplier_id,
        requested_at: day(row.requested_at), received_at: day(row.received_at), client_id: row.client_id, notes: row.notes, supplier: supplier(row.supplier_id)?.name ?? null, is_delayed: this.isDelayed(row, before),
        materials: own.map((m) => ({ id: m.id, name: m.name, unit: m.unit, qty: orderedQuantity(m) })),
      };
    });
  }
}
