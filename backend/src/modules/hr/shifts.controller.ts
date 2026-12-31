import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, shifts as Shift } from '@prisma/client';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { clockTime, eachOf, flag, integer, list, nullable, oneOf, required, sometimes, string, text, timeOfDay, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked, flagged, whole } from '../inventory/lookups';
import { timeText } from './employees.service';
import { HrService } from './hr.service';
import { stay } from './stay';

const OPENED = ['hr.shifts.view', 'hr.shifts.create', 'hr.shifts.edit'];
const WEEK = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
const DAY = 1440;
/** Minutes from one time to the other, which may be on the next day. */
const length = (from: Date, to: Date) => (Math.round((to.getTime() - from.getTime()) / 60_000) + DAY) % DAY;

export const shiftRow = ({ start_time: start, end_time: end, break_start_time: rest, break_end_time: back, deleted_at: _, ...shift }: Shift) =>
  ({ ...shift, start_time: timeText(start), end_time: timeText(end), break_start_time: timeText(rest), break_end_time: timeText(back) });

@Controller('hr/shifts')
@Screen('signed-in')
@RequirePermission('hr.shifts.view')
export class ShiftsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService) {}

  @Get() @OpenedByHrSettings(...OPENED)
  async index(@Res() _res: Response) {
    const { req } = web();
    const perPage = perPageOf(req);
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const where: Prisma.shiftsWhereInput = {
      ...(asked('search') ? { OR: [{ name: like }, { name_ar: like }] } : {}), ...(asked('shift_type') ? { shift_type: asked('shift_type') } : {}), ...(asked('is_active') ? { is_active: asked('is_active') === 'true' } : {}),
    };
    const { shifts } = this.prisma.db;
    const [total, rows] = await Promise.all([shifts.count({ where }), shifts.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage })]);
    const people = await context().db.employee_shifts.groupBy({ by: ['shift_id'], where: { shift_id: { in: rows.map((row) => row.id) }, is_active: true, users: { deleted_at: null } }, _count: true });
    return this.web.page('HR/Shifts/Index', {
      shifts: paginate(req, rows.map((row) => ({ ...shiftRow(row), active_employees_count: people.find((p) => p.shift_id === row.id)?._count ?? 0 })), total, perPage),
      filters: filtersOf(req, ['search', 'shift_type', 'is_active']),
    });
  }

  @Get('create') @RequirePermission('hr.shifts.view', 'hr.shifts.create') @OpenedByHrSettings(...OPENED)
  create(@Res() _res: Response) { return this.web.page('HR/Shifts/Create', {}); }

  @Get(':id') @OpenedByHrSettings(...OPENED)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const { tenant_id: _, updated_at: __, ...shift } = shiftRow(await this.find(id));
    return this.web.page('HR/Shifts/Show', { shift });
  }

  @Get(':id/edit') @RequirePermission('hr.shifts.view', 'hr.shifts.edit') @OpenedByHrSettings(...OPENED)
  async edit(@Res() _res: Response, @Param('id') id: string) { return this.web.page('HR/Shifts/Edit', { shift: shiftRow(await this.find(id)) }); }

  /** A length that was left empty is worked out from the times of the same form. */
  private async form() {
    const minutes = nullable(async (value, label) => (await integer(value, label)) ?? whole(0)(value, label));
    const body = await validForm((sent) => ({
      name: required(string(255)), name_ar: nullable(string(255)), shift_type: required(oneOf('regular', 'night', 'flexible', 'split')), start_time: required(clockTime(true)), end_time: required(clockTime(true)), duration_minutes: minutes,
      break_start_time: nullable(clockTime(true)), break_end_time: nullable(clockTime(true)), break_duration_minutes: minutes, working_days: nullable(list), ...eachOf(sent, 'working_days', { '': () => sometimes(oneOf(...WEEK)) }),
      color: nullable(string(7)), description: nullable(string()), is_active: sometimes(flag),
    }));
    const [start, end, rest, back] = [timeOfDay(body.start_time)!, timeOfDay(body.end_time)!, timeOfDay(body.break_start_time), timeOfDay(body.break_end_time)];
    const words = Object.fromEntries(['name_ar', 'description'].filter((name) => body[name] !== undefined).map((name) => [name, text(body[name]) || null]));
    return {
      name: text(body.name), ...words, shift_type: text(body.shift_type), start_time: start, end_time: end, duration_minutes: Number(text(body.duration_minutes)) || length(start, end), break_start_time: rest, break_end_time: back,
      break_duration_minutes: Number(text(body.break_duration_minutes)) || (rest && back ? length(rest, back) : 0), ...(text(body.color) ? { color: text(body.color) } : {}), ...(body.is_active === undefined ? {} : { is_active: flagged(body.is_active) }),
      ...(body.working_days === undefined ? {} : { working_days: body.working_days === null ? Prisma.DbNull : Object.values(body.working_days).map(text) }),
    };
  }

  @Post() @RequirePermission('hr.shifts.view', 'hr.shifts.create') @OpenedByHrSettings(...OPENED)
  async store(@Res() _res: Response) {
    const now = this.hr.now();
    const { id } = await this.prisma.db.shifts.create({ data: { ...(await this.form()), created_at: now, updated_at: now } });
    return this.web.redirect(stay(`/hr/shifts/${id}`), { success: 'تم إنشاء الوردية بنجاح' });
  }

  @Put(':id') @RequirePermission('hr.shifts.view', 'hr.shifts.edit') @OpenedByHrSettings(...OPENED)
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  @Patch(':id') @RequirePermission('hr.shifts.view', 'hr.shifts.edit') @OpenedByHrSettings(...OPENED)
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const shift = await this.find(id);
    await this.prisma.db.shifts.update({ where: { id: shift.id }, data: { ...(await this.form()), updated_at: this.hr.now() } });
    return this.web.redirect(stay(`/hr/shifts/${id}`), { success: 'تم تحديث الوردية بنجاح' });
  }

  @Delete(':id') @RequirePermission('hr.shifts.view', 'hr.shifts.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const shift = await this.find(id);
    if (await context().db.employee_shifts.count({ where: { shift_id: shift.id, is_active: true } })) return this.web.redirect(stay(`/hr/shifts/${id}`), { error: 'لا يمكن حذف الوردية لوجود موظفين مُعينين عليها' });
    const now = this.hr.now();
    await this.prisma.db.shifts.update({ where: { id: shift.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(stay('/hr/shifts'), { success: 'تم حذف الوردية بنجاح' });
  }

  private async find(id: string): Promise<Shift> {
    const shift = await this.prisma.db.shifts.findFirst({ where: { id: BigInt(id) } });
    if (!shift) throw new NotFound();
    return shift;
  }
}
