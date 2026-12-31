import { Controller, Get, Param, Post, Res } from '@nestjs/common';
import { Prisma, projects } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { systemDateTime } from '../../common/dates';
import { Exports, MOST_ROWS } from '../../common/exports.service';
import { text } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { setting } from '../../common/settings';
import { filtersOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { ClientLists } from '../clients/client-lists.service';
import { FinanceScope } from '../finance/finance-scope';
import { Item, linesOf } from '../hr/payroll.service';
import { asked, contains, day, flagged, minutes } from '../inventory/lookups';
import { ProjectCosts } from '../work/project-costs.service';
import { hidesBudget, progressOf, Projects, seesActual } from '../work/projects.service';

const { sql, join, raw } = Prisma;
type Money = Prisma.Decimal | null;
const read = <T>(query: Sql) => context().db.$queryRaw<T[]>(query);
const limit = sql`limit ${MOST_ROWS}`;
const yes = (value: unknown) => (value ? 'نعم' : 'لا');
const plain = (value: Money) => value && value.toFixed(2);
const money = (value: unknown) => float(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/** A time of day. Laravel writes today's date before it. */
const clock = (time: Date | null) => time && time.toISOString().slice(11, 19);
const clockOf = (total: number | null) => { const all = Math.max(0, total ?? 0); return `${String(Math.floor(all / 60)).padStart(2, '0')}:${String(all % 60).padStart(2, '0')}`; };
const one = (name: string) => { const value = asked(name); return value && value !== '0' ? value : ''; };
/** The number in the address; words count as none that exists. */
const idOf = (name: string) => BigInt(/^\d{1,18}/.exec(one(name))?.[0] ?? 0);
const isDay = (value: string) => /^\d{4}-\d{2}-\d{2}$/.test(value) && !Number.isNaN(Date.parse(value));
const direction = (name: string, otherwise: 'asc' | 'desc') => raw(['asc', 'desc'].includes(asked(name).toLowerCase()) ? asked(name).toLowerCase() : otherwise);
const filters = (...names: string[]): Record<string, unknown> => filtersOf(web().req, names);

const PROJECT: Record<string, string> = { planning: 'قيد التخطيط', in_progress: 'قيد التنفيذ', on_hold: 'متوقف', completed: 'مكتمل', cancelled: 'ملغي' };
const CONTRACT: Record<string, string> = { draft: 'مسودة', active: 'نشط', completed: 'مكتمل', cancelled: 'ملغي', expired: 'منتهي' };
const TASK: Record<string, string> = { todo: 'قيد الانتظار', in_progress: 'قيد التنفيذ', review: 'قيد المراجعة', completed: 'مكتمل', cancelled: 'ملغي' };
const PRIORITY: Record<string, string> = { low: 'منخفضة', medium: 'متوسطة', high: 'عالية', urgent: 'عاجلة' };
const SALARY: Record<string, string> = { pending: 'قيد الانتظار', approved: 'معتمدة', paid: 'مدفوعة', cancelled: 'ملغية' };
const CLIENT: Record<string, string> = { active: 'نشط', inactive: 'غير نشط', pending: 'قيد المراجعة', prospect: 'عميل محتمل' };
const PAY: Record<string, string> = { daily: 'باليومية', hourly: 'بالساعة' };
/** Order of the tasks' file, by the name in the address. */
const TASK_ORDER: Record<string, string> = { id: 'id', code: 'id', name: 'name', project: 'project_id', project_id: 'project_id', priority: 'priority', status: 'status', progress: 'progress', due_date: 'due_date', start_date: 'start_date', created_at: 'created_at', updated_at: 'updated_at' };
const PROJECT_ORDER: Record<string, string> = { code: 'code', name: 'name', status: 'status', start_date: 'start_date', end_date: 'end_date', dates: 'start_date', created_at: 'created_at' };
const INVOICE_ORDER = ['id', 'invoice_number', 'client_name', 'total', 'status', 'invoice_date', 'due_date', 'created_at'];

/** The lists of the system as files: App\Services\Export\StructuredListExportService. Each keeps to what its screen shows the same person. */
@Controller()
@Screen('signed-in')
export class ListExportsController {
  constructor(private readonly exports: Exports, private readonly scope: ClientScope, private readonly clientLists: ClientLists, private readonly projects: Projects, private readonly costs: ProjectCosts, private readonly finance: FinanceScope) {}

  /** Rows of the company that were not deleted. */
  private live = (table: string) => all(this.scope.own(table), sql`${raw(table)}.deleted_at is null`);
  private count = (table: string, column: string, id: Sql, more = sql`true`, deletes = true) => sql`(select count(*) from ${raw(table)} where ${raw(`${table}.${column}`)} = ${id} and ${this.scope.own(table)} and ${deletes ? sql`${raw(table)}.deleted_at is null` : sql`true`} and ${more})::int`;
  private name = (table: string, id: Sql, column = 'name') => sql`(select ${raw(column)} from ${raw(table)} where ${raw(table)}.id = ${id} and ${raw(table)}.deleted_at is null)`;
  private words = (...columns: string[]) => { const text = one('search'); return text ? sql`(${contains(text, ...columns)})` : sql`true`; };
  /** `is_active` of the address: 1 or nothing. */
  private active(table: string, on = '1') { return 'is_active' in web().req.query ? sql`${raw(table)}.is_active = ${asked('is_active') === on}` : sql`true`; }
  /** The rows ticked in the list. They only narrow it. */
  private chosen = (table: string) => (asked('ids') ? sql`${raw(table)}.id in (${join(asked('ids').split(',').map((id) => BigInt(/^\d{1,18}/.exec(id.trim())?.[0] ?? 0)))})` : sql`true`);

  @Get('hr/designations/export') @RequirePermission('hr.designations.export')
  designations(@Res() _res: Response) {
    return this.exports.list('تقرير المسميات الوظيفية', async () => {
      const on = asked('is_active');
      const rows = await read<{ id: bigint; name: string; name_ar: string | null; level: string | null; parent: string | null; min_salary: Money; max_salary: Money; is_active: boolean; people: number; created_at: Date | null }>(sql`
        select designations.*, (select p.name from designations p where p.id = designations.parent_id and p.deleted_at is null) as parent, ${this.count('users', 'designation_id', sql`designations.id`)} as people from designations
        where ${this.live('designations')} and ${this.words('designations.name', 'designations.name_ar')} and ${one('level') ? sql`designations.level = ${one('level')}` : sql`true`} and ${on === '1' ? sql`designations.is_active` : on === '0' ? sql`not designations.is_active` : sql`true`}
        order by designations.created_at desc nulls first, designations.id desc ${limit}`);
      return {
        title: 'تقرير المسميات الوظيفية', name: 'designations', filters: filters('search', 'level', 'is_active'), columns: ['ID', 'الاسم', 'الاسم بالعربية', 'المستوى', 'المسمى الأعلى', 'الحد الأدنى للراتب', 'الحد الأعلى للراتب', 'نشط', 'عدد الموظفين', 'تاريخ الإنشاء'],
        rows: rows.map((d) => [d.id, d.name, d.name_ar, d.level, d.parent, plain(d.min_salary), plain(d.max_salary), yes(d.is_active), d.people, minutes(d.created_at)]),
      };
    });
  }

  @Get('branches/export') @RequirePermission('branches.export')
  branches(@Res() _res: Response) {
    return this.exports.list('تقرير الفروع', async () => {
      const own = currentUser().branchScope;
      const rows = await read<Record<'name' | 'code' | 'description' | 'address' | 'phone' | 'email' | 'manager' | 'manager_name' | 'notes', string | null> & { id: bigint; is_active: boolean; people: number; custodies: number; created_at: Date | null }>(sql`
        select branches.*, ${this.name('users', sql`branches.manager_id`)} as manager, ${this.count('users', 'branch_id', sql`branches.id`)} as people, ${this.count('custodies', 'branch_id', sql`branches.id`)} as custodies from branches
        where ${this.live('branches')} and ${own === null ? sql`true` : sql`branches.id = ${own}`} and ${this.words('branches.name', 'branches.code', 'branches.address')} and ${this.active('branches')} order by branches.created_at desc nulls first, branches.id desc ${limit}`);
      return {
        title: 'تقرير الفروع', name: 'branches', filters: filters('search', 'is_active'), columns: ['ID', 'الاسم', 'الكود', 'الوصف', 'العنوان', 'الهاتف', 'البريد الإلكتروني', 'المدير', 'نشط', 'الموظفين', 'العهد', 'ملاحظات', 'تاريخ الإنشاء'],
        rows: rows.map((b) => [b.id, b.name, b.code, b.description, b.address, b.phone, b.email, b.manager ?? b.manager_name, yes(b.is_active), b.people, b.custodies, b.notes, minutes(b.created_at)]),
      };
    });
  }

  @Get('hr/departments/export') @RequirePermission('hr.departments.view', 'hr.departments.export')
  departments(@Res() _res: Response) {
    return this.exports.list('تقرير الأقسام', async () => {
      const rows = await read<Record<'name' | 'code' | 'description' | 'color' | 'icon', string | null> & { id: bigint; is_active: boolean; people: number; created_at: Date | null }>(sql`
        select departments.*, ${this.count('users', 'department_id', sql`departments.id`)} as people from departments where ${this.live('departments')} and ${this.words('departments.name', 'departments.code')} and ${this.active('departments')}
        order by departments.created_at desc nulls first, departments.id desc ${limit}`);
      return {
        title: 'تقرير الأقسام', name: 'departments', filters: filters('search', 'is_active'), columns: ['ID', 'الاسم', 'الكود', 'الوصف', 'نشط', 'عدد الموظفين', 'اللون', 'الأيقونة', 'تاريخ الإنشاء'],
        rows: rows.map((d) => [d.id, d.name, d.code, d.description, yes(d.is_active), d.people, d.color, d.icon, minutes(d.created_at)]),
      };
    });
  }

  @Get('hr/employees/export') @RequirePermission('hr.employees.export')
  employees(@Res() _res: Response) {
    return this.exports.list('تقرير الموظفين', async () => {
      const user = currentUser(); const own = user.branchScope;
      const where = [
        this.live('users'), sql`(users.role is null or users.role not in ('client', 'partner'))`, own === null ? sql`true` : sql`users.branch_id = ${own}`, this.words('users.name', 'users.email', 'users.employee_code'), one('status') ? sql`users.status = ${one('status')}` : sql`true`,
        one('department_id') ? sql`users.department_id = ${idOf('department_id')}` : sql`true`, own === null && one('branch_id') ? sql`users.branch_id = ${idOf('branch_id')}` : sql`true`,
      ];
      const rows = await read<Record<'employee_code' | 'name' | 'email' | 'phone' | 'role' | 'department' | 'designation' | 'branch' | 'employment_type' | 'pay_type' | 'status' | 'address' | 'emergency_contact_name' | 'emergency_contact_phone', string | null>
        & { id: bigint; salary: Money } & Record<'joining_date' | 'date_of_birth' | 'termination_date' | 'created_at', Date | null>>(sql`select users.*, ${this.name('departments', sql`users.department_id`)} as department,
        ${this.name('designations', sql`users.designation_id`, 'coalesce(name_ar, name)')} as designation, ${this.name('branches', sql`users.branch_id`)} as branch from users where ${all(...where)} order by users.created_at desc nulls first, users.id desc ${limit}`);
      return {
        title: 'تقرير الموظفين', name: 'employees', filters: filters('search', 'status', 'department_id', 'branch_id'),
        columns: ['ID', 'الكود الوظيفي', 'الاسم', 'البريد الإلكتروني', 'الهاتف', 'الدور', 'القسم', 'المسمى الوظيفي', 'الفرع', 'نوع التوظيف', 'الراتب', 'نظام القبض', 'الحالة', 'تاريخ الالتحاق', 'تاريخ الميلاد', 'تاريخ الانتهاء', 'العنوان', 'اسم جهة اتصال الطوارئ', 'هاتف جهة اتصال الطوارئ', 'تاريخ الإنشاء'],
        rows: rows.map((e) => [e.id, e.employee_code, e.name, e.email, e.phone, e.role, e.department, e.designation, e.branch, e.employment_type, user.seesSalaryOf(e.id) ? plain(e.salary) : null, PAY[e.pay_type ?? ''] ?? 'شهري', e.status, day(e.joining_date), day(e.date_of_birth), day(e.termination_date), e.address, e.emergency_contact_name, e.emergency_contact_phone, minutes(e.created_at)]),
      };
    });
  }

  @Get('hr/shifts/export') @RequirePermission('hr.shifts.view', 'hr.shifts.export')
  shifts(@Res() _res: Response) {
    return this.exports.list('تقرير الورديات', async () => {
      const rows = await read<Record<'name' | 'name_ar' | 'shift_type' | 'color' | 'description', string | null> & Record<'start_time' | 'end_time' | 'break_start_time' | 'break_end_time' | 'created_at', Date | null> & { id: bigint; duration_minutes: number | null; break_duration_minutes: number | null; working_days: unknown; is_active: boolean; people: number }>(sql`
        select shifts.*, (select count(*) from employee_shifts e join users u on u.id = e.user_id and u.deleted_at is null where e.shift_id = shifts.id and e.is_active)::int as people from shifts
        where ${this.live('shifts')} and ${this.words('shifts.name', 'shifts.name_ar')} and ${one('shift_type') ? sql`shifts.shift_type = ${one('shift_type')}` : sql`true`} and ${this.active('shifts', 'true')} order by shifts.created_at desc nulls first, shifts.id desc ${limit}`);
      return {
        title: 'تقرير الورديات', name: 'shifts', filters: filters('search', 'shift_type', 'is_active'),
        columns: ['ID', 'الاسم', 'الاسم بالعربية', 'نوع الوردية', 'وقت البداية', 'وقت النهاية', 'مدة الوردية (دقيقة)', 'وقت بداية الاستراحة', 'وقت نهاية الاستراحة', 'مدة الاستراحة (دقيقة)', 'أيام العمل', 'نشط', 'عدد الموظفين النشطين', 'اللون', 'الوصف', 'تاريخ الإنشاء'],
        rows: rows.map((s) => [s.id, s.name, s.name_ar, s.shift_type, clock(s.start_time), clock(s.end_time), s.duration_minutes, clock(s.break_start_time), clock(s.break_end_time), s.break_duration_minutes, Array.isArray(s.working_days) ? s.working_days.join('، ') : '', yes(s.is_active), s.people, s.color, s.description, minutes(s.created_at)]),
      };
    });
  }

  @Get('hr/leaves/export') @RequirePermission('hr.leaves.export')
  leaves(@Res() _res: Response) {
    return this.exports.list('تقرير الإجازات', async () => {
      const user = currentUser(); const everyone = user.can('hr.leaves.view_all');
      const [from, to] = [asked('date_from'), asked('date_to')];
      const where = [
        this.live('leaves'), !everyone ? sql`leaves.user_id = ${user.id}` : asked('user_id') ? sql`leaves.user_id = ${idOf('user_id')}` : sql`true`, one('status') ? sql`leaves.status = ${one('status')}` : sql`true`, one('leave_type_id') ? sql`leaves.leave_type_id = ${idOf('leave_type_id')}` : sql`true`,
        isDay(asked('start_date')) ? sql`leaves.start_date >= ${asked('start_date')}::date` : sql`true`, isDay(asked('end_date')) ? sql`leaves.end_date <= ${asked('end_date')}::date` : sql`true`,
        isDay(from) && isDay(to) ? any(sql`leaves.start_date between ${from}::date and ${to}::date`, sql`leaves.end_date between ${from}::date and ${to}::date`, sql`leaves.start_date <= ${from}::date and leaves.end_date >= ${to}::date`) : sql`true`,
      ];
      const rows = await read<{ id: bigint; person: string | null; code: string | null; type: string | null; start_date: Date | null; end_date: Date | null; total_days: number; is_paid: boolean; status: string; reason: string | null; approver: string | null; created_at: Date | null }>(sql`
        select leaves.*, ${this.name('users', sql`leaves.user_id`)} as person, ${this.name('users', sql`leaves.user_id`, 'employee_code')} as code, (select coalesce(t.name_ar, t.name) from leave_types t where t.id = leaves.leave_type_id) as type, ${this.name('users', sql`leaves.approved_by`)} as approver
        from leaves where ${all(...where)} order by leaves.created_at desc nulls first, leaves.id desc ${limit}`);
      return {
        title: 'تقرير الإجازات', name: 'leaves', filters: { ...filters('status', 'leave_type_id', 'user_id', 'start_date', 'end_date', 'date_from', 'date_to'), ...(everyone ? {} : { user_id: Number(user.id) }) },
        columns: ['ID', 'الموظف', 'كود الموظف', 'نوع الإجازة', 'من تاريخ', 'إلى تاريخ', 'عدد الأيام', 'مدفوعة', 'الحالة', 'السبب', 'الموافق', 'تاريخ الإنشاء'],
        rows: rows.map((l) => [l.id, l.person, l.code, l.type, day(l.start_date), day(l.end_date), l.total_days, yes(l.is_paid), l.status, l.reason, l.approver, minutes(l.created_at)]),
      };
    });
  }

  @Get('projects/export') @RequirePermission('work.projects.export')
  projectList(@Res() _res: Response) {
    return this.exports.list('تقرير المشاريع', async () => {
      const search = one('search'); const like = (column: string, value: string) => (value.trim() ? sql`(${contains(value.trim(), column)})` : sql`true`);
      const where = all(
        this.projects.visible(), this.chosen('projects'),
        search ? any(contains(search, 'projects.name', 'projects.code', 'projects.government_entity', 'projects.city'), await this.projects.client(sql`${contains(search, 'clients.name', 'clients.company')}`)) : sql`true`,
        one('status') === 'late' ? sql`projects.status not in ('completed', 'cancelled') and projects.end_date < ${this.projects.today()}::date` : one('status') ? sql`projects.status = ${one('status')}` : sql`true`,
        like('projects.government_entity', one('government_entity')), like('projects.city', one('city')), idOf('branch_id') > 0n ? await this.projects.client(sql`clients.branch_id = ${idOf('branch_id')}`) : sql`true`,
      );
      const column = PROJECT_ORDER[asked('sort_by')]; const order = sql`order by ${raw(`projects.${column ?? 'created_at'}`)} ${column ? direction('sort_direction', 'desc') : raw('desc')}, projects.id desc ${limit}`;
      const found = await this.projects.load(await this.projects.rows(where, order));
      const ids = found.map((project) => project.id);
      const extra = new Map(ids.length ? (await read<{ id: bigint; branch: string | null; done: number; files: number }>(sql`select p.id, ${this.name('branches', sql`c.branch_id`)} as branch, (select count(*) from tasks t where t.project_id = p.id and t.deleted_at is null and t.status = 'completed')::int as done,
        (select count(*) from project_attachments a where a.project_id = p.id and a.design_type is null)::int as files from projects p left join clients c on c.id = p.client_id where p.id in (${join(ids)})`)).map((row) => [row.id, row]) : []);
      const costs = seesActual() ? new Map((await this.costs.rows(found)).map((row) => [row.id, row as { estimate?: number | null; remaining?: number | null; actual: number | null }])) : null;
      // A cost that is left out is kept from the user; an empty one is not known yet.
      const cell = (value: number | null | undefined) => (value === undefined ? '' : value ?? 'لم تُحدد');
      return {
        title: 'تقرير المشاريع', name: 'projects', filters: filters('search', 'status', 'government_entity', 'city', 'branch_id', 'sort_by', 'sort_direction', 'ids'),
        columns: ['ID', 'الكود', 'اسم المشروع', 'العميل', 'الفرع', 'الجهة', 'المدينة', 'الحالة', 'التقدم', 'تاريخ البدء', 'تاريخ الانتهاء', 'المدير', 'الفريق', 'المهام', 'المكتملة', 'المرفقات', 'الميزانية', 'العملة', 'الوصف', 'تاريخ الإنشاء', ...(costs ? ['التكلفة التقديرية', 'المصروف الفعلي', 'المتبقي'] : [])],
        rows: found.map((p) => {
          const more = extra.get(p.id)!; const cost = costs?.get(p.id);
          return [
            p.id, p.code, p.name, p.client?.name || p.client?.company, p.client ? more.branch ?? '—' : '—', p.government_entity, p.city, PROJECT[p.status] ?? p.status, progressOf(p, p.tasks), day(p.start_date), day(p.end_date), p.manager?.name, p.team.map((member) => member.name).filter(Boolean).join(' | '),
            p.tasks.length, more.done, more.files, hidesBudget(p) ? '' : float((p.budget as { total?: unknown } | null)?.total), p.currency, p.description, minutes((p as projects).created_at), ...(costs ? [cell(cost?.estimate), cost?.actual, cell(cost?.remaining)] : []),
          ];
        }),
      };
    });
  }

  @Get('work/tasks/export') @RequirePermission('work.tasks.export')
  taskList(@Res() _res: Response) {
    return this.exports.list('تقرير المهام', async () => {
      const user = currentUser(); const search = one('search'); const base = await this.scope.base();
      const prefix = text(await setting('projects.task_prefix')) || 'TSK-';
      const code = new RegExp(`^#?\\s*${prefix.replace(/-+$/, '').replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}\\s*-?\\s*\\d{4}\\s*-?\\s*0*(\\d{1,18})\\s*$`, 'iu').exec(search)?.[1];
      const project = (where: Sql) => sql`exists (select 1 from projects where projects.id = tasks.project_id and ${this.live('projects')} and (${where}))`;
      const client = (where: Sql) => project(sql`exists (select 1 from clients where clients.id = projects.client_id and ${base} and (${where}))`);
      const where = [
        this.live('tasks'), user.limitedToOwnProjects ? any(sql`tasks.assigned_to = ${user.id}`, sql`exists (select 1 from task_subtasks s where s.task_id = tasks.id and s.assigned_to = ${user.id})`) : sql`true`,
        search ? any(contains(search, 'tasks.name'), project(contains(search, 'projects.name')), client(contains(search, 'clients.name', 'clients.company')), sql`exists (select 1 from users where users.id = tasks.assigned_to and users.deleted_at is null and (${contains(search, 'users.name')}))`, code ? sql`tasks.id = ${BigInt(code)}` : sql`false`) : sql`true`,
        ...['status', 'priority'].map((column) => (one(column) ? sql`${raw(`tasks.${column}`)} = ${one(column)}` : sql`true`)), one('project_id') ? sql`tasks.project_id = ${idOf('project_id')}` : sql`true`, one('client_id') ? project(sql`projects.client_id = ${idOf('client_id')}`) : sql`true`,
        ...['government_entity', 'city'].map((column) => (one(column) ? sql`(${contains(one(column), `tasks.${column}`)})` : sql`true`)), one('overdue') ? sql`tasks.due_date < ${this.projects.today()}::date and tasks.status not in ('completed', 'cancelled')` : sql`true`,
      ];
      const rows = await read<Record<'name' | 'project' | 'assignee' | 'client' | 'company' | 'branch' | 'government_entity' | 'city', string | null> & { id: bigint; status: string; priority: string; due_date: Date | null; created_at: Date | null; parts: number; done: number }>(sql`
        select tasks.*, projects.name as project, clients.name as client, clients.company, ${this.name('branches', sql`clients.branch_id`)} as branch, ${this.name('users', sql`tasks.assigned_to`)} as assignee,
          (select count(*) from task_subtasks s where s.task_id = tasks.id)::int as parts, (select count(*) from task_subtasks s where s.task_id = tasks.id and s.is_completed)::int as done
        from tasks left join projects on projects.id = tasks.project_id and ${this.live('projects')} left join clients on clients.id = projects.client_id and ${base}
        where ${all(...where)} order by ${raw(`tasks.${TASK_ORDER[asked('sort')] ?? 'created_at'}`)} ${direction('direction', 'desc')}, tasks.id desc ${limit}`);
      const [half, review] = [float((await setting('projects.progress_in_progress')) ?? 50), float((await setting('projects.progress_review')) ?? 75)];
      const done: Record<string, number> = { in_progress: half, review, completed: 100 };
      const year = this.projects.now().getUTCFullYear();
      return {
        title: 'تقرير المهام', name: 'tasks', filters: await this.taskFilters(base), widths: ['17%', '11%', '8%', '10%', '9%', '8%', '7%', '5%', '8%', '8%', '7%', '6%', '10%'], classes: ['text-main', 'text', 'text', 'text', 'text', 'text', 'text', 'num', 'date', 'text', 'text', 'num', 'datetime'],
        columns: ['المهمة', 'العميل', 'الفرع', 'المشروع', 'المسؤول', 'الحالة', 'الأولوية', 'التقدم', 'تاريخ الاستحقاق', 'الجهة', 'المدينة', 'المهام الفرعية', 'تاريخ الإنشاء'],
        rows: rows.map((t) => {
          const name = (t.name ?? '').replace(/\s+/gu, ' ').trim(); const [client, company] = [(t.client ?? '').trim(), (t.company ?? '').trim()];
          return [
            `${prefix}${t.created_at?.getUTCFullYear() ?? year}-${String(t.id).padStart(4, '0')} — ${name.length > 72 ? `${name.slice(0, 71)}…` : name}`, client && company ? `${client} (${company})` : client || company || '—', t.branch || '—', t.project || '—', t.assignee || '—',
            TASK[t.status] ?? t.status, PRIORITY[t.priority] ?? t.priority, `${t.parts ? round((t.done / t.parts) * 100, 0) : done[t.status] ?? 0}%`, day(t.due_date) ?? '—', t.government_entity || '—', t.city || '—', t.parts ? `${t.done} / ${t.parts}` : '—', t.created_at ? systemDateTime(t.created_at) : '—',
          ];
        }),
      };
    });
  }
  private async taskFilters(base: Sql) {
    const named: Record<string, [string, ((value: string) => Promise<string> | string)?]> = {
      search: ['بحث'], status: ['الحالة', (v) => TASK[v] ?? v], priority: ['الأولوية', (v) => PRIORITY[v] ?? v],
      project_id: ['المشروع', async (v) => (await read<{ name: string }>(sql`select name from projects where id = ${idOf('project_id')} and ${this.live('projects')}`))[0]?.name || v], client_id: ['العميل', async (v) => (await read<{ name: string }>(sql`select name from clients where id = ${idOf('client_id')} and ${base}`))[0]?.name || v],
      government_entity: ['الجهة'], city: ['المدينة'], overdue: ['متأخرة فقط', (v) => (['1', 'true'].includes(v) ? 'نعم' : 'لا')], sort: ['الترتيب'], direction: ['الاتجاه', (v) => (v.toLowerCase() === 'asc' ? 'تصاعدي' : 'تنازلي')],
    };
    return Object.fromEntries(await Promise.all(Object.entries(named).filter(([key]) => asked(key)).map(async ([key, [label, show = String]]) => [label, await show(asked(key))] as const)));
  }

  @Get('work/contracts/export') @RequirePermission('work.contracts.export')
  contracts(@Res() _res: Response) {
    return this.exports.list('تقرير العقود', async () => {
      const search = one('search'); const base = await this.scope.base();
      const where = [this.live('contracts'), this.chosen('contracts'), one('status') ? sql`contracts.status = ${one('status')}` : sql`true`, search ? any(contains(search, 'contracts.contract_number', 'contracts.subject'), sql`clients.id is not null and (${contains(search, 'clients.name', 'clients.company')})`) : sql`true`];
      const rows = await read<Record<'contract_number' | 'subject' | 'title' | 'client' | 'company' | 'type' | 'currency' | 'status' | 'location_link' | 'description' | 'terms' | 'creator', string | null> & { id: bigint; value: Money; start_date: Date | null; end_date: Date | null; files: number; created_at: Date | null }>(sql`
        select contracts.*, clients.name as client, clients.company, ${this.name('users', sql`contracts.created_by`)} as creator, (select count(*) from contract_attachments a where a.contract_id = contracts.id)::int as files
        from contracts left join clients on clients.id = contracts.client_id and ${base} where ${all(...where)} order by contracts.created_at desc nulls first, contracts.id desc ${limit}`);
      return {
        title: 'تقرير العقود', name: 'contracts', filters: filters('search', 'status', 'ids'), columns: ['ID', 'رقم العقد', 'الموضوع', 'العنوان', 'العميل', 'النوع', 'القيمة', 'العملة', 'الحالة', 'تاريخ البدء', 'تاريخ الانتهاء', 'المرفقات', 'الموقع', 'الوصف', 'الشروط', 'المنشئ', 'تاريخ الإنشاء'],
        rows: rows.map((c) => [c.id, c.contract_number, c.subject, c.title, c.client || c.company, c.type, plain(c.value), c.currency, CONTRACT[c.status!] ?? c.status, day(c.start_date), day(c.end_date), c.files, c.location_link, c.description, c.terms, c.creator, minutes(c.created_at)]),
      };
    });
  }

  @Get('work/timesheet/export') @RequirePermission('work.timesheets.export')
  timesheets(@Res() _res: Response) {
    return this.exports.list('تقرير سجلات الوقت', async () => {
      const user = currentUser(); const person = user.isAdmin ? (one('user_id') ? idOf('user_id') : null) : user.id;
      const rows = await read<Record<'person' | 'project' | 'task' | 'description' | 'status' | 'delay_notes' | 'approver', string | null> & Record<'date' | 'start_time' | 'end_time' | 'approved_at' | 'created_at', Date | null> & { id: bigint; hours: Money; progress_percentage: unknown; is_delayed: boolean }>(sql`
        select timesheets.*, ${this.name('users', sql`timesheets.user_id`)} as person, (select name from projects where projects.id = timesheets.project_id and ${this.live('projects')}) as project, (select name from tasks where tasks.id = timesheets.task_id and ${this.live('tasks')}) as task, ${this.name('users', sql`timesheets.approved_by`)} as approver
        from timesheets where ${this.live('timesheets')} and ${person === null ? sql`true` : sql`timesheets.user_id = ${person}`} and ${one('status') ? sql`timesheets.status = ${one('status')}` : sql`true`} order by timesheets.date desc nulls first, timesheets.id desc ${limit}`);
      return {
        title: 'تقرير سجلات الوقت', name: 'timesheets', filters: { ...filters('status', 'user_id'), ...(user.isAdmin ? {} : { user_id: String(user.id) }) },
        columns: ['ID', 'الموظف', 'المشروع', 'المهمة', 'التاريخ', 'وقت البدء', 'وقت الانتهاء', 'الساعات', 'الوصف', 'نسبة التقدم', 'الحالة', 'متأخر', 'ملاحظات التأخير', 'المعتمد', 'تاريخ الاعتماد', 'تاريخ الإنشاء'],
        rows: rows.map((t) => [t.id, t.person, t.project, t.task, day(t.date), clock(t.start_time), clock(t.end_time), plain(t.hours), t.description, t.progress_percentage, t.status, yes(t.is_delayed), t.delay_notes, t.approver, minutes(t.approved_at), minutes(t.created_at)]),
      };
    });
  }

  @Get('hr/attendance/export') @RequirePermission('hr.attendance.view', 'hr.attendance.export')
  attendance(@Res() _res: Response) {
    return this.exports.list('تقرير الحضور', async () => {
      const user = currentUser(); const everyone = user.can('hr.attendance.view_all');
      const where = [
        this.live('attendances'), !everyone ? sql`attendances.user_id = ${user.id}` : one('user_id') ? sql`attendances.user_id = ${idOf('user_id')}` : sql`true`, one('department_id') ? sql`users.department_id = ${idOf('department_id')}` : sql`true`,
        isDay(asked('date_from')) ? sql`attendances.date >= ${asked('date_from')}::date` : sql`true`, isDay(asked('date_to')) ? sql`attendances.date <= ${asked('date_to')}::date` : sql`true`,
        one('status') ? sql`attendances.status = ${one('status')}` : sql`true`, asked('is_late') ? sql`attendances.is_late = ${flagged(asked('is_late'))}` : sql`true`,
      ];
      const rows = await read<Record<'person' | 'code' | 'department' | 'designation' | 'status' | 'work_from' | 'notes', string | null> & { date: Date; check_in: Date | null; check_out: Date | null; is_late: boolean; is_early_leave: boolean } & Record<'total_hours' | 'overtime_minutes' | 'late_minutes' | 'early_leave_minutes', number | null>>(sql`
        select attendances.*, users.name as person, users.employee_code as code, ${this.name('departments', sql`users.department_id`)} as department, ${this.name('designations', sql`users.designation_id`, 'coalesce(name_ar, name)')} as designation
        from attendances left join users on users.id = attendances.user_id and users.deleted_at is null where ${all(...where)} order by attendances.date desc, attendances.check_in desc nulls first, attendances.id desc ${limit}`);
      return {
        title: 'تقرير الحضور', name: 'attendance', filters: { ...filters('user_id', 'department_id', 'date_from', 'date_to', 'status', 'is_late'), ...(everyone ? {} : { user_id: String(user.id) }) },
        columns: ['التاريخ', 'الموظف', 'كود الموظف', 'القسم', 'المسمى الوظيفي', 'وقت الحضور', 'وقت الانصراف', 'ساعات العمل', 'الوقت الإضافي', 'الحالة', 'متأخر', 'دقائق التأخير', 'انصراف مبكر', 'دقائق الانصراف المبكر', 'مكان العمل', 'ملاحظات'],
        rows: rows.map((a) => [day(a.date), a.person, a.code, a.department, a.designation, clock(a.check_in), clock(a.check_out), clockOf(a.total_hours), clockOf(a.overtime_minutes), a.status, yes(a.is_late), a.late_minutes, yes(a.is_early_leave), a.early_leave_minutes, a.work_from, a.notes]),
      };
    });
  }
  /** The same file for a form that sends its filters. */
  @Post('hr/attendance/export') @RequirePermission('hr.attendance.view', 'hr.attendance.export')
  attendanceForm(@Res() res: Response) { const { req } = web(); Object.defineProperty(req, 'query', { value: { ...req.query, ...(req.body as object) } }); return this.attendance(res); }

  private salaryRows = async (where: Sql[], order: Sql) => read<Record<'person' | 'code' | 'branch' | 'department' | 'status' | 'processor' | 'notes', string | null> & Record<'base_salary' | 'bonuses' | 'overtime' | 'deductions' | 'net_salary', Money> & { id: bigint; year: number; month: number; breakdown: unknown; payment_date: Date | null; created_at: Date | null }>(sql`
    select salaries.*, users.name as person, users.employee_code as code, ${this.name('branches', sql`users.branch_id`)} as branch, ${this.name('departments', sql`users.department_id`)} as department, ${this.name('users', sql`salaries.processed_by`)} as processor
    from salaries left join users on users.id = salaries.user_id and users.deleted_at is null where ${all(this.scope.own('salaries'), ...where)} ${order} ${limit}`);

  @Get('hr/salaries/export') @RequirePermission('hr.salaries.export')
  salaries(@Res() _res: Response) {
    return this.exports.list('تقرير الرواتب', async () => {
      const user = currentUser(); const own = user.branchScope; const { user_ids: chosen } = web().req.query;
      const ids = (Array.isArray(chosen) ? chosen : []).map((id) => BigInt(typeof id === 'string' ? /^\d{1,18}/.exec(id)?.[0] ?? 0 : 0)).filter((id) => id > 0n);
      const where = [
        ...(user.seesAllSalaries ? [
          own === null ? sql`true` : sql`users.branch_id = ${own}`, one('branch_id') ? sql`users.branch_id = ${idOf('branch_id')}` : sql`true`, one('user_id') ? sql`salaries.user_id = ${idOf('user_id')}` : sql`true`,
          ids.length ? sql`salaries.user_id in (${join(ids)})` : sql`true`, one('department_id') ? sql`users.department_id = ${idOf('department_id')}` : sql`true`,
        ] : [sql`salaries.user_id = ${user.id}`]),
        one('status') ? sql`salaries.status = ${one('status')}` : sql`true`, one('year') ? sql`salaries.year = ${idOf('year')}` : sql`true`, one('month') ? sql`salaries.month = ${idOf('month')}` : sql`true`,
      ];
      const rows = await this.salaryRows(where, sql`order by salaries.id`);
      return {
        title: 'تقرير الرواتب', name: 'salaries', filters: filters('branch_id', 'user_id', 'user_ids', 'department_id', 'status', 'year', 'month'),
        columns: ['ID', 'الموظف', 'كود الموظف', 'الفرع', 'القسم', 'السنة', 'الشهر', 'الراتب الأساسي', 'المكافآت', 'الساعات الإضافية', 'الخصومات', 'صافي الراتب', 'الحالة', 'تاريخ الدفع', 'المعالج بواسطة', 'ملاحظات', 'تاريخ الإنشاء'],
        rows: rows.map((s) => [s.id, s.person, s.code, s.branch, s.department, s.year, s.month, money(s.base_salary), money(s.bonuses), money(s.overtime), money(s.deductions), money(s.net_salary), SALARY[s.status!] ?? 'غير محدد', day(s.payment_date), s.processor, s.notes, minutes(s.created_at)]),
      };
    });
  }

  @Get('hr/salaries/inventory/export') @RequirePermission('hr.salaries.export')
  salariesInventory(@Res() _res: Response) {
    return this.exports.list('تقرير جرد المرتبات', async () => {
      const user = currentUser(); const own = user.branchScope; const now = this.projects.now();
      const [year, month] = [asked('year') ? idOf('year') : BigInt(now.getUTCFullYear()), asked('month') ? idOf('month') : BigInt(now.getUTCMonth() + 1)];
      const where = [sql`salaries.year = ${year}`, sql`salaries.month = ${month}`, user.seesAllSalaries ? sql`true` : sql`salaries.user_id = ${user.id}`, own === null ? sql`true` : sql`users.branch_id = ${own}`, one('department_id') ? sql`users.department_id = ${idOf('department_id')}` : sql`true`];
      const rows = await this.salaryRows(where, sql`order by salaries.user_id, salaries.id`);
      return {
        title: 'تقرير جرد المرتبات', name: 'salaries_inventory', filters: { year: asked('year') || Number(year), month: asked('month') || Number(month), ...(asked('department_id') ? { department_id: asked('department_id') } : {}) },
        columns: ['ID', 'الموظف', 'كود الموظف', 'القسم', 'السنة', 'الشهر', 'الراتب الأساسي', 'المكافآت', 'الساعات الإضافية', 'إجمالي استحقاق', 'زيادات عن الأساسي', 'الخصومات', 'صافي الراتب', 'فرق صافي عن الأساسي', 'الحالة', 'تاريخ الدفع', 'المعالج بواسطة', 'تفاصيل الاستحقاقات/الخصومات', 'ملاحظات'],
        rows: rows.map((s) => {
          const lines = salaryLines(s); const base = float(s.base_salary); const income = sum(lines.filter((line) => line.type === 'income').map((line) => line.value));
          const gross = income > 0.0001 ? income : base + float(s.bonuses) + float(s.overtime);
          return [
            s.id, s.person, s.code, s.department, s.year, s.month, money(base), money(s.bonuses), money(s.overtime), money(gross), money(Math.max(0, round(gross - base))), money(s.deductions), money(s.net_salary), money(round(float(s.net_salary) - base)), SALARY[s.status!] ?? 'غير محدد', day(s.payment_date), s.processor,
            lines.map((line) => `${line.type === 'deduction' ? 'خصم' : 'إضافة'}: ${line.label} (${line.value})`).join(' | '), s.notes,
          ];
        }),
      };
    });
  }

  @Get('leads/export') @RequirePermission('clients.export')
  clients(@Res() _res: Response) {
    const user = currentUser(); const potential = asked('potential');
    if ((potential && !user.can('leads.view')) || (potential !== '1' && !user.can('clients.view'))) throw new Refused();
    return this.exports.list('تقرير العملاء', async () => {
      const ids = await this.clientLists.exported(MOST_ROWS); const number = (table: string, deletes = true) => this.count(table, 'client_id', sql`clients.id`, sql`true`, deletes);
      const rows = ids.length ? await read<Record<'name' | 'company' | 'branch' | 'email' | 'phone' | 'status' | 'activity_type' | 'website' | 'whatsapp' | 'facebook' | 'instagram' | 'tax_number', string | null> & Record<'projects' | 'contracts' | 'invoices' | 'tickets' | 'documents', number> & { id: bigint; sort_order: number | null; created_at: Date | null }>(sql`
        select clients.*, ${this.name('branches', sql`clients.branch_id`)} as branch, ${number('projects')} as projects, ${number('contracts')} as contracts, ${number('invoices')} as invoices, ${number('tickets')} as tickets, (select count(*) from client_documents d where d.client_id = clients.id)::int as documents
        from clients where clients.id in (${join(ids)})`) : [];
      const by = new Map(rows.map((row) => [row.id, row]));
      return {
        title: 'تقرير العملاء', name: 'clients', filters: filters('search', 'status', 'lead_status_id', 'branch_id', 'government_entity', 'segment', 'assigned_to', 'source', 'priority', 'created', 'sort', 'direction', 'potential'),
        columns: ['ID', 'الترتيب', 'الاسم', 'الشركة', 'الفرع', 'البريد الإلكتروني', 'الهاتف', 'الحالة', 'نوع النشاط', 'الموقع الإلكتروني', 'واتساب', 'فيسبوك', 'إنستغرام', 'الرقم الضريبي', 'المشاريع', 'العقود', 'الفواتير', 'التذاكر', 'المستندات', 'تاريخ الإنشاء'],
        rows: ids.flatMap((id) => by.get(id) ?? []).map((c) => [c.id, (c.sort_order ?? 0) + 1, c.name, c.company, c.branch, c.email, c.phone, CLIENT[c.status!] ?? 'غير محدد', c.activity_type, c.website, c.whatsapp, c.facebook, c.instagram, c.tax_number, c.projects, c.contracts, c.invoices, c.tickets, c.documents, minutes(c.created_at)]),
      };
    });
  }

  @Get('finance/invoices/export') @RequirePermission('finance.invoices.export')
  invoices(@Res() _res: Response) {
    return this.exports.list('تقرير الفواتير', async () => {
      const base = await this.scope.base(); const column = INVOICE_ORDER.includes(asked('sort')) ? asked('sort') : 'created_at';
      const where = [this.finance.rows('invoices'), this.words('invoices.invoice_number', 'invoices.client_name', 'invoices.client_email'), one('client_id') ? sql`invoices.client_id = ${idOf('client_id')}` : sql`true`, one('status') ? sql`invoices.status = ${one('status')}` : sql`true`];
      const rows = await read<Record<'invoice_number' | 'client_name' | 'client_email' | 'client' | 'email' | 'currency' | 'status', string | null> & { id: bigint; total: Money } & Record<'invoice_date' | 'due_date' | 'created_at', Date | null>>(sql`
        select invoices.*, clients.name as client, clients.email from invoices left join clients on clients.id = invoices.client_id and ${base} where ${all(...where)} order by ${raw(`invoices.${column}`)} ${direction('direction', 'desc')}, invoices.id desc ${limit}`);
      return {
        title: 'تقرير الفواتير', name: 'invoices', filters: filters('search', 'status', 'client_id', 'sort', 'direction'), columns: ['ID', 'رقم الفاتورة', 'العميل', 'البريد', 'المبلغ', 'العملة', 'الحالة', 'تاريخ الفاتورة', 'تاريخ الاستحقاق', 'تاريخ الإنشاء'],
        rows: rows.map((i) => [i.id, i.invoice_number, i.client_name || i.client, i.client_email || i.email, float(i.total), i.currency ?? '', i.status, day(i.invoice_date), day(i.due_date), minutes(i.created_at)]),
      };
    }, 'pdf');
  }
}

/** A file that was made in the background. Its secret address is what protects it, so it opens without signing in. */
@Controller('exports/download')
@Screen('any')
export class ExportDownloadController {
  constructor(private readonly exports: Exports, private readonly web: WebService) {}
  @Get(':token') @RequirePermission(OWN_RULE)
  async download(@Param('token') token: string, @Res() _res: Response) {
    const file = await this.exports.take(token);
    if (!file) return this.web.redirect(web().account ? '/dashboard' : '/', { error: 'رابط التحميل منتهي أو غير صالح.' });
    const type = /\.pdf$/i.test(file.filename) ? 'application/pdf' : /\.csv$/i.test(file.filename) ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    return this.web.download(file.filename, type, file.bytes);
  }
}

/** What a salary is made of: Salary::getBreakdown(). Lines of one key count once, the last of them. */
function salaryLines({ base_salary: base, bonuses, overtime, deductions, breakdown }: Record<'base_salary' | 'bonuses' | 'overtime' | 'deductions', Money> & { breakdown: unknown }) {
  const lines = new Map<string, { label: string; value: number; type: string }>([['base_salary', { label: 'الراتب الأساسي', value: float(base), type: 'income' }]]);
  if (float(bonuses) > 0) lines.set('bonuses', { label: 'المكافآت', value: float(bonuses), type: 'income' });
  if (float(overtime) > 0) lines.set('overtime', { label: 'ساعات إضافية', value: float(overtime), type: 'income' });
  for (const { key, value, type, label } of linesOf(breakdown) as (Item & { label?: string })[]) if (key && float(value) !== 0) lines.set(`item_${key}`, { label: label ?? key, value: float(value), type: type ?? 'income' });
  const rest = float(deductions) - sum([...lines.values()].filter((line) => line.type === 'deduction').map((line) => line.value));
  if (rest > 0.01) lines.set('deductions_other', { label: 'خصومات أخرى', value: round(rest), type: 'deduction' });
  return [...lines.values()];
}
