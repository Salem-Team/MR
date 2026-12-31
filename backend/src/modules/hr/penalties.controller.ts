import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { penalties as Penalty, penalty_types as PenaltyType } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, Check, date, every, flag, integer, nullable, oneOf, parseDay, required, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { float } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { askedFilters } from '../finance/paper-form';
import { askedId, flagged } from '../inventory/lookups';
import { HrService, PENDING, refuse, Tx, upToToday } from './hr.service';
import { LOCKED } from './salary-books.service';

const [VIEW, MANAGE] = ['hr.penalties.view', 'hr.penalties.manage'];
const LARGEST = 9_999_999;

/** Penalties on an employee's record, and the deduction one may ask for. The deduction is approved like any other. */
@Controller('hr/penalties')
@Screen('signed-in')
@RequirePermission(VIEW)
export class PenaltiesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly notifications: NotificationsService) {}

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    await askedFilters({ user_id: nullable(integer), penalty_type_id: nullable(integer) });
    const [person, type] = [askedId('user_id'), askedId('penalty_type_id')];
    const where = { ...(person && { user_id: person }), ...(type && { penalty_type_id: type }) };
    const perPage = perPageOf(req, 20);
    const { penalties, penalty_types: types, salary_adjustment_requests: adjustments } = this.prisma.db;
    const [total, rows, kinds, uses, employees] = await Promise.all([
      penalties.count({ where }), penalties.findMany({ where, orderBy: [{ penalty_date: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), types.findMany({ orderBy: { id: 'asc' } }),
      penalties.groupBy({ by: ['penalty_type_id'], _count: true }), this.employees(),
    ]);
    const [owner, asked] = await Promise.all([
      this.hr.owners(rows.flatMap((row) => [row.user_id, ...(row.created_by === null ? [] : [row.created_by])]), true), adjustments.findMany({ where: { id: { in: rows.flatMap((row) => row.salary_adjustment_request_id ?? []) } } }),
    ]);
    return this.web.page('HR/Penalties/Index', {
      penalties: paginate(req, rows.map((row) => {
        const subject = owner(row.user_id);
        const deduction = asked.find((one) => one.id === row.salary_adjustment_request_id);
        const sees = subject && (user.seesSalaryOf(subject.id) || subject.manager_id === user.id);
        return {
          id: row.id, user: subject && { id: subject.id, name: subject.name, employee_code: subject.employee_code }, type: kinds.find((kind) => kind.id === row.penalty_type_id)?.name ?? null, date: dayText(row.penalty_date), reason: row.reason,
          created_by: (row.created_by && owner(row.created_by)?.name) || null, deduction: sees && deduction ? float(deduction.amount) : null, deduction_status: deduction?.status ?? null, deduction_month: deduction ? `${deduction.month}/${deduction.year}` : null,
        };
      }), total, perPage),
      types: kinds.map((kind) => ({ ...kind, default_deduction: kind.default_deduction && float(kind.default_deduction), penalties_count: uses.find((use) => use.penalty_type_id === kind.id)?._count ?? 0 })),
      employees: employees.map(({ id, name, employee_code: code }) => ({ id, name, employee_code: code })), filters: filtersOf(req, ['user_id', 'penalty_type_id']), can: { manage: user.can(MANAGE), deduct: user.seesAllSalaries },
    });
  }

  /** Nobody signs a penalty on themselves. */
  private employees = () => {
    const { id, tenantId } = currentUser();
    return context().db.users.findMany({ where: { tenant_id: tenantId, deleted_at: null, status: 'active', role: { not: 'client' }, id: { not: id } }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true, manager_id: true } });
  };

  @Post() @RequirePermission(VIEW, MANAGE)
  async store(@Res() _res: Response) {
    const user = currentUser();
    const [employees, types] = await Promise.all([this.employees(), this.prisma.db.penalty_types.findMany({ where: { is_active: true } })]);
    const among = (rows: { id: bigint }[]) => every(integer, oneOf(...rows.map((row) => String(row.id))));
    const body = await validForm({
      user_id: required(among(employees)), penalty_type_id: required(among(types)), penalty_date: required(every(date, upToToday(this.hr.today()))), reason: required(string(1000)), deduction: nullable(amount(0, LARGEST)),
    });
    const sum = float(body.deduction ?? 0);
    if (sum > 0 && !user.seesAllSalaries) throw new ValidationError({ deduction: ['الخصم لمن يرى رواتب الموظفين فقط'] });
    const person = employees.find((one) => String(one.id) === text(body.user_id))!;
    const type = types.find((one) => String(one.id) === text(body.penalty_type_id))!;
    const [day, reason, now] = [parseDay(body.penalty_date)!, text(body.reason), this.hr.now()];
    const deduction = await this.hr.transaction(async (tx) => {
      const { penalties, salary_adjustment_requests: adjustments } = this.prisma.within(tx);
      const { id } = await penalties.create({ data: { user_id: person.id, penalty_type_id: type.id, penalty_date: day, reason, created_by: user.id, created_at: now, updated_at: now } });
      if (sum <= 0) return null;
      const row = await adjustments.create({ data: {
        user_id: person.id, created_by: user.id, type: 'deduction', amount: sum, ...(await this.openMonth(tx, person.id, day)), status: PENDING, reason: `عقوبة: ${type.name} - ${reason}`, created_at: now, updated_at: now,
        // The direct manager who signs the penalty has agreed to its deduction.
        ...(person.manager_id === user.id && { manager_approved_by: user.id, manager_approved_at: now }),
      } });
      await tx.penalties.update({ where: { id }, data: { salary_adjustment_request_id: row.id } });
      return row;
    });
    if (deduction) await this.hr.tellNext(deduction, 'hr.salary_adjustment.approve', 'خصم عقوبة على الراتب', (name) => `خصم عقوبة للموظف ${name} بانتظار اعتمادك`, '/hr/salary-adjustments', true);
    await this.notifications.send([person.id], { type: 'warning', title: 'عقوبة في سجلك', message: `${type.name}: ${reason}`, path: null, label: null });
    return this.web.back({ success: deduction ? 'تم تسجيل العقوبة وإرسال الخصم للاعتماد' : 'تم تسجيل العقوبة' });
  }

  /** The first month from the penalty's day whose salary is still open. */
  private async openMonth(tx: Tx, userId: bigint, from: Date) {
    for (let month = new Date(Date.UTC(from.getUTCFullYear(), from.getUTCMonth(), 1)); ; month = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 1))) {
      const at = { year: month.getUTCFullYear(), month: month.getUTCMonth() + 1 };
      if (!(await this.prisma.within(tx).salaries.count({ where: { user_id: userId, ...at, status: { in: LOCKED } } }))) return at;
    }
  }

  @Delete(':id') @RequirePermission(VIEW, MANAGE)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row: Penalty | null = await this.prisma.db.penalties.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    if (row.user_id === currentUser().id) throw new Refused('لا يمكنك حذف عقوبتك');
    return this.hr.told(() => this.hr.transaction(async (tx) => {
      const now = this.hr.now();
      if (row.salary_adjustment_request_id !== null) {
        await this.hr.hold(tx, 'salary_adjustment_requests', row.salary_adjustment_request_id);
        const deduction = await this.prisma.within(tx).salary_adjustment_requests.findFirst({ where: { id: row.salary_adjustment_request_id } });
        if (deduction?.status === 'approved') refuse('خصم هذه العقوبة معتمد على الراتب، فلا يمكن حذفها');
        if (deduction?.status === PENDING) await tx.salary_adjustment_requests.update({ where: { id: deduction.id }, data: { status: 'rejected', approved_by: currentUser().id, approved_at: now, rejection_reason: 'أُلغيت العقوبة', updated_at: now } });
      }
      await tx.penalties.update({ where: { id: row.id }, data: { deleted_at: now, updated_at: now } });
      return 'تم حذف العقوبة';
    }));
  }

  private async typeForm(id?: bigint) {
    const free: Check = async (value) => ((await context().db.penalty_types.count({ where: { name: text(value), tenant_id: currentUser().tenantId, ...(id && { id: { not: id } }) } })) ? 'هذا النوع موجود' : null);
    const body = await validForm({ name: required(every(string(255), free)), default_deduction: nullable(amount(0, LARGEST)), is_active: required(flag) });
    return { name: text(body.name), ...(body.default_deduction === undefined ? {} : { default_deduction: body.default_deduction === null ? null : text(body.default_deduction) }), is_active: flagged(body.is_active), updated_at: this.hr.now() };
  }
  private async findType(id: string): Promise<PenaltyType> {
    const type = await this.prisma.db.penalty_types.findFirst({ where: { id: BigInt(id) } });
    if (!type) throw new NotFound();
    return type;
  }

  @Post('types') @RequirePermission(VIEW, MANAGE)
  async storeType(@Res() _res: Response) {
    const data = await this.typeForm();
    await this.prisma.db.penalty_types.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.back({ success: 'تم إضافة نوع العقوبة' });
  }

  @Put('types/:id') @RequirePermission(VIEW, MANAGE)
  async updateType(@Res() _res: Response, @Param('id') id: string) {
    const type = await this.findType(id);
    await this.prisma.db.penalty_types.update({ where: { id: type.id }, data: await this.typeForm(type.id) });
    return this.web.back({ success: 'تم تحديث نوع العقوبة' });
  }

  @Delete('types/:id') @RequirePermission(VIEW, MANAGE)
  async destroyType(@Res() _res: Response, @Param('id') id: string) {
    const type = await this.findType(id);
    if (await context().db.penalties.count({ where: { penalty_type_id: type.id } })) return this.web.back({ error: 'النوع مستخدم في عقوبات مسجلة. أوقفه بدلاً من حذفه' });
    await this.prisma.db.penalty_types.delete({ where: { id: type.id } });
    return this.web.back({ success: 'تم حذف نوع العقوبة' });
  }
}
