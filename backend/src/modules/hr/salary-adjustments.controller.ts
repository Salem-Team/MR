import { randomUUID } from 'node:crypto';
import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import type { Prisma, salary_adjustment_requests as Adjustment } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, every, integer, nullable, oneOf, plainForm, positive, required, string, text } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { float } from '../../common/numbers';
import { pageOf, paginate } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { mustBeAllowed } from '../finance/paper-form';
import { awaitsManager, contactOf, HrService, hrMayAct, inRange, managerMayAct, OWN_REQUEST, PENDING, refuse, REJECTED, Tx, WAITS_FOR_MANAGER } from './hr.service';
import { monthIndex, PayrollService } from './payroll.service';
import { LOCKED } from './salary-books.service';

const HOME = '/hr/salary-adjustments';
const APPROVE = 'hr.salary_adjustment.approve';
const TYPES: Record<string, string> = { addition: 'إضافة', deduction: 'خصم' };
const DECIDED = 'تم البت في الطلب';
/** A month so many months later. */
const later = (year: number, month: number, by: number) => { const index = monthIndex(year, month) + by - 1; return { year: Math.floor(index / 12), month: (index % 12) + 1 }; };

/** Additions to a month's salary and deductions from it. The parts of a deduction over several months are answered together. */
@Controller('hr/salary-adjustments')
@Screen('signed-in')
@RequirePermission('hr.salary_adjustment.view')
export class SalaryAdjustmentsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly payroll: PayrollService, private readonly notifications: NotificationsService) {}

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const approves = user.can(APPROVE);
    const where = user.seesAllSalaries ? {} : { OR: [{ user_id: user.id }, { users_salary_adjustment_requests_user_idTousers: { manager_id: user.id, deleted_at: null } }] };
    const { salary_adjustment_requests: requests, salaries } = this.prisma.db;
    const [total, rows, employees] = await Promise.all([requests.count({ where }), requests.findMany({ where, orderBy: { id: 'desc' }, skip: (pageOf(req) - 1) * 20, take: 20 }), this.targets()]);
    const people = rows.map((row) => row.user_id);
    const [owner, closed] = await Promise.all([this.hr.owners(people), salaries.findMany({ where: { user_id: { in: people }, status: { in: LOCKED } }, select: { user_id: true, year: true, month: true } })]);
    const isClosed = (row: Adjustment) => closed.some((s) => s.user_id === row.user_id && s.year === row.year && s.month === row.month);
    return this.web.page('HR/SalaryAdjustments/Index', { requests: paginate(req, rows.map((row) => {
      const person = owner(row.user_id);
      const sees = user.seesSalaryOf(row.user_id);
      return {
        id: row.id, user: person && contactOf(person), type: row.type, amount: Number(row.amount), month: row.month, year: row.year, reason: row.reason, status: row.status, awaits_manager: awaitsManager(row, person), rejection_reason: row.rejection_reason,
        can_manager_act: managerMayAct(row, person), can_hr_act: approves && sees && hrMayAct(row, person), installment: row.group_id !== null, original: row.original_month ? `${row.original_month}/${row.original_year}` : null,
        can_postpone: approves && row.type === 'deduction' && row.status !== 'rejected' && !user.isBarredFrom(row.user_id) && sees && !isClosed(row),
      };
    }), total, 20), employees: employees.map(({ id, name, employee_code: code }) => ({ id, name, employee_code: code })), can: { create: user.can('hr.salary_adjustment.create') } });
  }

  /** Whom someone may ask for: themselves and their team, or anyone for those who see all salaries. */
  private targets = (id?: bigint) => {
    const user = currentUser();
    return context().db.users.findMany({ where: { tenant_id: user.tenantId, deleted_at: null, status: { in: ['active', 'on_leave'] }, ...(id === undefined ? {} : { id }), ...(user.seesAllSalaries ? {} : { OR: [{ id: user.id }, { manager_id: user.id }] }) }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true, manager_id: true } });
  };

  @Post() @RequirePermission('hr.salary_adjustment.view', 'hr.salary_adjustment.create')
  async store(@Res() _res: Response) {
    const body = await plainForm({
      user_id: required(integer), type: required(oneOf(...Object.keys(TYPES))), amount: required(every(amount(-Infinity, 9_999_999), positive)),
      month: required(inRange(1, 12)), year: required(inRange(2020, 2100)), reason: required(string(1000)), months: nullable(inRange(1, 24)),
    });
    const user = currentUser();
    const parts = body.type === 'deduction' ? Number(text(body.months) || 1) : 1;
    const piastres = Math.round(float(body.amount) * 100);
    if (piastres < parts) throw new ValidationError({ months: ['المبلغ أصغر من أن يُقسم على هذا العدد'] });
    const [target] = await this.targets(BigInt(text(body.user_id)));
    if (!target) throw new Refused();
    const now = this.hr.now();
    const share = Math.floor(piastres / parts);
    const group = parts > 1 ? randomUUID() : null;
    // A manager who asks for one of their own team has agreed already.
    const agreed = target.manager_id === user.id && target.id !== user.id ? { manager_approved_by: user.id, manager_approved_at: now } : {};
    const row = await this.hr.transaction(async (tx) => {
      let last: Adjustment;
      for (let part = 0; part < parts; part++) {
        last = await this.prisma.within(tx).salary_adjustment_requests.create({ data: {
          user_id: target.id, created_by: user.id, type: text(body.type), reason: text(body.reason), status: PENDING, group_id: group, ...agreed, ...later(Number(text(body.year)), Number(text(body.month)), part),
          // The last part takes what the division leaves.
          amount: (part === parts - 1 ? piastres - share * (parts - 1) : share) / 100, created_at: now, updated_at: now,
        } });
      }
      return last!;
    });
    await this.tellNext(row);
    return this.web.back({ success: 'تم إرسال الطلب' });
  }

  private tellNext = (row: Adjustment) => this.hr.tellNext(row, APPROVE, `طلب ${TYPES[row.type]} على الراتب`, (name) => `طلب ${TYPES[row.type]} للموظف ${name} بانتظار اعتمادك`, HOME, true);
  private async tellOwner(row: Adjustment, title: string) {
    if (await this.hr.owner(row.user_id)) await this.notifications.send([row.user_id], { type: 'info', title, message: `طلب ${TYPES[row.type]} على راتب ${row.month}/${row.year}`, path: HOME, label: 'عرض', literal: true });
  }

  private async find(id: bigint): Promise<Adjustment> {
    const row = await this.prisma.db.salary_adjustment_requests.findFirst({ where: { id } });
    if (!row) throw new NotFound();
    return row;
  }
  /** All parts of the request, held until the transaction ends. */
  private async held(tx: Tx, { id, group_id: group }: Adjustment): Promise<Adjustment[]> {
    await (group === null ? tx.$queryRaw`select id from salary_adjustment_requests where id = ${id} for update` : tx.$queryRaw`select id from salary_adjustment_requests where group_id = ${group} order by id for update`);
    return this.prisma.within(tx).salary_adjustment_requests.findMany({ where: group === null ? { id } : { group_id: group }, orderBy: [{ year: 'asc' }, { month: 'asc' }, { id: 'asc' }] });
  }
  private change = (tx: Tx, rows: Adjustment[], data: Prisma.salary_adjustment_requestsUncheckedUpdateManyInput) =>
    tx.salary_adjustment_requests.updateMany({ where: { id: { in: rows.filter((row) => row.status === PENDING).map((row) => row.id) } }, data: { ...data, updated_at: this.hr.now() } });
  private async mustBeManager(row: Adjustment) { if (!managerMayAct(row, await this.hr.owner(row.user_id))) throw new Refused(); }
  private mustSeeSalary(row: Adjustment) {
    if (currentUser().isBarredFrom(row.user_id)) throw new Refused(OWN_REQUEST);
    if (!currentUser().seesAllSalaries) throw new Refused();
  }
  private async mustBeOpen(rows: Adjustment[]) {
    if (rows.some((row) => row.status !== PENDING)) refuse(DECIDED);
    const owner = await this.hr.owner(rows[0]!.user_id);
    if (rows.some((row) => awaitsManager(row, owner))) refuse(WAITS_FOR_MANAGER);
  }

  private async passOn(row: Adjustment) {
    if (row.status !== PENDING) refuse(DECIDED);
    await this.mustBeManager(row);
    const now = this.hr.now();
    await this.hr.transaction(async (tx) => {
      const rows = await this.held(tx, row);
      if (rows.every((part) => part.status !== PENDING)) refuse(DECIDED);
      await this.change(tx, rows, { manager_approved_by: currentUser().id, manager_approved_at: now });
    });
    await this.tellNext({ ...row, manager_approved_at: now });
  }

  private async approve(row: Adjustment) {
    this.mustSeeSalary(row);
    await this.hr.transaction(async (tx) => {
      const rows = await this.held(tx, row);
      await this.mustBeOpen(rows);
      const salaries = [];
      for (const part of rows) {
        const salary = await this.payroll.locked(tx, part.user_id, part.year, part.month);
        if (salary && LOCKED.includes(salary.status)) refuse('راتب هذا الشهر معتمد بالفعل، ارفع الطلب على شهر لاحق');
        salaries.push(salary);
      }
      await this.change(tx, rows, { status: 'approved', approved_by: currentUser().id, approved_at: this.hr.now() });
      for (const salary of salaries) await this.payroll.refresh(tx, salary, `اعتماد طلب إضافة/خصم رقم ${row.id}`);
    });
    await this.tellOwner(row, 'تم اعتماد الطلب');
  }

  @Post('bulk-approve')
  approveMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.salary_adjustment_requests.findFirst({ where: { id } }), async (row) => {
      if (managerMayAct(row, await this.hr.owner(row.user_id))) return this.passOn(row);
      mustBeAllowed(APPROVE);
      return this.approve(row);
    }, { group: (row) => row.group_id });
  }
  @Post('bulk-reject')
  rejectMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.salary_adjustment_requests.findFirst({ where: { id } }), async (row) => {
      if (managerMayAct(row, await this.hr.owner(row.user_id))) return this.turnDown(row);
      mustBeAllowed(APPROVE);
      return this.refuse(row);
    }, { ...REJECTED, group: (row) => row.group_id });
  }

  @Post(':id/manager-approve')
  managerApprove(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.passOn(await this.find(BigInt(id))); return 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية'; });
  }

  @Post(':id/manager-reject')
  async managerReject(@Res() _res: Response, @Param('id') id: string) {
    await this.turnDown(await this.find(BigInt(id)));
    return this.web.back({ success: 'تم رفض الطلب' });
  }
  private async turnDown(row: Adjustment) {
    const { rejection_reason: reason } = await plainForm({ rejection_reason: required(string(500)) });
    await this.mustBeManager(row);
    await this.reject(row, text(reason), 'تم رفض الطلب من المدير المباشر');
  }

  private async reject(row: Adjustment, reason: string, title: string) {
    await this.hr.transaction(async (tx) => this.change(tx, await this.held(tx, row), { status: 'rejected', approved_by: currentUser().id, approved_at: this.hr.now(), rejection_reason: reason }));
    await this.tellOwner(row, title);
  }

  @Post(':id/approve') @RequirePermission('hr.salary_adjustment.view', APPROVE)
  approveOne(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.approve(await this.find(BigInt(id))); return 'تم اعتماد الطلب وسيدخل في راتب الشهر'; });
  }

  @Post(':id/reject') @RequirePermission('hr.salary_adjustment.view', APPROVE)
  async rejectOne(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    return this.hr.told(async () => { await this.refuse(row); return 'تم رفض الطلب'; });
  }
  private async refuse(row: Adjustment) {
    this.mustSeeSalary(row);
    const { rejection_reason: reason } = await plainForm({ rejection_reason: required(string(500)) });
    await this.mustBeOpen([row]);
    await this.reject(row, text(reason), 'تم رفض الطلب');
  }

  /** Moves a deduction that was not taken yet to the first open month after its last part. */
  @Post(':id/postpone') @RequirePermission('hr.salary_adjustment.view', APPROVE)
  async postpone(@Res() _res: Response, @Param('id') id: string) {
    const asked = await this.find(BigInt(id));
    this.mustSeeSalary(asked);
    if (asked.type !== 'deduction') throw new NotFound(NOT_FOUND_MESSAGE);
    return this.hr.told(() => this.hr.transaction(async (tx) => {
      const rows = await this.held(tx, asked);
      const row = rows.find((part) => part.id === asked.id)!;
      if (row.status === 'rejected') refuse('الطلب مرفوض');
      const from = await this.payroll.locked(tx, row.user_id, row.year, row.month);
      if (from && LOCKED.includes(from.status)) refuse('راتب هذا الشهر معتمد بالفعل');
      let to = rows.at(-1)! as { year: number; month: number };
      let salary;
      do {
        to = later(to.year, to.month, 1);
        salary = await this.payroll.locked(tx, row.user_id, to.year, to.month);
      } while (salary && LOCKED.includes(salary.status));
      await tx.salary_adjustment_requests.update({ where: { id: row.id }, data: { ...to, original_month: row.original_month ?? row.month, original_year: row.original_year ?? row.year, updated_at: this.hr.now() } });
      if (row.status === 'approved') for (const changed of [from, salary]) await this.payroll.refresh(tx, changed, `ترحيل خصم رقم ${row.id}`);
      return `تم ترحيل الخصم إلى ${to.month}/${to.year}`;
    }));
  }
}
