import { Controller, Get, Param, Res } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { secondText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { float, round } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, any } from '../clients/client-scope';
import { Projects, day } from '../work/projects.service';

const { sql } = Prisma;
const NAMES = { select: { id: true, name: true } } as const;
/** Only titles have an Arabic name. */
const named = (row: { id: bigint; name: string } | null) => row && { ...row, name_ar: null };
const A_PAGE = 10;
const stamp = (time: Date | null) => time && secondText(time);

/** A person with their projects and tasks at a glance: App\Http\Controllers\UserController. */
@Controller('user')
@Screen('signed-in')
export class UserPageController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects) {}

  @Get(':id') @RequirePermission('users.view')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const viewer = currentUser();
    const { db } = context();
    const person = await db.users.findFirst({ where: { id: BigInt(id), deleted_at: null, ...(viewer.tenantId === null ? {} : { tenant_id: viewer.tenantId }) } });
    if (!person) throw new NotFound(NOT_FOUND_MESSAGE);
    if (person.id !== viewer.id && !viewer.isAdmin && !viewer.can('hr.employees.view')) throw new Refused('Unauthorized: You can only view your own profile');
    const seesSalary = viewer.seesSalaryOf(person.id);
    const own = { where: { user_id: person.id } };
    const pick = (row: bigint | null) => ({ where: { id: row ?? -1n }, ...NAMES });
    const mine = sql`(projects.project_manager_id = ${person.id} or projects.created_by = ${person.id} or exists (select 1 from project_user pu where pu.project_id = projects.id and pu.user_id = ${person.id}))`;
    const theirs = all(this.projects.live(), mine);
    const live = sql`tasks.deleted_at is null and ${this.projects.own('tasks')}`;
    const tasks = all(live, any(sql`tasks.assigned_to = ${person.id}`, sql`exists (select 1 from projects where projects.id = tasks.project_id and ${theirs})`));
    const since = new Date(`${this.projects.today()}T00:00:00Z`); since.setUTCDate(since.getUTCDate() - 30);
    const [[projectCount], [taskCount], days, salary, salaries, recent, given, lately, done, roles, department, branch, designation] = await Promise.all([
      db.$queryRaw<Record<'total' | 'completed' | 'active', bigint>[]>`select count(*) as total, count(*) filter (where status = 'completed') as completed, count(*) filter (where status = 'active') as active from projects where ${theirs}`,
      db.$queryRaw<Record<'total' | 'completed' | 'pending' | 'in_progress', bigint>[]>`select count(*) as total, count(*) filter (where status = 'completed') as completed, count(*) filter (where status = 'todo') as pending, count(*) filter (where status = 'in_progress') as in_progress from tasks where ${tasks}`,
      this.prisma.db.attendances.groupBy({ by: ['status'], where: { user_id: person.id, date: { gte: since }, deleted_at: null }, _count: true }),
      seesSalary ? this.prisma.db.salaries.findFirst({ ...own, orderBy: { created_at: 'desc' } }) : null, seesSalary ? this.prisma.db.salaries.count(own) : 0,
      this.projects.rows(theirs, sql`order by projects.created_at desc, projects.id desc limit ${A_PAGE}`), db.$queryRaw<Prisma.tasksGetPayload<object>[]>`select tasks.* from tasks where ${tasks} order by tasks.created_at desc, tasks.id desc limit ${A_PAGE}`,
      this.projects.rows(theirs, sql`order by projects.updated_at desc nulls last, projects.id desc limit 5`), db.$queryRaw<Prisma.tasksGetPayload<object>[]>`select tasks.* from tasks where ${live} and tasks.assigned_to = ${person.id} order by tasks.updated_at desc nulls last, tasks.id desc limit 5`,
      db.roles.findMany({ where: { deleted_at: null, user_role: { some: { user_id: person.id } } }, orderBy: { id: 'asc' }, select: { id: true, name: true, name_ar: true, slug: true, description: true, description_ar: true } }),
      this.prisma.db.departments.findFirst(pick(person.department_id)), this.prisma.db.branches.findFirst(pick(person.branch_id)), this.prisma.db.designations.findFirst({ where: { id: person.designation_id ?? -1n }, select: { ...NAMES.select, name_ar: true } }),
    ]);
    const counted = <T extends string>(row: Record<T, bigint> | undefined) => Object.fromEntries(Object.entries(row!).map(([name, n]) => [name, Number(n)]));
    const attended = (status?: string) => days.filter((row) => !status || row.status === status).reduce((sum, row) => sum + row._count, 0);
    const of = new Map((await this.projects.rows(all(this.projects.live(), sql`projects.id = any(${given.map((task) => task.project_id)}::bigint[])`))).map((row) => [row.id, row]));
    const people = await this.projects.users(given.map((task) => task.assigned_to));
    return this.web.page('pages/apps/user/view/[id]', {
      user: {
        ...Object.fromEntries((['id', 'name', 'first_name', 'last_name', 'email', 'phone', 'role', 'status', 'profile_picture', 'employee_code', 'gender', 'employment_type', 'address', 'city', 'postal_code', 'emergency_contact_name', 'emergency_contact_phone'] as const).map((field) => [field, person[field]])),
        date_of_birth: day(person.date_of_birth), joining_date: day(person.joining_date), termination_date: day(person.termination_date), last_activity_at: stamp(person.last_activity_at), created_at: stamp(person.created_at), updated_at: stamp(person.updated_at), salary: seesSalary ? person.salary && person.salary.toFixed(2) : null, roles, department: named(department), branch: named(branch), designation,
      },
      stats: {
        projects: counted(projectCount), tasks: counted(taskCount), attendance: { total_days: attended(), present_days: attended('present'), absent_days: attended('absent'), attendance_rate: attended() ? round((attended('present') / attended()) * 100) : 0 },
        salary: seesSalary ? { latest: salary && { amount: float(salary.net_salary), month: salary.month, year: salary.year }, total_count: salaries } : null,
      },
      projects: (await this.projects.load(recent)).map(({ client, manager, team, ...row }) => ({
        id: row.id, code: row.code, name: row.name, status: row.status, progress: row.progress ?? 0, start_date: day(row.start_date), end_date: day(row.end_date), client: client && { id: client.id, name: client.name }, project_manager: manager && { id: manager.id, name: manager.name }, team_members_count: team.length,
      })),
      tasks: given.map((row) => {
        const project = of.get(row.project_id);
        const assignee = people.get(row.assigned_to!);
        return { id: row.id, title: row.name, description: row.description, status: row.status, priority: row.priority, due_date: day(row.due_date), project: project ? { id: project.id, name: project.name, code: project.code } : null, assigned_to: assignee ? { id: assignee.id, name: assignee.name } : null };
      }),
      recentActivity: [
        ...lately.map((row) => ({ type: 'project', title: `تم تحديث المشروع: ${row.name}`, description: `المشروع: ${row.code}`, date: stamp(row.updated_at), icon: 'tabler-folder', color: 'primary' })),
        ...done.map((row) => ({ type: 'task', title: `تم تحديث المهمة: ${row.name}`, description: `الحالة: ${row.status}`, date: stamp(row.updated_at), icon: 'tabler-checklist', color: 'info' })),
      ].sort((a, b) => (b.date ?? '').localeCompare(a.date ?? '')).slice(0, A_PAGE),
    });
  }
}
