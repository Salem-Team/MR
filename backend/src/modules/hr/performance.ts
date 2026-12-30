import type { users as Employee } from '@prisma/client';
import { context } from '../../common/context';
import { round, sum } from '../../common/numbers';
import type { TenantPrisma } from '../../prisma/databases';

/** Attendance weighs 40, appreciations 30 and few leave days 30. */
export function performanceScore(attendance: number, late: number, appreciations: number, leaveDays: number) {
  return round(Math.min(100, Math.max(0, (attendance / 100) * 40 - Math.min(late * 2, 10)) + Math.min(appreciations * 10, 30) + Math.max(0, 30 - leaveDays * 2)));
}

/** Works out one month and keeps it, as EmployeePerformance::calculateMetrics does when the file is opened. */
export async function monthPerformance(prisma: TenantPrisma, employee: Employee, year: number, month: number, now: Date) {
  const { db } = context();
  const first = new Date(Date.UTC(year, month - 1, 1));
  const next = new Date(Date.UTC(year, month, 1));
  const last = new Date(Date.UTC(year, month, 0));
  const range = { gte: first, lt: next };
  const mine = { user_id: employee.id };
  const [attendances, appreciations, leaves] = await Promise.all([
    prisma.db.attendances.findMany({ where: { ...mine, date: range }, select: { status: true, is_late: true } }),
    // Laravel leaves the company column of this table empty.
    db.appreciations.count({ where: { ...mine, deleted_at: null, award_date: range } }),
    prisma.db.leaves.findMany({ where: { ...mine, status: 'approved', OR: [{ start_date: range }, { end_date: range }] }, select: { total_days: true } }),
  ]);
  // Carbon leaves out the month's last day, then Laravel adds one.
  let weekdays = 1;
  for (let date = first; date < last; date = new Date(date.getTime() + 86_400_000)) if (![0, 6].includes(date.getUTCDay())) weekdays++;
  const late = attendances.filter((a) => a.is_late).length;
  const attendance = round((attendances.filter((a) => a.status === 'present').length / weekdays) * 100, 0);
  const leaveDays = sum(leaves.map((l) => l.total_days));
  const score = performanceScore(attendance, late, appreciations, leaveDays);

  const values = { performance_score: score, total_appreciations: appreciations, attendance_percentage: attendance, late_count: late, leave_days: leaveDays };
  const key = { user_id_year_month: { user_id: employee.id, year, month } };
  const saved = await db.employee_performance.findUnique({ where: key });
  const same = saved && Object.entries(values).every(([name, value]) => Number(saved[name as keyof typeof values]) === value);
  if (!same) await db.employee_performance.upsert({ where: key, update: { ...values, updated_at: now }, create: { ...mine, year, month, tenant_id: employee.tenant_id, ...values, created_at: now, updated_at: now } });
  return { year, month, ...values, performance_score: score.toFixed(2) };
}
