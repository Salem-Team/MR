import { Injectable } from '@nestjs/common';
import { client_materials, clients, Prisma, supply_orders } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, every, exists, formBody, integer, nullable, plainForm, positive, required, string } from '../../common/fields';
import { Cell, words } from '../../common/imports.service';
import { NotFound, Refused } from '../../web/web-errors';
import { idOf } from '../clients/checks';
import { all, ClientScope } from '../clients/client-scope';
import { Journey, JourneyService } from '../clients/journey.service';
import { ClientRecords, Tx, Work } from '../clients/records.service';
import { metaOf } from '../clients/stages';
import { Lookups } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { assertWhole, SupplyOrders } from '../inventory/supply-orders.service';

const { sql } = Prisma;
const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });
export const SHORT = { availability: { not: 'available' } };

/** Studies of clients' materials: who may change them, what the stock covers, and the orders for the rest. */
@Injectable()
export class Studies {
  constructor(private readonly scope: ClientScope, private readonly journeys: JourneyService, private readonly records: ClientRecords, private readonly stock: StockService, private readonly supply: SupplyOrders, private readonly lookups: Lookups) {}

  openStage = () => all(this.scope.own('a'), sql`a.stage = 'materials'`, sql`a.completed_at is null`);
  /** Clients at the materials stage whom the user may work on, the latest to arrive first. */
  async openClients(withoutMaterials = false) {
    const user = currentUser();
    const bare = withoutMaterials ? sql`not exists (select 1 from client_materials m where m.client_id = clients.id and ${this.scope.own('m')})` : sql`true`;
    const rows = await context().db.$queryRaw<{ id: bigint; name: string }[]>`select clients.id, clients.name from client_assignments a join clients on clients.id = a.client_id and ${await this.scope.base()}
      where ${this.openStage()} and ${bare} and ${user.isAdmin ? sql`true` : sql`(${this.scope.heldBy(user)})`} order by a.assigned_at desc, a.id desc`;
    return [...new Map(rows.map((row) => [row.id, row])).values()];
  }
  /** Limits rows to the clients the user may work on; admins see everyone's. */
  own = async (): Promise<{ client_id?: { in: bigint[] } }> => (currentUser().isAdmin ? {} : { client_id: { in: (await this.openClients()).map((client) => client.id) } });

  /** Approved means that the last row of the stage was finished, not sent back or closed with the journey. */
  isApproved(journey: Journey) {
    const last = journey.last('materials');
    return Boolean(last?.completed_at) && metaOf(last).returned === false;
  }
  /** While the stage is open: admins and whoever holds it. Once approved: those allowed to change it after that. */
  canEdit(journey: Journey) {
    const user = currentUser();
    const open = journey.rows.find((row) => row.stage === 'materials' && !row.completed_at);
    return open ? user.isAdmin || journey.holds(user, open) : user.can('workflow.materials.edit_approved') && this.isApproved(journey);
  }
  async guard(client: clients): Promise<Journey> {
    const journey = await this.journeys.load(client);
    if (!this.canEdit(journey)) throw new Refused();
    return journey;
  }
  client = (id: string) => this.scope.find(id);
  /** The client the form names. */
  async chosen(): Promise<{ client: clients; journey: Journey }> {
    const id = idOf((await plainForm({ client_id: required(integer) })).client_id)!;
    const client = await this.scope.find(id).catch((error: unknown) => { throw error instanceof NotFound ? new NotFound(NOT_FOUND_MESSAGE) : error; });
    return { client, journey: await this.guard(client) };
  }

  /** Reads a material from the form. The stock alone says how much of it is available; without a warehouse, all of them count. */
  private async read(work: Work, journey: Journey, delivered = 0, linked: bigint | null = null) {
    const active = exists('warehouses', { ...this.stock.own(), is_active: true, deleted_at: null });
    const body = await plainForm({ name: required(string(255)), spec: nullable(string(255)), quantity: required(every(amount(-Infinity, Infinity), positive)), unit: required(string(30)), note: nullable(string(1000)), warehouse_id: nullable(integer, active), project_id: nullable(integer) });
    const [name, unit, quantity] = [String(body.name), String(body.unit), Number(body.quantity)];
    const warehouse = idOf(body.warehouse_id);
    const project = idOf(body.project_id) || null;
    // A link that stays as it is was checked when it was made.
    if ('project_id' in body && project !== linked) await this.lookups.projectOfClient(journey.client.id, project);
    const measured = await this.supply.measure(work.tx, { name, unit, quantity, warehouse }, delivered);
    if (this.isApproved(journey)) await this.records.log(work, journey.client.id, { action: 'workflow_updated', description: `تعديل بعد اعتماد الدراسة: ${name} — ${String(body.quantity)} ${unit}` });
    const said: { spec?: string | null; note?: string | null } = Object.fromEntries(['spec', 'note'].filter((key) => key in body).map((key) => [key, body[key]]));
    return { ...said, name, unit, quantity, ...('warehouse_id' in body && { warehouse_id: warehouse }), ...('project_id' in body && { project_id: project }), ...measured };
  }
  async add(work: Work, journey: Journey) {
    const columns = await this.read(work, journey);
    const now = this.records.now();
    const row = await work.tx.client_materials.create({ data: { ...columns, tenant_id: journey.client.tenant_id, client_id: journey.client.id, created_at: now, updated_at: now } });
    await this.stock.syncMaterial(work.tx, row);
  }
  /** The client a row of a sheet names, by number or by name, among those the user may work on. */
  async picked(clients: { id: bigint; name: string }[], key: Cell, missing = 'عميل غير موجود ضمن عملائك في مرحلة الخامات'): Promise<clients> {
    const found = clients.filter((client) => [String(client.id), client.name].includes(words(key)));
    if (found.length !== 1) throw wrong('client', found.length ? 'اسم العميل مكرر، استخدم رقم العميل' : missing);
    return this.scope.find(String(found[0]!.id));
  }
  /** Its own reservation goes first, so that it is not taken off what is available to it. */
  async change(work: Work, journey: Journey, old: client_materials) {
    await this.stock.releaseMaterial(work.tx, old);
    const columns = await this.read(work, journey, old.delivered_qty, old.project_id);
    await this.stock.saveMaterial(work.tx, old, { ...columns, ...(columns.availability === 'available' && { supply_order_id: null }) });
  }
  private async same(work: Work, journey: Journey) {
    const { name, unit } = formBody();
    const text = (value: unknown) => (typeof value === 'string' || typeof value === 'number' ? String(value) : null);
    const [found, measure] = [text(name), text(unit)];
    const old = found === null || measure === null ? null : await work.tx.client_materials.findFirst({ where: { ...this.stock.own(), client_id: journey.client.id, name: found, unit: measure }, orderBy: { id: 'asc' } });
    // It stays in its warehouse, unless the form names another.
    const { req } = web();
    if (old?.warehouse_id) req.body = { warehouse_id: String(old.warehouse_id), ...(req.body as object) };
    return old;
  }
  /** A row of the study's own sheet: a material the client has is changed, any other is added. */
  async addRow(work: Work, journey: Journey) {
    const old = await this.same(work, journey);
    return old ? this.change(work, journey, old) : this.add(work, journey);
  }
  /** The same product for the same client is brought up to date rather than added twice. */
  async addShortage(work: Work, journey: Journey) {
    const old = await this.same(work, journey);
    if (!old) return this.add(work, journey);
    await this.stock.releaseMaterial(work.tx, old);
    if (old.supply_order_id) throw wrong('name', 'الخامة عليها أمر توريد بالفعل ولا يمكن تعديل كمياتها');
    const columns = await this.read(work, journey, old.delivered_qty, old.project_id);
    // Naming no project here keeps the one it has.
    if (!columns.project_id) delete columns.project_id;
    await this.stock.saveMaterial(work.tx, old, columns);
  }

  /** One order for what is missing and not ordered yet: the chosen materials, or all of them. */
  async order(work: Work, client: clients, picked: bigint[] | null) {
    const { tx } = work;
    await this.records.lock(work, client.id);
    let short = await tx.client_materials.findMany({ where: { ...this.stock.own(), client_id: client.id, supply_order_id: null, ...SHORT }, orderBy: { id: 'asc' } });
    if (picked?.length) {
      short = short.filter((m) => picked.includes(m.id));
      if (short.length !== new Set(picked).size) throw wrong('materials', 'خامة غير ناقصة أو عليها أمر توريد بالفعل');
    }
    if (!short.length) throw wrong('materials', 'لا توجد خامات ناقصة بدون أمر توريد');
    for (const m of short) assertWhole(m.name, Number(m.quantity.minus(m.available_qty)), 'materials');
    const now = this.records.now();
    // The order takes the project only when every material on it names the same one.
    const project = new Set(short.map((m) => m.project_id)).size === 1 ? short[0]!.project_id : null;
    const order = await tx.supply_orders.create({ data: { tenant_id: client.tenant_id, client_id: client.id, project_id: project, status: 'requested', number: await this.nextNumber(tx, client.tenant_id), requested_by: currentUser().id, requested_at: now, created_at: now, updated_at: now } });
    await tx.$executeRaw`update client_materials set supply_order_id = ${order.id}, ordered_qty = quantity - available_qty, updated_at = ${now.toISOString().slice(0, 19)}::timestamp where id in (${Prisma.join(short.map((m) => m.id))})`;
    await this.records.log(work, client.id, { action: 'supply_order_created', description: `طلب أمر توريد ${order.number} لعدد ${short.length} خامة` });
    for (const id of await this.accountants(tx, client.tenant_id)) this.records.tell(work, id, 'أمر توريد جديد', `أمر التوريد ${order.number} للعميل ${client.name}`, '/technical-office/shortages?tab=orders');
  }
  private async nextNumber(tx: Tx, tenantId: bigint | null) {
    // Two orders at the same moment would take the same number.
    await tx.$executeRaw`select pg_advisory_xact_lock(hashtext(${`supply_orders:${tenantId}`}))`;
    const prefix = `SO-${this.records.now().getUTCFullYear()}-`;
    const rows = await tx.supply_orders.findMany({ where: { tenant_id: tenantId, number: { startsWith: prefix } }, select: { number: true } });
    return prefix + String(Math.max(0, ...rows.map((row) => parseInt(row.number.slice(prefix.length), 10) || 0)) + 1).padStart(3, '0');
  }
  /** The accountants, or the admins of a company without any. */
  private async accountants(tx: Tx, tenantId: bigint | null): Promise<bigint[]> {
    const active = { tenant_id: tenantId, status: 'active', deleted_at: null };
    const rows = await tx.$queryRaw<{ id: bigint }[]>`select u.id from users u where u.tenant_id is not distinct from ${tenantId} and u.status = 'active' and u.deleted_at is null and (u.role = 'accountant'
      or exists (select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = u.id and r.slug = 'accountant')) order by u.id`;
    return (rows.length ? rows : await tx.users.findMany({ where: { ...active, role: 'admin' }, orderBy: { id: 'asc' }, select: { id: true } })).map((row) => row.id);
  }

  /** What an order asks for, before buying starts: its materials, their quantities, and notes. */
  async changeOrder(work: Work, { id }: supply_orders, journey: Journey, notes: string | null, lines: Map<bigint, number>) {
    const { tx } = work;
    const order = await this.supply.lock(tx, id);
    if (order.status !== 'requested') throw wrong('status', 'لا يمكن تعديل الأمر بعد بدء الشراء');
    const chosen = await tx.client_materials.findMany({ where: { ...this.stock.own(), client_id: order.client_id, id: { in: [...lines.keys()] }, OR: [{ supply_order_id: id }, { supply_order_id: null, ...SHORT }] }, orderBy: { id: 'asc' } });
    if (chosen.length !== lines.size) throw wrong('materials', 'خامة غير ناقصة أو عليها أمر توريد آخر');
    const dropped = { ...this.stock.own(), supply_order_id: id, id: { notIn: chosen.map((m) => m.id) } };
    // After approval no new order can be asked for, so a dropped material would stay missing.
    if ((await tx.client_materials.count({ where: dropped })) && !journey.rows.some((row) => row.stage === 'materials' && !row.completed_at) && !this.canEdit(journey)) throw wrong('materials', 'لا يمكن إزالة خامة بعد اعتماد الدراسة');
    for (const m of chosen) assertWhole(m.name, lines.get(m.id)!, 'materials');
    const now = this.records.now();
    await tx.client_materials.updateMany({ where: dropped, data: { supply_order_id: null, ordered_qty: null, updated_at: now } });
    for (const [material, quantity] of lines) await tx.client_materials.update({ where: { id: material }, data: { supply_order_id: id, ordered_qty: quantity, updated_at: now } });
    await tx.supply_orders.update({ where: { id }, data: { notes, updated_at: now } });
    await this.records.log(work, order.client_id, { action: 'supply_order_updated', description: `تعديل أمر التوريد ${order.number}` });
  }
}
