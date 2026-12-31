import { Controller, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { date, eachOf, exists, integer, list, nullable, parseDay, required, string, validForm } from '../../common/fields';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientRecords } from '../clients/records.service';
import { StockPostings } from '../finance/stock-postings.service';
import { day, Lookups, onField, whole } from './lookups';
import { COUNT, StockService } from './stock.service';

const VIEW = 'warehouses.count.view';
const wrong = (field: string, message: string) => new ValidationError({ [field]: [message] });

/** The yearly count of a warehouse: what is really there for each item, then an approval that settles the differences. */
@Controller('inventory/counts')
@Screen('signed-in')
@RequirePermission(VIEW)
export class CountsController {
  constructor(private readonly web: WebService, private readonly stock: StockService, private readonly records: ClientRecords, private readonly postings: StockPostings, private readonly lookups: Lookups) {}

  @Get()
  index(@Res() _res: Response) {
    return this.web.page('Inventory/StockCounts/Index', {
      counts: async () => {
        const rows = await context().db.stock_counts.findMany({ where: this.stock.own(), orderBy: { id: 'desc' }, take: 200, include: { _count: { select: { stock_count_lines: true } } } });
        const warehouse = await this.lookups.named('warehouses', rows.map((row) => row.warehouse_id), true);
        return rows.map((row) => ({ id: row.id, warehouse: warehouse(row.warehouse_id)?.name ?? null, count_date: day(row.count_date), status: row.status, lines_count: row._count.stock_count_lines, notes: row.notes }));
      },
      warehouses: async () => (await this.stock.activeWarehouses()).map(({ id, name }) => ({ id, name })),
    });
  }

  @Post() @RequirePermission(VIEW, 'warehouses.count.create')
  async store(@Res() _res: Response) {
    const body = await validForm({ warehouse_id: required(integer, exists('warehouses', { ...this.stock.own(), deleted_at: null })), count_date: required(date), notes: nullable(string(1000)) });
    const warehouse = idOf(body.warehouse_id)!;
    const id = await this.records.transaction(async ({ tx }) => {
      // Two counts of one warehouse opened at once: the second waits, and finds the first.
      await tx.$queryRaw`select id from warehouses where id = ${warehouse} for update`;
      if (await tx.stock_counts.count({ where: { ...this.stock.own(), warehouse_id: warehouse, status: 'draft' } })) throw wrong('warehouse_id', 'يوجد جرد مفتوح لهذا المخزن');
      const items = await tx.inventory_items.findMany({ where: { warehouse_id: warehouse, deleted_at: null }, orderBy: { id: 'asc' }, select: { id: true, quantity: true } });
      if (!items.length) throw wrong('warehouse_id', 'لا توجد أصناف في هذا المخزن');
      const now = this.stock.now();
      const { id: me, tenantId } = currentUser();
      const count = await tx.stock_counts.create({ data: { tenant_id: tenantId!, warehouse_id: warehouse, count_date: parseDay(body.count_date)!, notes: (body.notes as string | undefined) ?? null, status: 'draft', created_by: me, created_at: now, updated_at: now } });
      await tx.stock_count_lines.createMany({ data: items.map((item) => ({ stock_count_id: count.id, item_id: item.id, system_qty: item.quantity })) });
      return count.id;
    });
    return this.web.redirect(`/inventory/counts/${id}`, { success: 'تم فتح الجرد' });
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const count = await this.find(id);
    const warehouse = await this.lookups.named('warehouses', [count.warehouse_id], true);
    return this.web.page('Inventory/StockCounts/Show', {
      count: { id: count.id, warehouse: warehouse(count.warehouse_id)?.name ?? null, count_date: day(count.count_date), status: count.status, notes: count.notes },
      lines: async () => (await context().db.stock_count_lines.findMany({ where: { stock_count_id: count.id }, orderBy: { id: 'asc' }, include: { inventory_items: { select: { name: true, unit: true } } } })).map((line) => ({
        id: line.id, item: line.inventory_items.name, unit: line.inventory_items.unit, system_qty: line.system_qty, counted_qty: line.counted_qty,
      })),
    });
  }

  @Put(':id') @RequirePermission(VIEW, 'warehouses.count.create')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const count = await this.find(id);
    const body = await validForm((sent) => ({ lines: required(list), ...eachOf(sent, 'lines', { id: () => required(integer), counted_qty: () => nullable(whole(0)) }) }));
    await this.records.transaction(async ({ tx }) => {
      const [now] = await tx.$queryRaw<{ status: string }[]>`select status from stock_counts where id = ${count.id} for update`;
      if (now?.status !== 'draft') throw wrong('count', 'الجرد معتمد ولا يمكن تعديله');
      for (const line of Object.values(body.lines as Record<string, { id: unknown; counted_qty?: unknown }>)) {
        const counted = line.counted_qty ?? null;
        await tx.stock_count_lines.updateMany({ where: { stock_count_id: count.id, id: idOf(line.id)! }, data: { counted_qty: counted === null ? null : Number(counted) } });
      }
    });
    return this.web.back({ success: 'تم حفظ الكميات' });
  }

  @Post(':id/approve') @RequirePermission(VIEW, 'warehouses.count.approve')
  async approve(@Res() _res: Response, @Param('id') id: string) {
    const { id: key } = await this.find(id);
    await onField('count', () => this.records.transaction(async (work) => {
      const { tx } = work;
      await tx.$queryRaw`select id from stock_counts where id = ${key} for update`;
      const count = await tx.stock_counts.findUniqueOrThrow({ where: { id: key }, include: { stock_count_lines: { orderBy: { id: 'asc' } } } });
      if (count.status !== 'draft') throw wrong('count', 'الجرد معتمد بالفعل');
      if (count.stock_count_lines.some((line) => line.counted_qty === null)) throw wrong('count', 'أدخل الكمية الفعلية لكل الأصناف قبل الاعتماد (صفر إن لم يوجد)');
      for (const line of count.stock_count_lines) {
        const difference = line.counted_qty! - line.system_qty;
        if (!difference) continue;
        const found = await tx.inventory_items.findFirst({ where: { id: line.item_id, deleted_at: null } });
        if (!found) throw wrong('count', 'صنف في الجرد تم حذفه، أنشئ جرداً جديداً');
        const item = await this.stock.lock(tx, found);
        // Applied to the stock as it is now, which keeps what moved since the count was opened.
        const target = item.quantity + difference;
        if (target < 0) throw wrong('count', `رصيد ${item.name} الحالي لا يسمح بتسوية العجز، أعد الجرد`);
        const movement = await this.stock.adjust(tx, item, target, count.warehouse_id, `تسوية جرد رقم #${count.id}`);
        await this.stock.mark(tx, movement, { type: 'adjustment', reference_type: COUNT, reference_id: count.id });
        await this.postings.counted(work, count, item, difference);
      }
      const now = this.stock.now();
      await tx.stock_counts.update({ where: { id: key }, data: { status: 'approved', approved_by: currentUser().id, approved_at: now, updated_at: now } });
    }));
    return this.web.back({ success: 'تم اعتماد الجرد وترحيل التسويات' });
  }

  private async find(id: string) {
    const count = await context().db.stock_counts.findFirst({ where: { ...this.stock.own(), id: BigInt(id) } });
    if (!count) throw new NotFound();
    return count;
  }
}
