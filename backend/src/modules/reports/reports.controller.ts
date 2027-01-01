import { Controller, Get, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText, secondText } from '../../common/dates';
import { EMPTY, Exports } from '../../common/exports.service';
import { float, round, sum } from '../../common/numbers';
import { filtersOf } from '../../common/paginate';
import { writeCsv } from '../../common/sheets';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, ClientScope, Sql } from '../clients/client-scope';
import { addDays, Day, monthEnd, monthStart, Range } from '../finance/days';
import { askedDay, askedRange, FinanceLists } from '../finance/lists';
import { groupBy } from '../finance/money-reports';
import { asked, askedNumber } from '../inventory/lookups';
import { StockService } from '../inventory/stock.service';
import { seesContracts } from '../work/projects.service';
import { CUSTODY_STATUSES } from '../finance/custodies.controller';

const { sql, raw } = Prisma;
const VIEW = 'reports.view';
const NONE = 'غير محدد';
type Money = Prisma.Decimal | null;
const fixed = (value: Money) => (value === null ? '0.00' : value.toFixed(2));
const day = (value: Date | null) => value && dayText(value);
const read = <T>(query: Sql) => context().db.$queryRaw<T[]>(query);
/** One line for every value of a column, in the order they first come up. */
const lines = <T, K, R>(rows: T[], key: (row: T) => K, line: (group: T[], first: T) => R) => [...groupBy(rows, key).values()].map((group) => line(group, group[0]!));
const people = <T extends { user_id: bigint }>(rows: T[]) => new Set(rows.map((row) => row.user_id)).size;
const during = (column: string, range: Range | null) => (range ? sql`${raw(column)} between ${range.start}::date and ${range.end}::date` : sql`true`);
/** The last of the days is counted whole. Laravel stops at its first second. */
const made = (column: string, range: Range | null) => (range ? sql`${raw(column)} >= ${range.start}::date and ${raw(column)} < ${addDays(range.end, 1)}::date` : sql`true`);
const equal = (column: string, id: bigint | null) => (id === null ? sql`true` : sql`${raw(column)} = ${id}`);
/** The person behind `t.user_id` with the department. */
const PERSON = sql`left join users u on u.id = t.user_id and u.deleted_at is null left join departments d on d.id = u.department_id and d.deleted_at is null left join designations g on g.id = u.designation_id and g.deleted_at is null`;
interface Person { user_id: bigint; name: string | null; department_id: bigint | null; department: string | null; email: string | null; phone: string | null; employee_code: string | null }

/** The reports page and its reports of every module: App\Services\ComprehensiveReportService. */
@Controller('reports')
@Screen('signed-in')
export class ReportsController {
  constructor(private readonly web: WebService, private readonly clients: ClientScope, private readonly lists: FinanceLists, private readonly stock: StockService, private readonly exports: Exports) {}

  private filters(...names: string[]) { return filtersOf(web().req, names); }
  private live = (table: string, deleted = true) => all(this.clients.own(table), deleted ? sql`${raw(table)}.deleted_at is null` : sql`true`);
  private thisMonth = (): Range => { const today = this.lists.today(); return { start: monthStart(today), end: monthEnd(today) }; };
  private days = () => ({ start_date: askedDay('start_date'), end_date: askedDay('end_date') });
  /** A branch manager reads only the reports that can be of one branch. */
  private everyBranch() { if (currentUser().branchScope !== null) throw new Refused('هذا التقرير العام غير متاح خارج نطاق فرعك.'); }
  private named = (table: 'departments' | 'designations' | 'projects') => read<{ id: bigint; name: string }>(sql`select t.id, t.name from ${raw(table)} t where ${this.live('t')} order by t.name, t.id`);
  private staff = (branch: bigint | null = null) => read<{ id: bigint; name: string }>(sql`select u.id, u.name from users u where ${this.live('u')} and u.role <> 'client' and ${equal('u.branch_id', branch)} order by u.name, u.id`);

  @Get() @RequirePermission(VIEW)
  index(@Res() _res: Response) { return this.web.page('Reports/Index', {}); }

  // People

  private listed = async () => read<{ id: bigint; name: string; email: string; status: string; employment_type: string | null; joining_date: Date | null; department_id: bigint | null; designation_id: bigint | null; branch_id: bigint | null; department: string | null; designation: string | null; branch: string | null; of_branch: bigint | null }>(sql`
      select u.id, u.name, u.email, u.status, u.employment_type, u.joining_date, u.department_id, u.designation_id, u.branch_id, d.name as department, g.name as designation, b.name as branch, b.id as of_branch from users u
      left join departments d on d.id = u.department_id and d.deleted_at is null left join designations g on g.id = u.designation_id and g.deleted_at is null left join branches b on b.id = u.branch_id and ${this.live('b')}
      where ${this.live('u')} and u.role <> 'client' and ${equal('u.department_id', askedNumber('department_id'))} and ${equal('u.designation_id', askedNumber('designation_id'))} order by u.id`);
  @Get('hr/employee-summary/export') @RequirePermission(VIEW)
  async employeesFile(@Res() _res: Response) {
    this.everyBranch();
    const rows = (await this.listed()).map((row) => [row.id, row.name, row.email, row.department, row.designation, row.branch, row.status, row.employment_type, day(row.joining_date)]);
    if (!rows.length) return this.exports.refuse(EMPTY, 'لا توجد بيانات');
    const columns = ['ID', 'الاسم', 'البريد', 'القسم', 'المسمى', 'الفرع', 'الحالة', 'نوع التوظيف', 'تاريخ الالتحاق'];
    const base = `employee_summary_${secondText(this.stock.now()).replace(' ', '_').replaceAll(':', '')}`;
    if (asked('format').toLowerCase() === 'csv') return this.web.download(await this.exports.named(base, 'csv'), 'text/csv; charset=UTF-8', Buffer.from(writeCsv(columns, rows)));
    return this.exports.send(base, 'xlsx', await this.exports.workbook([{ title: 'ملخص الموظفين', columns, rows }]));
  }
  @Get('hr/employee-summary') @RequirePermission(VIEW)
  async employees(@Res() _res: Response) {
    this.everyBranch();
    const rows = await this.listed();
    const active = (group: typeof rows) => group.filter((row) => row.status === 'active').length;
    return this.web.page('Reports/HR/EmployeeSummary', {
      data: {
        ...this.days(),
        summary: {
          total_employees: rows.length, active_employees: active(rows), inactive_employees: rows.filter((row) => row.status === 'inactive').length,
          by_department: lines(rows, (row) => row.department_id, (group, first) => ({ department_name: first.department ?? NONE, count: group.length, active: active(group) })),
          by_designation: lines(rows, (row) => row.designation_id, (group, first) => ({ designation_name: first.designation ?? NONE, count: group.length })),
          by_branch: lines(rows, (row) => row.branch_id, (group, first) => ({ branch_id: first.of_branch, branch_name: first.branch ?? NONE, count: group.length })),
          by_employment_type: lines(rows, (row) => row.employment_type, (group, first) => ({ type: first.employment_type ?? '', count: group.length })),
        },
        employees: rows.map((row) => ({
          id: row.id, name: row.name, email: row.email, department: row.department, designation: row.designation, branch: row.branch, branch_id: row.of_branch, status: row.status, employment_type: row.employment_type, joining_date: day(row.joining_date),
        })),
      },
      departments: await this.named('departments'), designations: await this.named('designations'), filters: this.filters('start_date', 'end_date', 'department_id', 'designation_id'),
    });
  }

  @Get('hr/salary') @RequirePermission(VIEW, 'hr.salaries.view_all')
  async salaries(@Res() _res: Response) {
    this.everyBranch();
    const [department, period, range] = [askedNumber('department_id'), askedNumber('fiscal_period_id'), askedRange()];
    const month = this.thisMonth();
    // One day alone counts only next to a period.
    const { start, end } = range ?? (period ? { start: askedDay('start_date') ?? month.start, end: askedDay('end_date') ?? month.end } : month);
    const months = ({ start: from, end: to }: Range) => sql`t.year * 12 + t.month between ${this.monthOf(from)} and ${this.monthOf(to)}`;
    const ofDepartment = equal('u.department_id', department);
    const rows = await read<Person & { id: bigint; designation: string | null; year: number; month: number; base_salary: Money; bonuses: Money; overtime: Money; deductions: Money; net_salary: Money }>(sql`
      select t.id, t.user_id, t.year, t.month, t.base_salary, t.bonuses, t.overtime, t.deductions, t.net_salary, u.name, u.employee_code, u.email, u.phone, u.department_id, d.name as department, g.name as designation from salaries t ${PERSON}
      where ${this.live('t', false)} and ${ofDepartment} and ${period ? sql`t.fiscal_period_id = ${period}` : months({ start, end })} order by t.id`);
    const last = range || (period && askedDay('end_date')) ? end : this.lists.today();
    const six = [5, 4, 3, 2, 1, 0].map((back) => monthStart(last, -back));
    const totals = new Map((await read<{ month: string; total: Money }>(sql`
      select t.year || '-' || lpad(t.month::text, 2, '0') as month, sum(t.net_salary) as total from salaries t left join users u on u.id = t.user_id and u.deleted_at is null
      where ${this.live('t', false)} and ${ofDepartment} and ${months({ start: six[0]!, end: six[5]! })} group by 1`)).map((row) => [row.month, float(row.total)]));
    const gross = (row: (typeof rows)[number]) => float(row.base_salary) + float(row.bonuses) + float(row.overtime);
    const net = (group: typeof rows) => sum(group.map((row) => row.net_salary));
    return this.web.page('Reports/HR/SalaryReport', {
      data: {
        start_date: start, end_date: end, monthly: six.map((first) => ({ month: first.slice(0, 7), total: totals.get(first.slice(0, 7)) ?? 0 })),
        total_employees: people(rows), total_gross: sum(rows.map(gross)), total_deductions: sum(rows.map((row) => row.deductions)), total_net: net(rows),
        by_department: lines(rows, (row) => row.department_id, (group, first) => ({ department_name: first.department ?? NONE, count: people(group), total_gross: sum(group.map(gross)), total_net: net(group) })),
        salaries: rows.map((row) => ({
          id: row.id, employee_name: row.name ?? NONE, employee_code: row.employee_code ?? '-', email: row.email, phone: row.phone, department: row.department, designation: row.designation, gross_salary: gross(row), total_deductions: fixed(row.deductions), net_salary: fixed(row.net_salary),
          salary_month: `${row.year}-${String(row.month).padStart(2, '0')}`,
        })),
      },
      departments: await this.named('departments'), periods: await this.lists.periods(), filters: this.filters('start_date', 'end_date', 'department_id', 'fiscal_period_id'),
    });
  }
  /** Months as numbers that follow one another. */
  private monthOf = (date: Day) => { const [year, month] = date.split('-').map(Number) as [number, number]; return year * 12 + month; };

  @Get('hr/attendance') @RequirePermission(VIEW)
  async attendance(@Res() _res: Response) {
    this.everyBranch();
    const month = this.thisMonth();
    const range = { start: askedDay('start_date') ?? month.start, end: askedDay('end_date') ?? month.end };
    const employee = askedNumber('employee_id');
    const rows = await read<Person & Record<'total' | 'present' | 'absent' | 'late' | 'on_leave', bigint>>(sql`
      select t.user_id, u.name, u.employee_code, u.email, u.phone, u.department_id, d.name as department, count(*) as total, ${Prisma.join(['present', 'absent', 'late', 'on_leave'].map((status) => sql`count(*) filter (where t.status = ${status}) as ${raw(status)}`))} from attendances t ${PERSON}
      where ${this.live('t')} and ${during('t.date', range)} and ${employee ? equal('t.user_id', employee) : equal('u.department_id', askedNumber('department_id'))} group by t.user_id, u.name, u.employee_code, u.email, u.phone, u.department_id, d.name order by min(t.id)`);
    const total = (name: 'total' | 'present' | 'absent' | 'late' | 'on_leave') => rows.reduce((count, row) => count + Number(row[name]), 0);
    return this.web.page('Reports/HR/AttendanceReport', {
      data: {
        start_date: range.start, end_date: range.end, total_records: total('total'),
        by_employee: rows.map((row) => ({
          employee_id: row.user_id, employee_name: row.name ?? NONE, employee_code: row.employee_code ?? '-', email: row.email, phone: row.phone, department: row.department, total_days: row.total, present: row.present, absent: row.absent, late: row.late, on_leave: row.on_leave, attendance_rate: round((Number(row.present) / Number(row.total)) * 100),
        })),
        summary: { total_present: total('present'), total_absent: total('absent'), total_late: total('late'), total_on_leave: total('on_leave') },
      },
      departments: await this.named('departments'), employees: await this.staff(), filters: this.filters('start_date', 'end_date', 'department_id', 'employee_id'),
    });
  }

  @Get('hr/leaves') @RequirePermission(VIEW)
  async leaves(@Res() _res: Response) {
    this.everyBranch();
    const rows = await read<Person & { id: bigint; leave_type_id: bigint | null; type: string | null; start_date: Date; end_date: Date; total_days: number; status: string }>(sql`
      select t.id, t.user_id, t.leave_type_id, t.start_date, t.end_date, t.total_days::int as total_days, t.status, u.name, u.employee_code, u.email, u.phone, u.department_id, d.name as department, coalesce(l.name_ar, l.name) as type from leaves t ${PERSON}
      left join leave_types l on l.id = t.leave_type_id and ${this.live('l', false)}
      where ${this.live('t')} and ${during('t.start_date', askedRange())} and ${equal('u.department_id', askedNumber('department_id'))} order by t.id`);
    const total = (group: typeof rows) => ({ count: people(group), total_days: sum(group.map((row) => row.total_days)) });
    return this.web.page('Reports/HR/LeaveReport', {
      data: {
        ...this.days(), total_leaves: rows.length,
        by_type: lines(rows, (row) => row.leave_type_id, (group, first) => ({ type: first.type ?? NONE, ...total(group) })),
        by_status: lines(rows, (row) => row.status, (group, first) => ({ status: first.status, count: people(group) })),
        by_department: lines(rows, (row) => row.department_id, (group, first) => ({ department_name: first.department ?? NONE, ...total(group) })),
        leaves: rows.map((row) => ({
          id: row.id, employee_name: row.name ?? NONE, employee_code: row.employee_code ?? '-', email: row.email, phone: row.phone, department: row.department, leave_type: row.type ?? NONE, start_date: dayText(row.start_date), end_date: dayText(row.end_date), total_days: row.total_days, status: row.status,
        })),
      },
      departments: await this.named('departments'), filters: this.filters('start_date', 'end_date', 'department_id'),
    });
  }

  // Projects

  @Get('projects/performance') @RequirePermission(VIEW)
  async projects(@Res() _res: Response) {
    this.everyBranch();
    const range = askedRange();
    const visible = await this.clients.base();
    const rows = await read<{ id: bigint; code: string | null; name: string; client_id: bigint | null; client: string | null; status: string; progress: number; start_date: Date | null; end_date: Date | null; budget: unknown; tasks: bigint; completed: bigint; has_contracts: boolean }>(sql`
      select p.id, p.code, p.name, p.client_id, p.status, p.progress, p.start_date, p.end_date, p.budget, (select clients.name from clients where clients.id = p.client_id and ${visible}) as client,
        (select count(*) from tasks t where t.project_id = p.id and ${this.live('t')}) as tasks, (select count(*) from tasks t where t.project_id = p.id and t.status = 'completed' and ${this.live('t')}) as completed,
        exists (select 1 from contracts c where c.project_id = p.id and ${this.live('c')}) as has_contracts
      from projects p where ${this.live('p')} and ${equal('p.client_id', askedNumber('client_id'))} and ${during('p.start_date', range)} order by p.id`);
    const totals = async (query: Sql) => new Map((await read<{ id: bigint | null; total: Money }>(query)).map((row) => [row.id, float(row.total)]));
    const paid = sql`from invoices i where ${this.live('i')} and i.status = 'paid' and ${during('i.invoice_date', range)}`;
    const revenue = await totals(sql`select i.project_id as id, sum(i.total * i.exchange_rate) as total ${paid} and i.project_id is not null group by 1`);
    // A paid invoice of no project is shared equally between the client's projects in the report.
    const unnamed = await totals(sql`select i.client_id as id, sum(i.total * i.exchange_rate) as total ${paid} and i.project_id is null group by 1`);
    const costs = await totals(sql`select x.project_id as id, sum(x.amount * x.exchange_rate) as total from expenses x where ${this.live('x')} and x.status in ('approved', 'paid') and ${during('x.expense_date', range)} group by 1`);
    const siblings = groupBy(rows, (row) => row.client_id);
    const performance = rows.map((row) => {
      const [count, completed] = [Number(row.tasks), Number(row.completed)];
      const earned = (revenue.get(row.id) ?? 0) + (row.client_id === null ? 0 : (unnamed.get(row.client_id) ?? 0) / siblings.get(row.client_id)!.length);
      const spent = costs.get(row.id) ?? 0;
      return {
        project_id: row.id, project_code: row.code, project_name: row.name, client_name: row.client, status: row.status, progress: row.progress, start_date: day(row.start_date), end_date: day(row.end_date),
        budget: row.has_contracts && !seesContracts() ? null : row.budget, total_tasks: count, completed_tasks: completed, completion_rate: count ? round((completed / count) * 100) : 0,
        revenue: earned, costs: spent, profit: earned - spent, margin: earned > 0 ? round(((earned - spent) / earned) * 100) : 0,
      };
    });
    const total = (name: 'revenue' | 'costs' | 'profit' | 'completion_rate') => sum(performance.map((row) => row[name]));
    return this.web.page('Reports/Projects/ProjectPerformance', {
      data: {
        ...this.days(), total_projects: rows.length, by_status: lines(rows, (row) => row.status, (group, first) => ({ status: first.status, count: group.length })), performance,
        summary: { total_revenue: total('revenue'), total_costs: total('costs'), total_profit: total('profit'), average_completion_rate: rows.length ? total('completion_rate') / rows.length : null },
      },
      clients: await read(sql`select clients.id, clients.name, clients.sort_order from clients where ${visible} and clients.status = 'active' order by clients.sort_order, clients.id`), filters: this.filters('start_date', 'end_date', 'client_id'),
    });
  }

  @Get('projects/tasks') @RequirePermission(VIEW)
  async tasks(@Res() _res: Response) {
    this.everyBranch();
    const range = askedRange();
    // Tasks without a due day stay in every span.
    const rows = await read<{ id: bigint; name: string; project_id: bigint | null; project: string | null; named: string | null; assigned: string | null; status: string; priority: string; due_date: Date | null }>(sql`
      select t.id, t.name, t.project_id, t.status, t.priority, t.due_date, p.name as named, case when p.deleted_at is null and ${this.clients.own('p')} then p.name end as project, u.name as assigned
      from tasks t left join projects p on p.id = t.project_id left join users u on u.id = t.assigned_to and u.deleted_at is null
      where ${this.live('t')} and ${equal('t.project_id', askedNumber('project_id'))} and ${equal('t.assigned_to', askedNumber('assigned_to'))} ${range ? sql`and (${during('t.due_date', range)} or t.due_date is null)` : Prisma.empty} order by t.due_date desc nulls first, t.id`);
    const today = this.lists.today();
    return this.web.page('Reports/Projects/TaskReport', {
      data: {
        ...this.days(), total_tasks: rows.length, overdue_count: rows.filter((row) => !['completed', 'cancelled'].includes(row.status) && row.due_date && dayText(row.due_date) < today).length,
        by_status: lines(rows, (row) => row.status, (group, { status }) => ({ status, count: group.length })), by_priority: lines(rows, (row) => row.priority, (group, { priority }) => ({ priority, count: group.length })),
        by_project: lines(rows, (row) => row.project_id, (group, first) => ({ project_name: first.named ?? NONE, count: group.length, completed: group.filter((row) => row.status === 'completed').length })).sort((a, b) => b.count - a.count),
        tasks: rows.map((row) => ({ id: row.id, title: row.name, project_name: row.project, assigned_to: row.assigned, status: row.status, priority: row.priority, due_date: day(row.due_date) })),
      },
      projects: await this.named('projects'), employees: await this.staff(), filters: this.filters('start_date', 'end_date', 'project_id', 'assigned_to'),
    });
  }

  // Stock

  /** What the company owns. An asset whose product was deleted still counts, under no category. */
  private assets = () => read<{ status: string; category: string | null }>(sql`
    select assets.status, case when inventory_items.deleted_at is null then inventory_items.category end as category from assets join inventory_items on inventory_items.id = assets.inventory_item_id
    where assets.deleted_at is null and ${this.stock.itemsSql(true)} order by assets.id`);

  @Get('inventory/summary') @RequirePermission(VIEW)
  async inventory(@Res() _res: Response) {
    this.everyBranch();
    const [category, assets] = [asked('category_id'), await this.assets()];
    const items = await read<{ category: string | null; purchase_price: Money }>(sql`select category, purchase_price from inventory_items where ${this.stock.itemsSql()} and ${category ? sql`category = ${category}` : sql`true`} order by id`);
    const value = (group: typeof items) => sum(group.map((item) => item.purchase_price));
    return this.web.page('Reports/Inventory/InventorySummary', {
      data: {
        total_items: items.length, total_assets: assets.length, by_category: lines(items, (item) => item.category, (group, first) => ({ category: first.category ?? NONE, count: group.length, total_value: value(group) })),
        by_status: lines(assets, (asset) => asset.status, (group, { status }) => ({ status, count: group.length })), total_value: value(items),
      }, filters: this.filters('category_id'),
    });
  }

  @Get('inventory/asset-utilization') @RequirePermission(VIEW)
  async utilization(@Res() _res: Response) {
    this.everyBranch();
    const assets = await this.assets();
    const count = (status: string, group = assets) => group.filter((asset) => asset.status === status).length;
    return this.web.page('Reports/Inventory/AssetUtilization', {
      data: {
        total_assets: assets.length, available: count('available'), assigned: count('assigned'), maintenance: count('maintenance'), retired: count('retired'), utilization_rate: assets.length ? round((count('assigned') / assets.length) * 100) : 0,
        by_category: lines(assets, (asset) => asset.category ?? NONE, (group, first) => ({ category: first.category ?? NONE, total: group.length, assigned: count('assigned', group) })),
      },
    });
  }

  // Branches and custodies

  @Get('branches/performance') @RequirePermission(VIEW)
  async branches(@Res() _res: Response) {
    const rows = await read<{ id: bigint; name: string; code: string | null; is_active: boolean; employees: bigint; custodies: bigint; amount: Money; expenses: Money }>(sql`
      select b.id, b.name, b.code, b.is_active, (select count(*) from users u where u.branch_id = b.id and u.deleted_at is null) as employees, coalesce(c.custodies, 0) as custodies, c.amount, c.expenses from branches b
      left join (select c.branch_id, count(*) as custodies, sum(c.amount) as amount, sum(c.total_expenses) as expenses from custodies c where ${this.live('c')} and ${made('c.created_at', askedRange())} group by 1) c on c.branch_id = b.id
      where ${this.live('b')} and ${equal('b.id', currentUser().branchScope)} order by b.name, b.id`);
    return this.web.page('Reports/Branches/BranchPerformance', {
      data: {
        ...this.days(), total_branches: rows.length, active_branches: rows.filter((row) => row.is_active).length,
        by_branch: rows.map((row) => ({
          branch_id: row.id, branch_name: row.name, branch_code: row.code, total_employees: row.employees, total_custodies: row.custodies, total_custody_amount: float(row.amount), total_custody_expenses: float(row.expenses),
        })),
      }, filters: this.filters('start_date', 'end_date'),
    });
  }

  private branch = () => currentUser().branchScope ?? askedNumber('branch_id');
  private given = () => read<{ id: bigint; code: string; employee_id: bigint | null; employee: string | null; employee_code: string | null; email: string | null; phone: string | null; branch_id: bigint | null; of_branch: bigint | null; branch: string | null; amount: Money; total_expenses: Money; remaining: Money; status: string }>(sql`
      select t.id, t.code, t.employee_id, t.branch_id, t.amount, t.total_expenses, t.status, case when t.status = 'settled' then 0 else t.remaining_amount end as remaining, u.name as employee, u.employee_code, u.email, u.phone, b.id as of_branch, b.name as branch
      from custodies t left join users u on u.id = t.employee_id and u.deleted_at is null left join branches b on b.id = t.branch_id and ${this.live('b')}
      where ${this.live('t')} and ${made('t.created_at', askedRange())} and ${equal('u.branch_id', this.branch())} and ${equal('t.employee_id', askedNumber('employee_id'))} order by t.created_at desc, t.id desc`);
  /** Made once the answer is out; a notification brings it. */
  @Get('custodies/export') @RequirePermission(VIEW)
  custodiesFile(@Res() _res: Response) {
    const range = askedRange();
    this.exports.later('تقرير العهدة', async () => {
      const rows = await this.given();
      const total = (name: 'amount' | 'total_expenses' | 'remaining') => sum(rows.map((row) => row[name]));
      return { base: `custody_report_${range ? `${range.start}_${range.end}` : this.lists.today()}`, format: 'xlsx', bytes: await this.exports.workbook([{
        title: 'تقرير العهد', columns: ['كود العهدة', 'الموظف', 'الفرع', 'المبلغ', 'المصروف', 'المتبقي', 'الحالة'],
        rows: [...rows.map((row) => [row.code, row.employee, row.branch, row.amount, row.total_expenses, row.remaining, CUSTODY_STATUSES[row.status] ?? NONE]), ['', '', 'الإجمالي', total('amount'), total('total_expenses'), total('remaining'), '']],
      }]) };
    });
    return this.web.back({ success: 'تم بدء تصدير التقرير. سنقوم بإشعارك عند الجاهزية.' });
  }
  @Get('custodies/report') @RequirePermission(VIEW)
  async custodies(@Res() _res: Response) {
    const own = currentUser().branchScope;
    const branch = this.branch();
    const rows = await this.given();
    const total = (group: typeof rows) => ({ count: group.length, total_amount: sum(group.map((row) => row.amount)) });
    return this.web.page('Reports/Custodies/CustodyReport', {
      data: {
        ...this.days(), total_custodies: rows.length, total_amount: total(rows).total_amount, total_expenses: sum(rows.map((row) => row.total_expenses)), total_remaining: sum(rows.map((row) => row.remaining)),
        by_status: lines(rows, (row) => row.status, (group, { status }) => ({ status, ...total(group) })),
        by_branch: lines(rows, (row) => row.branch_id, (group, first) => ({ branch_id: first.of_branch, branch_name: first.branch ?? NONE, ...total(group) })),
        by_employee: lines(rows, (row) => row.employee_id, (group, first) => ({ employee_name: first.employee ?? NONE, ...total(group) })),
        custodies: rows.map((row) => ({
          id: row.id, code: row.code, employee_name: row.employee, employee_code: row.employee_code ?? '-', email: row.email, phone: row.phone, branch_id: row.of_branch, branch_name: row.branch, amount: fixed(row.amount), total_expenses: fixed(row.total_expenses), remaining_amount: fixed(row.remaining), status: row.status,
          status_label: CUSTODY_STATUSES[row.status] ?? NONE,
        })),
      },
      branches: await read(sql`select b.id, b.name from branches b where ${this.live('b')} and b.is_active and ${equal('b.id', own)} order by b.name, b.id`), employees: await this.staff(own),
      filters: { ...this.filters('start_date', 'end_date', 'branch_id', 'employee_id'), branch_id: branch },
    });
  }

  // Money

  @Get('finance/financial-summary') @RequirePermission(VIEW)
  async money(@Res() _res: Response) {
    this.everyBranch();
    const month = this.thisMonth();
    const range = { start: askedDay('start_date') ?? month.start, end: askedDay('end_date') ?? month.end };
    const visible = await this.clients.base();
    const client = (id: string) => sql`(select clients.name from clients where clients.id = ${raw(id)} and ${visible})`;
    type Paper = { id: bigint; number: string | null; day: Date | null; amount: Money; exchange_rate: Money; status: string | null };
    const invoices = await read<Paper & { client: string | null; paid: Money }>(sql`
      select i.id, i.invoice_number as number, i.invoice_date as day, i.total as amount, i.exchange_rate, i.status, ${client('i.client_id')} as client,
        (select sum(p.amount) from payments p where p.invoice_id = i.id and p.status = 'completed' and ${this.live('p')}) as paid
      from invoices i where ${this.live('i')} and ${during('i.invoice_date', range)} order by i.invoice_date desc, i.id`);
    const expenses = await read<Paper & { description: string | null; category: string | null; project: string | null; client: string | null }>(sql`
      select x.id, x.expense_number as number, x.expense_date as day, x.amount, x.exchange_rate, x.status, x.description, x.category, p.name as project, ${client('p.client_id')} as client
      from expenses x left join projects p on p.id = x.project_id and ${this.live('p')} where ${this.live('x')} and ${during('x.expense_date', range)} order by x.expense_date desc, x.id`);
    const payments = await read<Paper & { invoice: string | null; bank: string | null; payment_method: string | null }>(sql`
      select p.id, p.payment_number as number, p.payment_date as day, p.amount, p.exchange_rate, p.status, p.payment_method::text, i.invoice_number as invoice, b.account_name as bank
      from payments p left join invoices i on i.id = p.invoice_id and ${this.live('i')} left join bank_accounts b on b.id = p.bank_account_id and ${this.lists.scope.rows('bank_accounts', 'b')}
      where ${this.live('p')} and ${during('p.payment_date', range)} order by p.payment_date desc, p.id`);
    const egp = (amount: Money, { exchange_rate: rate }: Paper) => new Prisma.Decimal(amount ?? 0).mul(rate ?? 1);
    /** Added up exactly, before any rounding. */
    const total = (rows: Paper[], ...states: string[]) => rows.filter((row) => !states.length || states.includes(row.status ?? '')).reduce((all, row) => all.add(egp(row.amount, row)), new Prisma.Decimal(0)).toNumber();
    const head = (row: Paper, name: string, other: string) => ({ id: row.id, [`${name}_number`]: row.number ?? '-', [`${name}_date`]: day(row.day) ?? '-', status: row.status ?? other });
    const shown = (amount: Money, row: Paper) => egp(amount, row).toDecimalPlaces(2, Prisma.Decimal.ROUND_HALF_UP).toNumber();
    return this.web.page('Reports/Finance/FinancialSummary', {
      data: {
        start_date: range.start, end_date: range.end,
        revenue: {
          total_invoices: invoices.length, total_amount: total(invoices), paid_amount: total(invoices, 'paid'), pending_amount: total(invoices, 'sent', 'partially_paid'),
          invoices: invoices.map((row) => ({ ...head(row, 'invoice', 'draft'), client_name: row.client ?? NONE, total: shown(row.amount, row), paid_amount: shown(row.paid, row) })),
        },
        expenses: {
          total_expenses: expenses.length, total_amount: total(expenses), approved_amount: total(expenses, 'approved'), paid_amount: total(expenses, 'paid'),
          expenses: expenses.map((row) => ({ ...head(row, 'expense', 'pending'), description: row.description ?? '-', category: row.category ?? NONE, project_name: row.project ?? '-', client_name: row.client ?? '-', amount: shown(row.amount, row) })),
          by_category: lines(expenses, (row) => row.category ?? NONE, (group, first) => ({ category: first.category ?? NONE, count: group.length, total: total(group) })),
        },
        payments: {
          total_payments: payments.length, total_amount: total(payments),
          payments: payments.map((row) => ({ ...head(row, 'payment', 'pending'), invoice_number: row.invoice ?? '-', bank_account: row.bank ?? '-', amount: shown(row.amount, row), payment_method: row.payment_method ?? '-' })),
        },
        net_income: round(total(invoices, 'paid') - total(expenses, 'approved', 'paid'), 4),
      }, filters: this.filters('start_date', 'end_date'),
    });
  }

  /** The same statements as in the finance module, of every branch, for those who hold the permission of this page. */
  private async statement(filters: string[]) {
    this.everyBranch();
    const [books, id] = [await this.lists.books(null), askedNumber('period_id')];
    return { books, money: this.lists.money(books), period: id ? await books.findPeriod(id) : null, range: askedRange(), periods: await this.lists.periods(), filters: this.filters('period_id', ...filters) };
  }
  private readonly span = ['start_date', 'end_date'];

  @Get('finance/trial-balance') @RequirePermission(VIEW)
  async trialBalance(@Res() _res: Response) {
    const { books, period, range, periods, filters } = await this.statement(this.span);
    return this.web.page('Finance/Reports/TrialBalance', { data: await books.trialBalance(period, range), periods, filters });
  }
  @Get('finance/balance-sheet') @RequirePermission(VIEW)
  async balanceSheet(@Res() _res: Response) {
    const { books, period, periods, filters } = await this.statement(['date']);
    return this.web.page('Finance/Reports/BalanceSheet', { data: await books.balanceSheet(period, askedDay('date')), periods, filters });
  }
  @Get('finance/income-statement') @RequirePermission(VIEW)
  async incomeStatement(@Res() _res: Response) {
    const { books, period, range, periods } = await this.statement(this.span);
    return this.web.page('Finance/Reports/IncomeStatement', {
      data: await books.incomeStatement(period, range), periods, filters: { period_id: asked('period_id'), start_date: askedDay('start_date') ?? '', end_date: askedDay('end_date') ?? '' },
    });
  }
  @Get('finance/cash-flow') @RequirePermission(VIEW)
  async cashFlow(@Res() _res: Response) {
    const { books, period, range, periods, filters } = await this.statement(this.span);
    return this.web.page('Finance/Reports/CashFlow', { data: await books.cashFlow(period, range), periods, filters });
  }
  private async aging(name: 'receivable' | 'payable', component: string) {
    this.everyBranch();
    const books = await this.lists.books(null);
    return this.web.page(component, { data: await this.lists.money(books)[name](askedDay('date') ?? books.today), filters: this.filters('date') });
  }
  @Get('finance/accounts-receivable') @RequirePermission(VIEW)
  receivable(@Res() _res: Response) { return this.aging('receivable', 'Finance/Reports/AccountsReceivable'); }
  @Get('finance/accounts-payable') @RequirePermission(VIEW)
  payable(@Res() _res: Response) { return this.aging('payable', 'Finance/Reports/AccountsPayable'); }

  @Get('finance/expense-report') @RequirePermission(VIEW)
  async expenseReport(@Res() _res: Response) {
    const { money, period, range, periods, filters } = await this.statement([...this.span, 'project_id', 'department_id']);
    return this.web.page('Finance/Reports/ExpenseReport', {
      data: await money.expenseReport(period, range, askedNumber('project_id'), askedNumber('department_id')), periods, projects: await this.lists.projects(), departments: await this.named('departments'), filters,
    });
  }
  @Get('finance/project-profitability') @RequirePermission(VIEW)
  async profitability(@Res() _res: Response) {
    const { money, period, range, periods, filters } = await this.statement([...this.span, 'project_id']);
    return this.web.page('Finance/Reports/ProjectProfitability', { data: await money.profitability(period, range, askedNumber('project_id')), periods, projects: await this.lists.projects(), filters });
  }
}
