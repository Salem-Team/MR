import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import type { overtime_requests as Overtime, users as Employee } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { plainForm, required, string, text } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { float, round } from '../../common/numbers';
import { pageOf, paginate } from '../../common/paginate';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { mustBeAllowed } from '../finance/paper-form';
import { AttendanceService } from './attendance.service';
import { awaitsManager, contactOf, HrService, hrMayAct, inRange, managerMayAct, OWN_REQUEST, PENDING, refuse, REJECTED, Tx, WAITS_FOR_MANAGER } from './hr.service';
import { PayrollService } from './payroll.service';

const HOME = '/hr/overtime';
const DECIDED = 'تم البت في الطلب';

/** One request a month for each person, gathered from attendance. */
@Controller('hr/overtime')
@Screen('signed-in')
@RequirePermission('hr.overtime.view')
export class OvertimeController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly attendance: AttendanceService, private readonly payroll: PayrollService, private readonly notifications: NotificationsService) {}

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const approves = user.can('hr.overtime.approve');
    const where = user.seesAllSalaries ? {} : { OR: [{ user_id: user.id }, { users_overtime_requests_user_idTousers: { manager_id: user.id, deleted_at: null } }] };
    const { overtime_requests: requests } = this.prisma.db;
    const [total, rows] = await Promise.all([requests.count({ where }), requests.findMany({ where, orderBy: [{ year: 'desc' }, { month: 'desc' }, { user_id: 'asc' }], skip: (pageOf(req) - 1) * 20, take: 20 })]);
    const owner = await this.hr.owners(rows.map((row) => row.user_id));
    return this.web.page('HR/Overtime/Index', { requests: paginate(req, rows.map((row) => {
      const person = owner(row.user_id);
      const sees = user.seesSalaryOf(row.user_id);
      return {
        id: row.id, user: person && contactOf(person), month: row.month, year: row.year, minutes: row.minutes, hour_rate: sees ? Number(row.hour_rate) : null, amount: sees ? Number(row.amount) : null,
        status: row.status, awaits_manager: awaitsManager(row, person), rejection_reason: row.rejection_reason, can_manager_act: managerMayAct(row, person), can_hr_act: approves && sees && hrMayAct(row, person),
      };
    }), total, 20), can: { generate: approves && user.seesAllSalaries } });
  }

  /** The hour's price from the settings, or else the pay over the month's days and the shift's hours. */
  private async hourRate(tx: Tx, employee: Employee, year: number, month: number) {
    const fixed = float(await setting('hr.basic_hour_rate'));
    if (fixed > 0) return fixed;
    const hours = ((await this.attendance.shiftOn(tx, employee.id, new Date(Date.UTC(year, month, 0))))?.duration_minutes || 480) / 60;
    if (employee.pay_type === 'daily') return float(employee.salary) / hours;
    const salary = await this.prisma.within(tx).salaries.findFirst({ where: { user_id: employee.id, year, month }, select: { base_salary: true } });
    return float(salary?.base_salary ?? employee.salary) / Math.max(1, Math.trunc(float(await setting('hr.salary_day_divisor')))) / hours;
  }

  /** Gathers the month's overtime. Running it again changes only the requests nobody has answered yet. */
  @Post('generate') @RequirePermission('hr.overtime.view', 'hr.overtime.approve')
  async generate(@Res() _res: Response) {
    if (!currentUser().seesAllSalaries) throw new Refused();
    const body = await plainForm({ month: required(inRange(1, 12)), year: required(inRange(2020, 2100)) });
    const [year, month] = [Number(text(body.year)), Number(text(body.month))];
    if (this.hr.now() < new Date(Date.UTC(year, month, 0))) return this.web.back({ error: 'الشهر لم ينته بعد' });
    const now = this.hr.now();
    const created = await this.hr.transaction(async (tx) => {
      // Two runs at once would both find nothing and both add the month.
      await tx.$queryRaw`select pg_advisory_xact_lock(hashtext(${`overtime:${currentUser().tenantId ?? 0}:${year}-${month}`}))::text`;
      const db = this.prisma.within(tx);
      // By the hour, all hours are in the basic pay already.
      const people = await db.users.findMany({ where: { pay_type: { not: 'hourly' } } });
      const ids = { in: people.map((person) => person.id) };
      const [worked, old] = await Promise.all([
        db.attendances.groupBy({ by: ['user_id'], where: { user_id: ids, overtime_minutes: { gt: 0 }, date: { gte: new Date(Date.UTC(year, month - 1, 1)), lt: new Date(Date.UTC(year, month, 1)) } }, _sum: { overtime_minutes: true }, orderBy: { user_id: 'asc' } }),
        db.overtime_requests.findMany({ where: { user_id: ids, year, month } }),
      ]);
      const open = (row: Overtime) => row.status === PENDING && !row.manager_approved_at;
      await db.overtime_requests.deleteMany({ where: { id: { in: old.filter((row) => open(row) && !worked.some((w) => w.user_id === row.user_id)).map((row) => row.id) } } });
      const added: Overtime[] = [];
      for (const { user_id: userId, _sum: { overtime_minutes: minutes } } of worked) {
        const row = old.find((o) => o.user_id === userId);
        if (row && !open(row)) continue;
        const rate = await this.hourRate(tx, people.find((person) => person.id === userId)!, year, month);
        const values = { minutes: minutes!, hour_rate: round(rate), amount: round((minutes! / 60) * rate), updated_at: now };
        if (row) await db.overtime_requests.update({ where: { id: row.id }, data: values });
        else added.push(await db.overtime_requests.create({ data: { ...values, user_id: userId, year, month, status: PENDING, created_at: now } }));
      }
      return added;
    });
    for (const row of created) await this.tellNext(row);
    return this.web.back({ success: `تم تجميع الإضافي، طلبات جديدة: ${created.length}` });
  }

  private tellNext = (row: Overtime) => this.hr.tellNext(row, 'hr.overtime.approve', 'ساعات إضافية', (name) => `إضافي ${row.month}/${row.year} للموظف ${name} بانتظار اعتمادك`, HOME, true);
  private async tellOwner(row: Overtime, title: string) {
    if (await this.hr.owner(row.user_id)) await this.notifications.send([row.user_id], { type: 'info', title, message: `الساعات الإضافية لشهر ${row.month}/${row.year}`, path: HOME, label: 'عرض', literal: true });
  }

  private async find(id: bigint, tx: Tx = context().db): Promise<Overtime> {
    const row = await this.prisma.within(tx).overtime_requests.findFirst({ where: { id } });
    if (!row) throw new NotFound();
    return row;
  }

  private async mustBeManager(row: Overtime) { if (!managerMayAct(row, await this.hr.owner(row.user_id))) throw new Refused(); }

  /** Answers a request and works the month's waiting salary out again, both or neither. */
  private decide = (id: bigint, status: 'approved' | 'rejected', reason: string | null, check: (row: Overtime) => Promise<void>) => this.hr.transaction(async (tx) => {
    await this.hr.hold(tx, 'overtime_requests', id);
    const row = await this.find(id, tx);
    await check(row);
    const salary = await this.payroll.locked(tx, row.user_id, row.year, row.month);
    if (status === 'approved' && salary && ['approved', 'paid'].includes(salary.status)) refuse('راتب هذا الشهر معتمد بالفعل');
    const now = this.hr.now();
    await tx.overtime_requests.update({ where: { id }, data: { status, approved_by: currentUser().id, approved_at: now, ...(status === 'rejected' ? { rejection_reason: reason } : {}), updated_at: now } });
    await this.payroll.refresh(tx, salary);
    return row;
  });

  private async mustBeHr(row: Overtime) {
    if (currentUser().isBarredFrom(row.user_id)) throw new Refused(OWN_REQUEST);
    if (!currentUser().seesAllSalaries) throw new Refused();
    if (row.status !== PENDING) refuse(DECIDED);
    if (awaitsManager(row, await this.hr.owner(row.user_id))) refuse(WAITS_FOR_MANAGER);
  }

  private async passOn(id: bigint) {
    const row = await this.find(id);
    if (row.status !== PENDING) refuse(DECIDED);
    await this.mustBeManager(row);
    const now = this.hr.now();
    await this.tellNext(await this.prisma.db.overtime_requests.update({ where: { id }, data: { manager_approved_by: currentUser().id, manager_approved_at: now, updated_at: now } }));
  }

  private async approve(id: bigint) {
    await this.mustBeHr(await this.find(id));
    await this.tellOwner(await this.decide(id, 'approved', null, (row) => this.mustBeHr(row)), 'تم اعتماد الإضافي');
  }

  @Post('bulk-approve')
  approveMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.overtime_requests.findFirst({ where: { id } }), async (row) => {
      if (managerMayAct(row, await this.hr.owner(row.user_id))) return this.passOn(row.id);
      mustBeAllowed('hr.overtime.approve');
      return this.approve(row.id);
    });
  }
  @Post('bulk-reject')
  rejectMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.overtime_requests.findFirst({ where: { id } }), async (row) => {
      if (managerMayAct(row, await this.hr.owner(row.user_id))) return this.turnDown(row.id);
      mustBeAllowed('hr.overtime.approve');
      return this.refuse(row.id);
    }, REJECTED);
  }

  @Post(':id/manager-approve')
  managerApprove(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.passOn(BigInt(id)); return 'تمت موافقة المدير وأُرسل الطلب للموارد البشرية'; });
  }

  @Post(':id/manager-reject')
  async managerReject(@Res() _res: Response, @Param('id') id: string) {
    await this.turnDown(BigInt(id));
    return this.web.back({ success: 'تم رفض الطلب' });
  }
  private async turnDown(id: bigint) {
    await this.find(id);
    const { rejection_reason: reason } = await plainForm({ rejection_reason: required(string(500)) });
    await this.tellOwner(await this.decide(id, 'rejected', text(reason), (row) => this.mustBeManager(row)), 'تم رفض الإضافي من المدير المباشر');
  }

  @Post(':id/approve') @RequirePermission('hr.overtime.view', 'hr.overtime.approve')
  approveOne(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.approve(BigInt(id)); return 'تم اعتماد الإضافي وسيدخل في راتب الشهر'; });
  }

  @Post(':id/reject') @RequirePermission('hr.overtime.view', 'hr.overtime.approve')
  reject(@Res() _res: Response, @Param('id') id: string) {
    return this.hr.told(async () => { await this.refuse(BigInt(id)); return 'تم رفض الطلب'; });
  }
  private async refuse(id: bigint) {
    const row = await this.find(id);
    if (currentUser().isBarredFrom(row.user_id)) throw new Refused(OWN_REQUEST);
    if (!currentUser().seesAllSalaries) throw new Refused();
    const { rejection_reason: reason } = await plainForm({ rejection_reason: required(string(500)) });
    await this.tellOwner(await this.decide(row.id, 'rejected', text(reason), (held) => this.mustBeHr(held)), 'تم رفض الإضافي');
  }
}
