import { Controller, Get, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { Check, integer, nullable, parseDay, text } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { Cell, writeCsv } from '../../common/sheets';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { askedFilters } from '../finance/paper-form';
import { asked, askedId } from '../inventory/lookups';
import { timeText } from './employees.service';
import { HrService, ROSTER } from './hr.service';
import { PayrollService } from './payroll.service';
import { TYPES as PERMISSIONS } from './permission-requests.controller';
import { STAGES } from './recruitment.controller';
import { SalaryBooksService } from './salary-books.service';

const DAY = 86_400_000;
const PAGE = 20;
const REPORTS: Record<string, string> = {
  employees: 'الموظفين والتعيينات', headcount: 'توزيع الموظفين', attendance: 'الحضور والتأخير والغياب', site_hours: 'ساعات مواقع العمل', leaves: 'الإجازات', leave_balances: 'أرصدة الإجازات', short_leaves: 'الإجازات القصيرة', permissions: 'الأذونات', overtime: 'الساعات الإضافية',
  salaries: 'الرواتب', salary_cost: 'تكلفة المشاريع ومراكز التكلفة', advances: 'السلف والأقساط', adjustments: 'الإضافات والخصومات', insurance: 'التأمينات', openings: 'الوظائف المطلوبة', applicants: 'المتقدمين للوظائف', appraisals: 'تقييم الأداء', awards: 'الحوافز والتقدير',
  training: 'التدريب', penalties: 'الجزاءات',
};
/** Of amounts: they need the permission to see all salaries as well. */
const MONEY = ['salaries', 'salary_cost', 'advances', 'adjustments', 'insurance'];
const STATUS: Record<string, string> = {
  pending: 'قيد الانتظار', approved: 'معتمد', rejected: 'مرفوض', cancelled: 'ملغي', paid: 'مصروف', hr_approved: 'معتمد من الموارد البشرية', disbursed: 'مصروفة', repaid: 'مسددة', completed: 'مكتمل', active: 'نشط', inactive: 'غير نشط', suspended: 'موقوف', on_leave: 'في إجازة',
  terminated: 'منتهي الخدمة', open: 'مفتوحة', closed: 'مغلقة', new: 'جديد', screening: 'فرز', interview: 'مقابلة', offer: 'عرض', hired: 'تم التعيين',
};
const SHORT: Record<string, string> = { half_day: 'نصف يوم', early_leave: 'انصراف مبكر', late_arrival: 'حضور متأخر', other: 'أخرى' };
const WHO = { code: 'الكود', employee: 'الموظف', department: 'القسم' };
const CAME = ['present', 'late', 'half_day'];

type Columns = Record<string, string>;
type Row = Record<string, unknown>;
const label = (status: string | null) => STATUS[status ?? ''] ?? status ?? '';
const day = (date: Date | null) => date && dayText(date);
const monthText = ({ year, month }: { year: number; month: number }) => `${year}-${String(month).padStart(2, '0')}`;
const titled = (row?: { name: string; name_ar: string | null } | null) => row?.name_ar ?? row?.name ?? null;
/** The rows of each key together, in the order the keys first came. */
function grouped<T, K>(rows: T[], key: (row: T) => K): [K, T[]][] {
  const groups = new Map<K, T[]>();
  for (const row of rows) groups.set(key(row), [...(groups.get(key(row)) ?? []), row]);
  return [...groups];
}
const byText = (key: string) => (a: Row, b: Row) => { const [x, y] = [text(a[key]), text(b[key])]; return x < y ? -1 : x > y ? 1 : 0; };
const byDay: Check = (value, name) => (/^\d{4}-\d{2}-\d{2}$/.test(text(value)) && parseDay(value) ? null : `صيغة ${name} غير صحيحة.`);

/** shortcut: every report is worked out whole and then cut into pages, read the heavy ones page by page once their tables are large. */
@Controller('hr/reports')
@Screen('signed-in')
@RequirePermission('hr.reports.view')
export class HrReportsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly payroll: PayrollService, private readonly books: SalaryBooksService) {}

  private seesMoney = () => currentUser().seesAllSalaries && !currentUser().isMoneyBlind;
  private roster = () => { const { branchScope } = currentUser(); return { ...ROSTER, ...(branchScope === null ? {} : { branch_id: branchScope }) }; };

  private async chosen() {
    await askedFilters({ from: nullable(byDay), to: nullable(byDay), department_id: nullable(integer), employee_id: nullable(integer) });
    const report = asked('report') in REPORTS ? asked('report') : 'employees';
    const money = this.seesMoney();
    if (MONEY.includes(report) && !money) throw new Refused();
    return { report, money, built: await this.build(report, money) };
  }

  @Get('export')
  async file(@Res() _res: Response) {
    const { report, built: [columns, rows] } = await this.chosen();
    return this.web.download(`hr-${report}-${dayText(this.hr.now()).replaceAll('-', '')}.csv`, 'text/csv; charset=UTF-8', Buffer.from(writeCsv(Object.values(columns), rows.map((row) => Object.keys(columns).map((key) => row[key] ?? '') as Cell[]))));
  }

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { report, money, built: [columns, rows] } = await this.chosen();
    const byName = [{ name: 'asc' as const }, { id: 'asc' as const }];
    return this.web.page('HR/Reports/Index', {
      report, reports: Object.fromEntries(Object.entries(REPORTS).filter(([key]) => money || !MONEY.includes(key))), columns: Object.entries(columns).flatMap((column) => (column[0] === 'employee' ? [column, ['phone', 'الموبايل'] as const] : [column])).map(([key, title]) => ({ title, key, sortable: false })),
      rows: paginate(req, rows.slice((pageOf(req) - 1) * PAGE, pageOf(req) * PAGE), rows.length, PAGE), filters: filtersOf(req, ['from', 'to', 'department_id', 'employee_id']),
      options: { departments: await this.prisma.db.departments.findMany({ select: { id: true, name: true }, orderBy: byName }), employees: await this.prisma.db.users.findMany({ where: this.roster(), select: { id: true, name: true, employee_code: true }, orderBy: byName }) },
    });
  }

  private async build(report: string, money: boolean): Promise<[Columns, Row[]]> {
    const { db } = this.prisma;
    // Balances, permissions, short leaves and advances often carry no company of their own, so their people decide.
    const { db: every } = context();
    const [from, to, unit, one] = [parseDay(asked('from')), parseDay(asked('to')), askedId('department_id'), askedId('employee_id')];
    const span = { ...(from && { gte: from }), ...(to && { lt: new Date(to.getTime() + DAY) }) };
    const months = (at: Date) => ({ year: at.getUTCFullYear(), month: at.getUTCMonth() + 1 });
    /** For what belongs to a month rather than a day. */
    const inMonths = { AND: [
      ...(from ? [{ OR: [{ year: { gt: months(from).year } }, { year: months(from).year, month: { gte: months(from).month } }] }] : []), ...(to ? [{ OR: [{ year: { lt: months(to).year } }, { year: months(to).year, month: { lte: months(to).month } }] }] : []),
    ] };
    const latestMonth = [{ year: 'desc' as const }, { month: 'desc' as const }, { id: 'asc' as const }];

    const people = await db.users.findMany({ where: { ...this.roster(), ...(unit === null ? {} : { department_id: unit }), ...(one === null ? {} : { id: one }) }, orderBy: [{ name: 'asc' }, { id: 'asc' }] });
    const [units, titles] = await Promise.all([db.departments.findMany({ select: { id: true, name: true } }), every.designations.findMany({ where: { id: { in: people.flatMap((person) => person.designation_id ?? []) } }, select: { id: true, name: true, name_ar: true } })]);
    const found = new Map(people.map((person) => [person.id, person]));
    const names = new Map(units.map((row) => [row.id, row.name]));
    const department = (id: bigint | null) => (id && names.get(id)) || null;
    const designation = (id: bigint | null) => { const title = titles.find((row) => row.id === id); return title?.name_ar || title?.name || null; };
    const who = (id: bigint) => { const person = found.get(id)!; return { code: person.employee_code, employee: person.name, department: department(person.department_id), email: person.email, phone: person.phone }; };
    const theirs = { user_id: { in: [...found.keys()] } };
    const rowsOf = <T extends { user_id: bigint }>(rows: T[], more: (row: T) => Row) => rows.map((row) => ({ ...who(row.user_id), ...more(row) }));

    switch (report) {
      case 'headcount':
        return [{ department: 'القسم', designation: 'المسمى', status: 'الحالة', count: 'العدد' }, grouped(people, (p) => `${p.department_id}|${p.designation_id}|${p.status}`).map(([, [first, ...rest]]) => (
          { department: department(first!.department_id), designation: designation(first!.designation_id), status: label(first!.status), count: rest.length + 1 })).sort(byText('department'))];

      case 'attendance': {
        const rows = await db.attendances.findMany({ where: { ...theirs, date: span }, orderBy: { id: 'asc' } });
        return [{ ...WHO, present: 'أيام الحضور', late: 'مرات التأخير', late_minutes: 'دقائق التأخير', early: 'انصراف مبكر', absent: 'أيام الغياب', leave: 'أيام الإجازة', hours: 'الساعات' }, grouped(rows, (row) => row.user_id).map(([id, days]) => ({
          ...who(id), present: days.filter((d) => d.check_in || CAME.includes(d.status)).length, late: days.filter((d) => d.is_late).length, late_minutes: Math.trunc(sum(days.map((d) => d.late_minutes))), early: days.filter((d) => d.is_early_leave).length,
          absent: days.filter((d) => d.status === 'absent').length, leave: days.filter((d) => d.status === 'on_leave').length, hours: round(sum(days.map((d) => d.total_hours)) / 60),
        })).sort(byText('employee'))];
      }

      case 'site_hours': {
        const [rows, sites] = await Promise.all([db.attendances.findMany({ where: { ...theirs, date: span, total_hours: { gt: 0 } }, orderBy: { id: 'asc' }, select: { user_id: true, total_hours: true } }), context().db.work_sites.findMany({ where: this.hr.company() })]);
        const projects = await db.projects.findMany({ where: { id: { in: sites.flatMap((site) => site.project_id ?? []) } }, select: { id: true, name: true } });
        return [{ site: 'موقع العمل', project: 'المشروع', employees: 'عدد الموظفين', days: 'أيام العمل', hours: 'الساعات' }, grouped(rows, (row) => found.get(row.user_id)!.work_site_id).map(([id, days]) => {
          const site = sites.find((row) => row.id === id);
          return { site: site?.name ?? 'بدون موقع', project: projects.find((row) => row.id === site?.project_id)?.name ?? null, employees: new Set(days.map((d) => d.user_id)).size, days: days.length, hours: round(sum(days.map((d) => d.total_hours)) / 60) };
        }).sort((a, b) => b.hours - a.hours)];
      }

      case 'leaves': {
        const [types, rows] = await Promise.all([db.leave_types.findMany(), db.leaves.findMany({ where: { ...theirs, ...(from && { end_date: { gte: from } }), ...(to && { start_date: { lte: to } }) }, orderBy: [{ start_date: 'desc' }, { id: 'asc' }] })]);
        return [{ ...WHO, type: 'النوع', start: 'من', end: 'إلى', days: 'الأيام', status: 'الحالة' }, rowsOf(rows, (row) => ({ type: titled(types.find((type) => type.id === row.leave_type_id)), start: day(row.start_date), end: day(row.end_date), days: float(row.total_days), status: label(row.status) }))];
      }

      case 'leave_balances': {
        const types = await db.leave_types.findMany();
        const rows = await every.leave_balances.findMany({ where: { ...theirs, year: (to ?? this.hr.today()).getUTCFullYear(), leave_type_id: { in: types.map((type) => type.id) } }, orderBy: [{ user_id: 'asc' }, { id: 'asc' }] });
        return [{ ...WHO, type: 'النوع', year: 'السنة', allocated: 'المخصص', used: 'المستخدم', remaining: 'المتبقي', carried: 'المرحّل' }, rowsOf(rows, (row) => (
          { type: titled(types.find((type) => type.id === row.leave_type_id)), year: row.year, allocated: float(row.total_allocated), used: float(row.used), remaining: float(row.remaining), carried: float(row.carried_forward) }))];
      }

      case 'short_leaves':
        return [{ ...WHO, date: 'التاريخ', type: 'النوع', start: 'من', end: 'إلى', minutes: 'الدقائق', status: 'الحالة' }, rowsOf(await every.short_leave_requests.findMany({ where: { ...theirs, deleted_at: null, date: span }, orderBy: [{ date: 'desc' }, { id: 'asc' }] }), (row) => (
          { date: day(row.date), type: SHORT[row.type] ?? row.type, start: timeText(row.start_time)?.slice(0, 5) ?? '', end: timeText(row.end_time)?.slice(0, 5) ?? '', minutes: row.duration_minutes ?? 0, status: label(row.status) }))];

      case 'permissions':
        return [{ ...WHO, type: 'النوع', title: 'العنوان', start: 'من', end: 'إلى', status: 'الحالة' }, rowsOf(await every.permission_requests.findMany({ where: { ...theirs, deleted_at: null, ...((from || to) && { start_date: span }) }, orderBy: [{ start_date: { sort: 'desc', nulls: 'first' } }, { id: 'asc' }] }), (row) => (
          { type: PERMISSIONS[row.type] ?? row.type, title: row.title, start: day(row.start_date), end: day(row.end_date), status: label(row.status) }))];

      case 'overtime':
        return [{ ...WHO, period: 'الشهر', hours: 'الساعات', ...(money && { amount: 'المبلغ' }), status: 'الحالة' }, rowsOf(await db.overtime_requests.findMany({ where: { ...theirs, ...inMonths }, orderBy: latestMonth }), (row) => (
          { period: monthText(row), hours: round(row.minutes / 60), status: label(row.status), ...(money && { amount: float(row.amount) }) }))];

      case 'salaries':
        return [{ ...WHO, period: 'الشهر', base: 'الأساسي', bonuses: 'الإضافات', overtime: 'الإضافي', deductions: 'الخصومات', net: 'الصافي', employer: 'تأمينات الشركة', status: 'الحالة' }, rowsOf(await db.salaries.findMany({ where: { ...theirs, ...inMonths }, orderBy: latestMonth }), (row) => ({
          period: monthText(row), base: float(row.base_salary), bonuses: float(row.bonuses), overtime: float(row.overtime), deductions: float(row.deductions), net: float(row.net_salary), employer: float(row.employer_insurance), status: label(row.status),
        }))];

      case 'salary_cost': {
        const totals = new Map<bigint | null, { amount: number; posted: number; users: Set<bigint> }>();
        for (const salary of await db.salaries.findMany({ where: { ...theirs, ...inMonths, status: { not: 'cancelled' } }, orderBy: { id: 'asc' } })) {
          const { posted, split } = await this.books.centersOf(salary);
          for (const [center, part] of split) {
            const total = totals.get(center) ?? { amount: 0, posted: 0, users: new Set<bigint>() };
            totals.set(center, { amount: total.amount + part, posted: total.posted + (posted ? part : 0), users: total.users.add(salary.user_id) });
          }
        }
        const centers = await db.cost_centers.findMany({ where: { id: { in: [...totals.keys()].filter((id) => id !== null) } }, select: { id: true, name: true } });
        return [{ center: 'المشروع / مركز التكلفة', employees: 'عدد الموظفين', amount: 'التكلفة', posted: 'منها مرحّل بقيود' }, [...totals].map(([id, total]) => (
          { center: centers.find((row) => row.id === id)?.name ?? 'بدون مركز تكلفة', employees: total.users.size, amount: round(total.amount), posted: round(total.posted) })).sort((a, b) => b.amount - a.amount)];
      }

      case 'advances': {
        const rows = await every.salary_advance_requests.findMany({ where: { ...theirs, deleted_at: null, created_at: span }, orderBy: [{ created_at: 'desc' }, { id: 'asc' }], include: { _count: { select: { salary_advance_postponements: { where: { status: 'approved' } } } } } });
        return [{ ...WHO, date: 'تاريخ الطلب', amount: 'المبلغ', months: 'عدد الأقساط', installment: 'القسط الشهري', remaining: 'المتبقي', postponed: 'مرات التأجيل', status: 'الحالة' }, rowsOf(rows, (row) => ({
          date: day(row.created_at), amount: float(row.amount), months: row.repayment_type === 'installments' ? row.installment_months ?? 0 : 1, installment: float(row.monthly_deduction), remaining: float(row.remaining_balance), postponed: row._count.salary_advance_postponements, status: label(row.status),
        }))];
      }

      case 'adjustments':
        return [{ ...WHO, period: 'الشهر', type: 'النوع', amount: 'المبلغ', reason: 'السبب', status: 'الحالة' }, rowsOf(await db.salary_adjustment_requests.findMany({ where: { ...theirs, ...inMonths }, orderBy: latestMonth }), (row) => (
          { period: monthText(row), type: ({ addition: 'إضافة', bonus: 'إضافة', deduction: 'خصم' } as Record<string, string>)[row.type] ?? row.type, amount: float(row.amount), reason: row.reason, status: label(row.status) }))];

      case 'insurance': {
        const at = to ?? this.hr.today();
        const monthEnd = new Date(Date.UTC(at.getUTCFullYear(), at.getUTCMonth() + 1, 0));
        return [{ ...WHO, social_number: 'الرقم التأميني', wage: 'الأجر التأميني', social_employee: 'اجتماعي - الموظف', social_employer: 'اجتماعي - الشركة', medical_employee: 'طبي - الموظف', medical_employer: 'طبي - الشركة' },
          await Promise.all(people.filter((p) => p.status !== 'terminated' && (p.social_insured || p.medical_insured)).map(async (p) => {
            // The person's name keeps its place: the shares have a total under the same word.
            const { employee: _, ...shares } = await this.payroll.insuranceShares(p, monthEnd);
            return { ...who(p.id), social_number: p.social_insurance_number, wage: p.social_insured ? float(p.social_insurable_wage) : null, ...shares };
          }))];
      }

      case 'openings': {
        const rows = await db.job_openings.findMany({ where: { created_at: span, ...(unit === null ? {} : { department_id: unit }) }, orderBy: { id: 'desc' } });
        const [counts, everyUnit] = await Promise.all([db.job_applicants.groupBy({ by: ['job_opening_id', 'status'], where: { job_opening_id: { in: rows.map((row) => row.id) } }, _count: true }), context().db.departments.findMany({ where: this.hr.company(), select: { id: true, name: true } })]);
        return [{ title: 'الوظيفة', department: 'القسم', status: 'الحالة', total: 'المتقدمين', ...Object.fromEntries(STAGES.map((stage) => [stage, label(stage)])) }, rows.map((row) => {
          const own = counts.filter((count) => count.job_opening_id === row.id);
          return { title: row.title, department: everyUnit.find((place) => place.id === row.department_id)?.name ?? null, status: label(row.status), total: sum(own.map((count) => count._count)), ...Object.fromEntries(STAGES.map((stage) => [stage, own.find((count) => count.status === stage)?._count ?? 0])) };
        })];
      }

      case 'applicants': {
        const openings = await db.job_openings.findMany({ where: unit === null ? {} : { department_id: unit }, select: { id: true, title: true } });
        const rows = await db.job_applicants.findMany({ where: { created_at: span, ...(unit === null ? {} : { job_opening_id: { in: openings.map((row) => row.id) } }) }, orderBy: { id: 'desc' } });
        return [{ name: 'المتقدم', opening: 'الوظيفة', phone: 'الهاتف', experience: 'سنوات الخبرة', status: 'الحالة', date: 'تاريخ التقديم' }, rows.map((row) => (
          { name: row.name, opening: openings.find((opening) => opening.id === row.job_opening_id)?.title ?? null, phone: row.phone, experience: row.experience_years, status: label(row.status), date: day(row.created_at) }))];
      }

      case 'appraisals':
        return [{ ...WHO, period: 'الشهر', score: 'درجة الأداء', attendance: 'نسبة الحضور %', late: 'مرات التأخير', leave_days: 'أيام الإجازة', feedback: 'رأي المدير' }, rowsOf(await db.employee_performance.findMany({ where: { ...theirs, ...inMonths }, orderBy: latestMonth }), (row) => (
          { period: monthText(row), score: float(row.performance_score), attendance: row.attendance_percentage, late: row.late_count, leave_days: row.leave_days, feedback: row.manager_feedback }))];

      case 'awards': {
        // Laravel leaves the company of an award empty.
        const [types, rows] = await Promise.all([db.award_types.findMany(), context().db.appreciations.findMany({ where: { ...theirs, deleted_at: null, award_date: span }, orderBy: [{ award_date: 'desc' }, { id: 'asc' }] })]);
        return [{ ...WHO, date: 'التاريخ', award: 'التقدير', type: 'النوع', ...(money && { value: 'القيمة' }) }, rowsOf(rows, (row) => ({ date: day(row.award_date), award: row.award_name, type: titled(types.find((type) => type.id === row.award_type_id)), ...(money && { value: float(row.value) }) }))];
      }

      case 'training': {
        // A course that was deleted keeps its history.
        const courses = new Map((await context().db.training_courses.findMany({ where: { ...this.hr.company(), starts_on: span } })).map((course) => [course.id, course]));
        const rows = await db.training_nominations.findMany({ where: { ...theirs, training_course_id: { in: [...courses.keys()] } }, orderBy: { id: 'desc' } });
        return [{ ...WHO, course: 'الدورة', provider: 'الجهة', start: 'تبدأ', end: 'تنتهي', ...(money && { cost: 'التكلفة للفرد' }), status: 'حالة الترشيح' }, rowsOf(rows, (row) => {
          const course = courses.get(row.training_course_id)!;
          return { course: course.title, provider: course.provider, start: day(course.starts_on), end: day(course.ends_on), status: label(row.status), ...(money && { cost: float(course.cost_per_person) }) };
        })];
      }

      case 'penalties': {
        const [types, rows] = await Promise.all([db.penalty_types.findMany(), db.penalties.findMany({ where: { ...theirs, penalty_date: span }, orderBy: [{ penalty_date: 'desc' }, { id: 'asc' }] })]);
        return [{ ...WHO, date: 'التاريخ', type: 'نوع الجزاء', reason: 'السبب' }, rowsOf(rows, (row) => ({ date: day(row.penalty_date), type: types.find((type) => type.id === row.penalty_type_id)?.name ?? null, reason: row.reason }))];
      }

      default: {
        const joined = people.filter((p) => (!from || (p.joining_date && p.joining_date >= from)) && (!to || (p.joining_date && p.joining_date <= to)));
        return [{ ...WHO, designation: 'المسمى', status: 'الحالة', joined: 'تاريخ التعيين', left: 'تاريخ انتهاء الخدمة' }, joined.map((p) => ({ ...who(p.id), designation: designation(p.designation_id), status: label(p.status), joined: day(p.joining_date), left: day(p.termination_date) }))];
      }
    }
  }
}
