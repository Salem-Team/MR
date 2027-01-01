import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import { damage_records, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, exists, flag, integer, nullable, oneOf, required, Rule, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords, Work } from '../clients/records.service';
import { Rejected } from '../finance/ledger.service';
import { StockPostings } from '../finance/stock-postings.service';
import { asked, askedId, flagged, Lookups, minutes, onField, whole } from './lookups';
import { DAMAGE, Item, StockService } from './stock.service';

const { sql } = Prisma;
const MAIN = 'warehouses.main.view';
const REASONS: Record<string, string> = { damage: 'تالف', expired: 'منتهي الصلاحية', lost: 'مفقود', other: 'أخرى' };

/** Damaged, expired and lost stock. */
@Controller('inventory/warehouses/damage')
@Screen('signed-in')
export class DamageController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly lookups: Lookups) {}

  @Get() @RequirePermission(MAIN, 'warehouses.damage.view')
  index(@Res() _res: Response) {
    return this.web.page('Warehouses/DamageRecords', { records: () => this.list(), reasonLabels: REASONS, filters: filtersOf(web().req, ['item_id', 'reason', 'pending']) });
  }
  private async list() {
    const { req } = web();
    const where = [this.lookups.own('damage_records')];
    if (asked('item_id')) where.push(sql`item_id = ${askedId('item_id')}`);
    if (asked('reason')) where.push(sql`reason = ${asked('reason')}`);
    if (asked('pending') === '1') where.push(sql`requires_approval and approved_at is null`);
    const perPage = perPageOf(req, 20);
    const { rows, total } = await this.lookups.page<damage_records>('damage_records', all(...where), sql`created_at desc, id desc`, perPage);
    const [items, warehouse, project, user] = await Promise.all([
      context().db.inventory_items.findMany({ where: { id: { in: rows.map((row) => row.item_id) }, deleted_at: null }, select: { id: true, name: true, category: true } }),
      this.lookups.named('warehouses', rows.map((row) => row.warehouse_id)), this.lookups.named('projects', rows.map((row) => row.project_id)), this.lookups.named('users', rows.flatMap((row) => [row.user_id, row.approved_by])),
    ]);
    const person = (id: bigint | null) => { const found = user(id); return found && { name: found.name }; };
    return paginate(req, rows.map((row) => ({
      id: row.id, quantity: row.quantity, reason: row.reason, reason_label: REASONS[row.reason] ?? row.reason, notes: row.notes, project: project(row.project_id)?.name ?? null, requires_approval: row.requires_approval, approved_at: minutes(row.approved_at), created_at: minutes(row.created_at),
      item: items.find((item) => item.id === row.item_id) ?? null, warehouse: warehouse(row.warehouse_id), user: person(row.user_id), approved_by: person(row.approved_by),
    })), total, perPage);
  }

  @Get('create') @RequirePermission(MAIN, 'warehouses.damage.create')
  create(@Res() _res: Response) {
    return this.web.page('Warehouses/DamageRecordCreate', {
      items: () => this.lookups.inStock(true), warehouses: () => this.stock.activeWarehouses(), reasonLabels: REASONS, selectedItemId: asked('item_id') || null,
      projects: async () => {
        const rows = await this.stock.projects(sql`projects.client_id is not null`);
        const clients = await context().db.$queryRaw<{ id: bigint; name: string }[]>`select id, coalesce(nullif(company, ''), name) as name from clients where id = any(${rows.map((row) => row.client_id)}::bigint[]) and ${await this.lookups.clients()}`;
        return rows.map((row) => ({ id: row.id, name: row.name, client: clients.find(({ id }) => id === row.client_id)?.name ?? null }));
      },
    });
  }

  @Post() @RequirePermission(MAIN, 'warehouses.damage.create')
  async store(@Res() _res: Response) {
    const project: Check = async (value) => ((await this.stock.projects(sql`projects.client_id is not null and projects.id = ${BigInt(text(value))}`)).length ? null : 'المشروع غير متاح.');
    const body = await validForm((sent): Record<string, Rule> => ({
      item_id: required(exists('inventory_items', this.stock.ownItems())), quantity: required(whole(1)), reason: required(oneOf(...Object.keys(REASONS))), notes: nullable(string()),
      warehouse_id: nullable(exists('warehouses', { ...this.stock.own(), deleted_at: null })), requires_approval: sometimes(flag), responsible: nullable(oneOf('store', 'client')), ...(sent.responsible === 'client' && { project_id: required(integer, project) }),
    }), { project_id: 'اختر مشروع العميل المسؤول عن التلف.' });
    const waits = flagged(body.requires_approval);
    const quantity = Number(body.quantity);
    await onField('error', () => this.records.transaction(async (work) => {
      const { tx } = work;
      const item = await this.stock.lock(tx, await this.rowFor(tx, await tx.inventory_items.findUniqueOrThrow({ where: { id: idOf(body.item_id)! } }), idOf(body.warehouse_id)));
      if (item.quantity < quantity) throw new Rejected(`الكمية المتاحة غير كافية. المتاح: ${item.quantity}`);
      const now = this.stock.now();
      const { id: me, tenantId } = currentUser();
      const row = await tx.damage_records.create({ data: {
        tenant_id: tenantId, item_id: item.id, warehouse_id: idOf(body.warehouse_id) ?? item.warehouse_id, project_id: body.responsible === 'client' ? idOf(body.project_id) : null, quantity, reason: text(body.reason), notes: body.notes as string | null,
        requires_approval: waits, approved_at: waits ? null : now, approved_by: waits ? null : me, user_id: me, created_at: now, updated_at: now,
      } });
      if (!waits) await this.deduct(work, row, item, 'تالف/منتهي');
    }));
    return this.web.redirect('/inventory/warehouses/damage', { success: 'تم تسجيل التالف بنجاح' });
  }

  @Post(':id/approve') @RequirePermission(MAIN, 'warehouses.damage.approve')
  async approve(@Res() _res: Response, @Param('id') id: string) {
    const where = { ...this.stock.own(), id: BigInt(id) };
    if (!(await context().db.damage_records.count({ where }))) throw new NotFound();
    await onField('error', () => this.records.transaction(async (work) => {
      const { tx } = work;
      const now = this.stock.now();
      // One statement, so that two approvals at once take the stock out once.
      const { count } = await tx.damage_records.updateMany({ where: { ...where, approved_at: null }, data: { approved_at: now, approved_by: currentUser().id, updated_at: now } });
      if (!count) throw new ValidationError({ error: ['تم اعتماد هذا السجل مسبقاً'] });
      const row = await tx.damage_records.findUniqueOrThrow({ where: { id: where.id } });
      const known = await tx.inventory_items.findFirst({ where: { id: row.item_id, deleted_at: null } });
      const item = known && (await this.rowFor(tx, known, row.warehouse_id));
      if (!item || (await this.stock.lock(tx, item)).quantity < row.quantity) throw new Rejected('الكمية المتاحة غير كافية للخصم');
      await this.deduct(work, row, item, 'اعتماد تالف');
    }));
    return this.web.back({ success: 'تم اعتماد السجل وخصم الكمية من المخزون' });
  }

  /** The item's row in the warehouse the damage is in, never that of another one. */
  private async rowFor(tx: Work['tx'], item: Item, warehouse: bigint | null): Promise<Item> {
    if (!warehouse || item.warehouse_id === null || item.warehouse_id === warehouse) return item;
    const there = await tx.inventory_items.findFirst({ where: { ...this.stock.sameProduct(item), warehouse_id: warehouse }, orderBy: { id: 'asc' } });
    if (!there) throw new Rejected('الصنف غير موجود في المخزن المحدد');
    return there;
  }

  private async deduct(work: Work, row: damage_records, item: Item, title: string) {
    const movement = await this.stock.take(work.tx, item, row.quantity, row.warehouse_id, `${title}: ${row.notes ?? row.reason}`);
    await this.stock.mark(work.tx, movement, { reference_type: DAMAGE, reference_id: row.id, project_id: row.project_id });
    await this.postings.adjustment(work, movement, item);
  }
}
