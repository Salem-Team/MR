import { Controller, Get, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { float, round, sum } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { asked } from '../inventory/lookups';
import { HrService } from './hr.service';
import { TYPES } from './permission-requests.controller';

const DAY = 86_400_000;
const PERIODS = ['today', 'week', 'month', 'quarter', 'year'];
const GRADES: [from: number, grade: string][] = [[90, 'Excellent'], [80, 'Very Good'], [70, 'Good'], [60, 'Satisfactory']];
const LINKS = ['employees', 'attendance', 'leaves', 'permission_requests', 'departments', 'shifts', 'designations'];
const LATEST = { orderBy: [{ created_at: 'desc' as const }, { id: 'desc' as const }], take: 5 };

/** The HR overview. Laravel keeps its figures for a minute and a half; these are always of now. */
@Controller('hr')
@Screen('signed-in')
@RequirePermission('hr.dashboard.view')
export class HrDashboardController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService) {}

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
    const user = currentUser();
    const { db } = context();
    const period = PERIODS.includes(asked('period')) ? asked('period') : null;
    const unit = asked('department_id') ? BigInt(/^\d{1,18}/.exec(asked('department_id'))?.[0] ?? 0) : null;
    const today = this.hr.today();
    const start = this.startOf(period, today);
    const month = this.startOf('month', today)!;
    const made = start ? { created_at: { gte: start } } : {};
    // Requests and performance carry no company of their own, so their people decide.
    const people = await db.users.findMany({ where: { ...this.hr.company(), ...(unit && { department_id: unit, deleted_at: null }) }, select: { id: true, name: true, status: true, employee_code: true, department_id: true, created_at: true, deleted_at: true } });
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
    return this.web.page('HR/Dashboard', {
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
          user_id: one.id, name: one.name, department: departments.find((place) => place.id === one.department_id)?.name ?? 'بدون قسم', score, grade: GRADES.find(([from]) => score >= from)?.[1] ?? 'Needs Improvement',
          attendance_score: row.attendance_percentage, appreciation_score: row.total_appreciations,
        }] : [];
      }),
      departments, current_user: { id: user.id, name: (await this.hr.people([user.id]))(user.id)?.name, role: user.role, is_admin: true }, quick_links_can: Object.fromEntries(LINKS.map((name) => [name, user.can(`hr.${name}.view`)])), filters: { period, department_id: unit },
    });
  }
}
