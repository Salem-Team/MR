import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { employee_shifts as Assignment, Prisma, shifts as Shift } from '@prisma/client';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { after, clockTime, date, eachOf, exists, flag, integer, list, nullable, oneOf, parseDay, required, sometimes, string, text, timeOfDay, validForm } from '../../common/fields';
import { round } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { fromOn } from '../finance/paper-form';
import { asked, flagged, whole } from '../inventory/lookups';
import { timeText } from './employees.service';
import { askedForm, HrService } from './hr.service';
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

  // Who works on a shift

  private person = (id: unknown) => BigInt(text(id));
  private employee = () => required(exists('users', { ...this.hr.company(), deleted_at: null }));
  /** An assignment with its person and its shift. */
  private async shown({ tenant_id: _, ...row }: Assignment, shift?: Shift) {
    return { ...row, user: (await this.hr.people([row.user_id]))(row.user_id), ...(shift && { shift: shiftRow(shift) }) };
  }
  private taken = (): never => { throw new ValidationError({ effective_from: ['الموظف لديه وردية أخرى في هذه الفترة'] }); };
  private period = (sent: Record<string, unknown>) => ({ effective_from: required(date), effective_to: nullable(date, after(sent.effective_from)) });

  /** The shift someone is on ends the day before, so that days already worked keep it. One that starts on that day or later is in the way. */
  @Post(':id/assign-employee') @RequirePermission('hr.shifts.edit')
  async assign(@Res() _res: Response, @Param('id') id: string) {
    const shift = await this.find(id);
    const body = await validForm((sent) => ({ user_id: this.employee(), ...this.period(sent) }));
    const [person, from, to, now] = [this.person(body.user_id), parseDay(body.effective_from)!, parseDay(body.effective_to), this.hr.now()];
    const saved = await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'users', person);
      const active = { user_id: person, is_active: true };
      if (await tx.employee_shifts.count({ where: { ...active, effective_from: { gte: from, ...(to && { lte: to }) } } })) this.taken();
      await tx.employee_shifts.updateMany({ where: { ...active, effective_from: { lt: from }, OR: [{ effective_to: null }, { effective_to: { gte: from } }] }, data: { effective_to: new Date(from.getTime() - 86_400_000), updated_at: now } });
      return tx.employee_shifts.create({ data: { ...active, shift_id: shift.id, tenant_id: shift.tenant_id, effective_from: from, effective_to: to, created_at: now, updated_at: now } });
    });
    return this.web.json({ message: 'تم تعيين الموظف للوردية بنجاح', assignment: await this.shown(saved, shift) });
  }

  @Post(':id/remove-employee') @RequirePermission('hr.shifts.edit')
  async remove(@Res() _res: Response, @Param('id') id: string) {
    const shift = await this.find(id);
    const body = await validForm({ user_id: this.employee(), end_date: nullable(date) });
    const row = await context().db.employee_shifts.findFirst({ where: { shift_id: shift.id, user_id: this.person(body.user_id), is_active: true }, orderBy: { id: 'asc' } });
    if (!row) return this.web.json({ message: 'الموظف غير مُعين لهذه الوردية' }, 404);
    await context().db.employee_shifts.update({ where: { id: row.id }, data: { effective_to: parseDay(body.end_date) ?? this.hr.today(), is_active: false, updated_at: this.hr.now() } });
    return this.web.json({ message: 'تم إلغاء تعيين الموظف من الوردية بنجاح' });
  }

  @Get(':id/available-employees')
  async available(@Res() _res: Response, @Param('id') id: string) {
    await this.find(id);
    return this.web.json(await this.prisma.db.users.findMany({
      where: { role: { in: ['admin', 'employee', 'staff'] }, status: 'active', employee_shifts: { none: { is_active: true, shifts: { deleted_at: null } } } }, orderBy: { id: 'asc' }, select: { id: true, name: true, email: true, employee_code: true },
    }));
  }

  @Get(':id/assignments')
  async assignments(@Res() _res: Response, @Param('id') id: string) {
    const shift = await this.find(id);
    const asks = await askedForm((query) => ({ start_date: nullable(date), end_date: nullable(date, fromOn(query, 'end_date', 'start_date')) }));
    const [from, to] = [parseDay(asks.start_date), parseDay(asks.end_date)];
    const rows = await context().db.employee_shifts.findMany({ where: { shift_id: shift.id, ...(from && { effective_from: { lte: to ?? from }, OR: [{ effective_to: null }, { effective_to: { gte: from } }] }) }, orderBy: { id: 'asc' } });
    return this.web.json(await Promise.all(rows.map((row) => this.shown(row))));
  }

  @Put(':id/assignments/:assignment') @RequirePermission('hr.shifts.edit')
  async reassign(@Res() _res: Response, @Param('id') id: string, @Param('assignment') assignment: string) {
    const shift = await this.find(id);
    const row = await context().db.employee_shifts.findFirst({ where: { id: BigInt(/^\d{1,18}$/.test(assignment) ? assignment : 0), shift_id: shift.id } });
    if (!row) throw new NotFound();
    const body = await validForm((sent) => ({ ...this.period(sent), is_active: sometimes(flag) }));
    const [from, to, active] = [parseDay(body.effective_from)!, parseDay(body.effective_to), body.is_active === undefined ? row.is_active : flagged(body.is_active)];
    const saved = await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'users', row.user_id);
      const other = { user_id: row.user_id, id: { not: row.id }, is_active: true, effective_from: { lte: to ?? from }, OR: [{ effective_to: null }, { effective_to: { gte: from } }] };
      if (active && (await tx.employee_shifts.count({ where: other }))) this.taken();
      return tx.employee_shifts.update({ where: { id: row.id }, data: { effective_from: from, ...(body.effective_to === undefined ? {} : { effective_to: to }), is_active: active, updated_at: this.hr.now() } });
    });
    return this.web.json({ message: 'تم تحديث تعيين الوردية بنجاح', assignment: await this.shown(saved, shift) });
  }

  @Get(':id/statistics')
  async statistics(@Res() _res: Response, @Param('id') id: string) {
    const shift = await this.find(id);
    const count = (active: object) => context().db.employee_shifts.count({ where: { shift_id: shift.id, users: { deleted_at: null, ...this.hr.company() }, ...active } });
    const [all, active] = await Promise.all([count({}), count({ is_active: true })]);
    return this.web.json({
      total_employees: all, active_employees: active, total_working_hours: round((shift.duration_minutes - shift.break_duration_minutes) / 60), shift_type: shift.shift_type, is_overnight: shift.end_time < shift.start_time,
      working_days_count: Array.isArray(shift.working_days) ? shift.working_days.length : 0,
    });
  }

  private async find(id: string): Promise<Shift> {
    const shift = await this.prisma.db.shifts.findFirst({ where: { id: BigInt(id) } });
    if (!shift) throw new NotFound();
    return shift;
  }
}
