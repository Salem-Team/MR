import { Controller, Get, Param, Patch, Post, Res } from '@nestjs/common';
import { client_assignments, Prisma, supply_orders } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { text } from '../../common/fields';
import { float } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientRecords } from '../clients/records.service';
import { JourneyCompletion } from '../clients/journey-completion.service';
import { mayConfirmFees } from '../clients/journey.service';
import { COST_TYPES, metaOf } from '../clients/stages';
import { SupplyOrders } from '../inventory/supply-orders.service';
import { StagesService } from '../clients/stages.service';
import { OPEN_ORDERS } from '../inventory/lookups';
import { inList } from './finance-scope';
import { FinanceLists } from './lists';

const { sql } = Prisma;
interface Known { id: bigint; name: string; phone: string | null }

/** What the clients' journeys wait for from the accountant. Receiving an order with its prices stays in Laravel. */
@Controller('finance')
@Screen('signed-in')
@RequirePermission('finance.price_quotes.view')
export class WorkflowQueueController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly stages: StagesService, private readonly supply: SupplyOrders, private readonly completion: JourneyCompletion) {}
  private get clients() { return this.lists.clientScope; }

  /** Rows of a journey whose client the user may see, with the client. */
  private rows = async (where: Prisma.Sql, order: Prisma.Sql) => context().db.$queryRaw<(client_assignments & { client: string; phone: string | null })[]>`
    select a.*, clients.name as client, clients.phone from client_assignments a join clients on clients.id = a.client_id and ${await this.clients.base()} where ${this.clients.own('a')} and (${where}) order by ${order}`;

  @Get('workflow-queue')
  async index(@Res() _res: Response) {
    const user = currentUser();
    const confirms = mayConfirmFees(user);
    return this.web.page('Finance/WorkflowQueue', {
      stageAmounts: confirms ? await this.stageAmounts() : [], visitFees: confirms ? await this.visitFees() : [], clients: await this.waiting(), orders: await this.orders(),
      suppliers: await this.lists.names('suppliers'), canCost: !user.isMoneyBlind,
    });
  }

  private async assignment(id: string) {
    const [row] = await context().db.$queryRaw<client_assignments[]>`select t.* from client_assignments t where t.id = ${BigInt(id)} and ${this.clients.own('t')}`;
    if (!row) throw new NotFound();
    return row;
  }
  @Post('visit-fees/:assignment/confirm')
  async confirmFee(@Res() _res: Response, @Param('assignment') id: string) {
    const row = await this.assignment(id);
    const body = await this.lists.receipt();
    await this.completion.confirmFee(row, float(body.amount), body);
    return this.web.back({ success: 'تم تأكيد استلام المبلغ' });
  }
  @Post('stage-amounts/:assignment/:field/confirm')
  async confirmAmount(@Res() _res: Response, @Param('assignment') id: string, @Param('field') field: string) {
    const row = await this.assignment(id);
    const body = await this.lists.receipt();
    await this.completion.confirmAmount(row, field, float(body.amount), body);
    return this.web.back({ success: 'تم تأكيد استلام المبلغ' });
  }

  private async visitFees() {
    const rows = await this.rows(sql`(a.stage = 'visit' and a.meta->>'fee_amount' is not null and a.meta->>'fee_confirmed_at' is null) or (a.stage = 'price3d' and a.meta->>'reopened_at' is not null and a.meta->>'paid_at' is null)`, sql`a.id`);
    const holder = await this.lists.people(rows.map((row) => this.idOf(metaOf(row).fee_holder)));
    return rows.map((row) => {
      const meta = metaOf(row);
      const is3d = row.stage === 'price3d';
      return { id: row.id, code: row.client_id, client: row.client, phone: row.phone, amount: float(is3d ? meta.price_amount : meta.fee_amount), label: is3d ? 'عرض سعر 3D' : 'رسوم معاينة', reopened: Boolean(meta.reopened_at), engineer: holder(this.idOf(meta.fee_holder))?.name ?? null };
    });
  }
  private idOf = (value: unknown) => (/^\d{1,18}$/.test(text(value)) ? BigInt(text(value)) : null);

  /** Amounts written in the stages' own fields that nobody has received. Only the last time a client was at the stage counts. */
  private async stageAmounts() {
    const { tenantId } = currentUser();
    const fields = new Map(Object.entries(await this.stages.all(tenantId)).map(([key, stage]) => [key, stage.fields.filter((field) => field.type === 'money' && field.state !== 'hidden')] as const).filter(([, own]) => own.length));
    if (!fields.size) return [];
    const { db } = context();
    const paid = new Set((await db.payments.findMany({ where: { tenant_id: tenantId, idempotency_key: { startsWith: 'stage-amount-' }, deleted_at: null }, select: { idempotency_key: true } })).map((row) => row.idempotency_key));
    const rows = await this.rows(sql`${inList(sql`a.stage`, [...fields.keys()])} and a.meta->>'fields' is not null`, sql`a.id desc`);
    const last = [...new Map([...rows].reverse().map((row) => [`${row.client_id}|${row.stage}`, row])).values()].sort((a, b) => Number(b.id - a.id));
    const person = await this.lists.people(last.map((row) => row.user_id));
    return last.flatMap((row) => {
      const held = (metaOf(row).fields ?? {}) as Record<string, unknown>;
      return fields.get(row.stage)!.filter(({ id }) => float(held[id]) > 0 && !paid.has(`stage-amount-${row.client_id}-${id}`))
        .map(({ id, label }) => ({ id: row.id, field: id, code: row.client_id, client: row.client, phone: row.phone, amount: float(held[id]), label, reopened: false, engineer: person(row.user_id)?.name ?? null }));
    }).reverse();
  }

  /** Clients at the pricing or the offer, the longest waiting first. */
  private async waiting() {
    const user = currentUser();
    const { db } = context();
    const rows = await this.rows(sql`a.stage in ('boq_pricing', 'offer') and a.completed_at is null and ${user.isAdmin ? sql`true` : sql`(${this.clients.heldBy(user)})`}`, sql`a.assigned_at, a.id`);
    if (!rows.length) return [];
    const where = { client_id: { in: rows.map((row) => row.client_id) }, ...(user.tenantId !== null && { tenant_id: user.tenantId }) };
    const [journeys, materials, orders, stages] = await Promise.all([
      db.client_assignments.findMany({ where, orderBy: { id: 'asc' }, select: { client_id: true, stage: true, user_id: true, meta: true } }), db.client_materials.findMany({ where, orderBy: { id: 'asc' } }), db.supply_orders.findMany({ where, orderBy: { id: 'asc' } }), this.stages.all(user.tenantId),
    ]);
    const officer = await this.lists.people(journeys.map((row) => row.user_id));
    return rows.map((row) => {
      const own = journeys.filter((one) => one.client_id === row.client_id);
      const meeting = own.findLast((one) => one.stage === 'meeting')?.meta ?? own.findLast((one) => metaOf(one).cost_type !== undefined && metaOf(one).cost_type !== null)?.meta;
      return {
        id: row.client_id, name: row.client, stage: stages[row.stage]?.name ?? null, phone: row.phone, received_at: row.assigned_at && dayText(row.assigned_at), officer: officer(own.findLast((one) => one.stage === 'materials' && one.user_id !== null)?.user_id ?? null)?.name ?? null,
        cost_type: COST_TYPES[text((meeting as Record<string, unknown> | undefined)?.cost_type)] ?? null,
        materials: materials.filter((one) => one.client_id === row.client_id).map(({ id, name, unit, quantity, availability }) => ({ id, name, unit, quantity: Number(quantity), availability })),
        supply_orders: orders.filter((one) => one.client_id === row.client_id).map(({ id, number, status }) => ({ id, number, status })),
      };
    });
  }

  private async orders() {
    const { db } = context();
    const { tenantId } = currentUser();
    const own = tenantId === null ? {} : { tenant_id: tenantId };
    const rows = await db.supply_orders.findMany({ where: { ...own, status: { in: OPEN_ORDERS } }, orderBy: { id: 'asc' } });
    const materials = await db.client_materials.findMany({ where: { ...own, supply_order_id: { in: rows.map((row) => row.id) } }, orderBy: { id: 'asc' } });
    const clients = new Map((rows.length ? await db.$queryRaw<Known[]>`select id, name, phone from clients where ${await this.clients.base()} and ${inList(sql`clients.id`, rows.map((row) => row.client_id))}` : []).map((row) => [row.id, row]));
    return rows.map((row) => {
      const client = clients.get(row.client_id);
      return {
        id: row.id, number: row.number, status: row.status, client: client?.name ?? null, code: client?.id ?? null, phone: client?.phone ?? null, supplier_id: row.supplier_id,
        materials: materials.filter((one) => one.supply_order_id === row.id).map((one) => ({ id: one.id, name: one.name, unit: one.unit, qty: Number(one.ordered_qty ?? (Number(one.quantity) - Number(one.available_qty) || one.quantity)) })),
      };
    });
  }

  /** The order is being bought. */
  @Patch('supply-orders/:id/order')
  async order(@Res() _res: Response, @Param('id') id: string) {
    const order = await this.lists.scope.find<supply_orders>('supply_orders', id);
    await this.lists.scope.mayWrite(order);
    await this.records.transaction(async (work) => {
      const { count } = await work.tx.supply_orders.updateMany({ where: { id: order.id, status: 'requested' }, data: { status: 'ordered', received_at: null, updated_at: this.records.now() } });
      if (!count) throw new ValidationError({ status: ['لا يمكن تغيير حالة الأمر'] });
      await this.records.log(work, order.client_id, { action: 'supply_order_ordered', description: `بدء شراء أمر التوريد ${order.number}` });
    });
    return this.web.back();
  }

  /** It arrived: its materials enter the stock and the supplier is owed for them. */
  @Patch('supply-orders/:id/receive')
  async receive(@Res() _res: Response, @Param('id') id: string) {
    const order = await this.lists.scope.find<supply_orders>('supply_orders', id);
    await this.lists.scope.mayWrite(order);
    await this.records.transaction((work) => this.supply.receive(work, order.id, ['ordered']));
    return this.web.back();
  }
}
