import { randomBytes } from 'node:crypto';
import { Controller, Get, Logger, Param, Post, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { every, exists, integer, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { PublicFiles } from '../../common/public-files';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { asked } from '../inventory/lookups';
import { timeText } from './employees.service';
import { askedForm, HrService } from './hr.service';
import { gradeOf } from './performance';
import { TYPES } from './permission-requests.controller';

const DAY = 86_400_000;
const PERIODS = ['today', 'week', 'month', 'quarter', 'year'];
const LINKS = ['employees', 'attendance', 'leaves', 'permission_requests', 'departments', 'shifts', 'designations'];
const LATEST = { orderBy: [{ created_at: 'desc' as const }, { id: 'desc' as const }], take: 5 };

/** The HR overview. Laravel keeps its figures for a minute and a half; these are always of now. */
@Controller('hr')
@Screen('signed-in')
@RequirePermission('hr.dashboard.view')
export class HrDashboardController {
  private readonly log = new Logger('Hr');

  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly files: PublicFiles) {}

  private startOf(period: string | null, today: Date): Date | null {
    const [year, month] = [today.getUTCFullYear(), today.getUTCMonth()];
    switch (period) {
      case 'today': return today;
      case 'week': return new Date(today.getTime() - ((today.getUTCDay() + 1) % 7) * DAY);
      case 'month': return new Date(Date.UTC(year, month, 1));
      case 'quarter': return new Date(Date.UTC(year, month - (month % 3), 1));
      case 'year': return new Date(Date.UTC(year, 0, 1));
      default: return null;
    }
  }

  @Get()
  async index(@Res() _res: Response) {
    const period = PERIODS.includes(asked('period')) ? asked('period') : null;
    const unit = this.unit();
    return this.web.page('HR/Dashboard', { ...(await this.figures(period, unit)), filters: { period, department_id: unit } });
  }
  private unit = () => (asked('department_id') ? BigInt(/^\d{1,18}/.exec(asked('department_id'))?.[0] ?? 0) : null);

  private async figures(period: string | null, unit: bigint | null) {
    const user = currentUser();
    const { db } = context();
    const today = this.hr.today();
    const start = this.startOf(period, today);
    const month = this.startOf('month', today)!;
    const made = start ? { created_at: { gte: start } } : {};
    // Requests and performance carry no company of their own, so their people decide.
    const people = await db.users.findMany({ where: { ...this.hr.company(), ...(unit && { department_id: unit, deleted_at: null }) }, select: { id: true, name: true, email: true, phone: true, status: true, employee_code: true, department_id: true, created_at: true, deleted_at: true } });
    const theirs = { user_id: { in: people.map((one) => one.id) } };
    const ofUnit = unit ? theirs : {};
    const requests = { ...theirs, deleted_at: null };
    const { attendances, leaves } = this.prisma.db;
    const { permission_requests: permissions } = db;
    const now = { ...ofUnit, date: today };
    const first = start ?? month;
    const [present, late, early, counted, came, pendingLeaves, approvedLeaves, takenLeaves, pendingRequests, approvedRequests, lastLeaves, lastRequests, best, departments] = await Promise.all([
      attendances.count({ where: { ...now, check_in: { not: null } } }), attendances.count({ where: { ...now, is_late: true } }), attendances.count({ where: { ...now, is_early_leave: true } }),
      attendances.count({ where: { ...ofUnit, date: { gte: first, lte: today } } }), attendances.count({ where: { ...ofUnit, date: { gte: first, lte: today }, check_in: { not: null } } }),
      leaves.count({ where: { ...ofUnit, ...made, status: 'pending' } }), leaves.count({ where: { AND: [made, { created_at: { gte: month } }], ...ofUnit, status: 'approved' } }),
      leaves.findMany({ where: { ...ofUnit, created_at: { gte: start ?? this.startOf('year', today)! }, status: 'approved' }, select: { total_days: true } }),
      permissions.count({ where: { ...requests, ...made, status: 'pending' } }), permissions.count({ where: { AND: [made, { created_at: { gte: today, lt: new Date(today.getTime() + DAY) } }], ...requests, status: 'approved' } }),
      leaves.findMany({ where: ofUnit, ...LATEST }), permissions.findMany({ where: requests, ...LATEST }),
      this.prisma.db.employee_performance.findMany({ where: { ...ofUnit, year: first.getUTCFullYear(), month: first.getUTCMonth() + 1 }, orderBy: [{ performance_score: 'desc' }, { id: 'asc' }], take: 5 }), this.prisma.db.departments.findMany({ select: { id: true, name: true }, orderBy: { id: 'asc' } }),
    ]);
    const staff = people.filter((one) => one.employee_code !== null && !one.deleted_at);
    const active = staff.filter((one) => one.status === 'active').length;
    const person = (id: bigint) => people.find((one) => one.id === id && !one.deleted_at);
    const who = (id: bigint) => person(id)?.name ?? 'مستخدم';
    const daysText = (days: number) => (days === 1 ? 'يوم واحد' : days === 2 ? 'يومين' : `${days} أيام`);
    return {
      employee_stats: { total: staff.length, active, inactive: staff.filter((one) => one.status === 'inactive').length, new_this_month: staff.filter((one) => one.created_at && one.created_at >= month).length },
      attendance_stats: { today_present: present, today_absent: Math.max(0, active - present), today_late: late, today_early_leave: early, attendance_rate: counted ? round((came / counted) * 100) : 0 },
      leave_stats: { pending: pendingLeaves, approved_this_month: approvedLeaves, total_days_taken: sum(takenLeaves.map((leave) => leave.total_days)) },
      permission_stats: { pending: pendingRequests, approved_today: approvedRequests },
      recent_activities: [
        ...lastLeaves.map((row) => ({ type: 'leave', message: `طلب ${who(row.user_id)} إجازة لمدة ${daysText(Math.trunc(float(row.total_days)))}`, status: row.status, created_at: row.created_at })),
        ...lastRequests.map((row) => ({ type: 'permission', message: `قدّم ${who(row.user_id)} طلب ${TYPES[row.type] ?? row.type}`, status: row.status, created_at: row.created_at })),
      ].sort((a, b) => (b.created_at?.getTime() ?? 0) - (a.created_at?.getTime() ?? 0)),
      top_performers: best.flatMap((row) => {
        const one = person(row.user_id);
        const score = float(row.performance_score);
        return one ? [{
          user_id: one.id, name: one.name, employee_code: one.employee_code, email: one.email, phone: one.phone, department: departments.find((place) => place.id === one.department_id)?.name ?? 'بدون قسم', score, grade: gradeOf(score),
          attendance_score: row.attendance_percentage, appreciation_score: row.total_appreciations,
        }] : [];
      }),
      departments, current_user: { id: user.id, name: (await this.hr.people([user.id]))(user.id)?.name, role: user.role, is_admin: true }, quick_links_can: Object.fromEntries(LINKS.map((name) => [name, user.can(`hr.${name}.view`)])),
    };
  }

  // The same figures without the screen

  private async askedFigures(otherwise: string | null = null) {
    await askedForm({ period: nullable(string(), oneOf(...PERIODS)), department_id: nullable(every(integer, exists('departments', this.hr.company()))) });
    return this.figures(asked('period') || otherwise, this.unit());
  }
  @Get('dashboard-data')
  async data(@Res() _res: Response) { return this.web.json({ success: true, data: await this.askedFigures() }); }

  @Get('statistics')
  async statistics(@Res() _res: Response) {
    const { employee_stats: employees, attendance_stats: attendance, leave_stats: leaves, permission_stats: permissions } = await this.askedFigures('month');
    return this.web.json({ success: true, statistics: { employees, attendance, leaves, permissions } });
  }
  @Get('recent-activities')
  async recent(@Res() _res: Response) { return this.web.json({ success: true, activities: (await this.figures(null, this.unit())).recent_activities }); }
  @Get('top-performers')
  async best(@Res() _res: Response) { return this.web.json({ success: true, top_performers: (await this.figures(asked('period') || 'month', this.unit())).top_performers }); }

  /** Laravel only notes that a report was asked for: the address it answers with opens nothing. Reports are made at /hr/reports/export. */
  @Post('export-report') @RequirePermission('hr.reports.view')
  async exportReport(@Res() _res: Response) {
    const body = await validForm({
      type: required(string(), oneOf('attendance', 'leaves', 'permissions', 'performance')), period: nullable(string(), oneOf('week', 'month', 'quarter', 'year')), department_id: nullable(every(integer, exists('departments', this.hr.company()))), format: nullable(string(), oneOf('csv', 'excel', 'pdf')),
    });
    this.log.log(`User ${currentUser().id} asked for a report: ${text(body.type)}`);
    return this.web.json({ success: true, message: 'Report export initiated', download_url: `/hr/reports/download/${randomBytes(7).toString('hex').slice(0, 13)}` });
  }

  /** What went wrong stays in the log. */
  private async checked(good: string, bad: string, work: () => Promise<unknown>) {
    try { await work(); return { status: 'healthy', message: good }; } catch (error) { this.log.error(error instanceof Error ? error.stack : String(error)); return { status: 'error', message: bad }; }
  }
  @Get('health-check')
  async health(@Res() _res: Response) {
    const probe = `hr/health-check-${randomBytes(8).toString('hex')}.txt`;
    const checks = {
      database: await this.checked('Database connection successful', 'Database connection failed', () => context().db.$queryRaw`select 1`),
      file_storage: await this.checked('File storage working', 'File storage error', async () => { await this.files.put(probe, Buffer.from('Health check test')); await this.files.read(probe); await this.files.remove(probe); }),
      services: await this.checked('All services operational', 'Service error', () => this.figures(null, null)),
    };
    return this.web.json({ success: true, overall_status: Object.values(checks).every((check) => check.status === 'healthy') ? 'healthy' : 'warning', checks, timestamp: this.hr.now() });
  }

  /** What HR keeps of one person. */
  @Get('user/:id/data') @RequirePermission('hr.employees.view')
  async person(@Res() _res: Response, @Param('id') id: string) {
    const { db } = context();
    const person = await this.prisma.db.users.findFirst({ where: { id: BigInt(id) }, select: { id: true, name: true, email: true, employee_code: true, joining_date: true, status: true } });
    if (!person) throw new NotFound();
    const [month, mine] = [this.startOf('month', this.hr.today())!, { user_id: person.id }];
    const next = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 1));
    const [card, days, balances, leaves, requests, performance] = await Promise.all([
      this.hr.cards([person.id]), this.prisma.db.attendances.findMany({ where: { ...mine, date: { gte: month, lt: next } } }), db.leave_balances.findMany({ where: { ...mine, year: month.getUTCFullYear() }, orderBy: { id: 'asc' }, include: { leave_types: true } }),
      this.prisma.db.leaves.findMany({ where: mine, ...LATEST, omit: { tenant_id: true, deleted_at: true } }), db.permission_requests.findMany({ where: { ...mine, deleted_at: null }, ...LATEST, omit: { tenant_id: true, deleted_at: true } }),
      this.prisma.db.employee_performance.findFirst({ where: { ...mine, year: month.getUTCFullYear(), month: month.getUTCMonth() + 1 }, omit: { tenant_id: true } }),
    ]);
    const count = (is: (day: (typeof days)[number]) => boolean) => days.filter(is).length;
    return this.web.json({ success: true, data: {
      user: { ...person, department: card(person.id)?.department?.name ?? 'N/A', designation: card(person.id)?.designation?.name ?? 'N/A' },
      attendance_summary: {
        total_days: days.length, present_days: count((day) => day.check_in !== null), absent_days: count((day) => day.check_in === null), late_days: count((day) => day.is_late), early_leave_days: count((day) => day.is_early_leave),
        total_hours: sum(days.map((day) => day.total_hours)), overtime_hours: sum(days.map((day) => day.overtime_minutes)) / 60,
      },
      leave_balance: balances.map(({ leave_types: type, ...row }) => ({ ...row, leave_type: type })), recent_leaves: leaves,
      recent_permissions: requests.map((row) => ({ ...row, start_time: timeText(row.start_time), end_time: timeText(row.end_time) })), performance,
    } });
  }
}
