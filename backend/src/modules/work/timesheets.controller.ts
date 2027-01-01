import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, timesheets } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { currentUser, web } from '../../common/context';
import { amount, between, clockTime, date, exists, flag, formBody, integer, nullable, oneOf, parseDay, required, string, text, timeOfDay, validForm } from '../../common/fields';
import { float, round, truthy } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { asked } from '../inventory/lookups';
import { day, Projects } from './projects.service';

const HOME = '/work/timesheet';
const [VIEW, CREATE, EDIT, DELETE, APPROVE] = ['view', 'create', 'edit', 'delete', 'approve'].map((action) => `work.timesheets.${action}`) as [string, string, string, string, string];
const DECIDED = 'تم البت في السجل';
const PAID = 'راتب هذا الشهر مصروف وقيده موزع على المشاريع، فلا يمكن تغيير ساعاته المعتمدة';
const clock = (time: Date | null) => time && time.toISOString().slice(11, 16);
/** Approves the hours of others, sees them all and may write them down for anyone. */
const isApprover = () => currentUser().isAdmin || currentUser().can(APPROVE);
/** From the start to the end. An end before the start is on the next day. */
const hoursBetween = (start: Date | null, end: Date | null) => {
  const minutes = start && end ? (end.getTime() - start.getTime()) / 60_000 : 0;
  return round((minutes < 0 ? minutes + 1440 : minutes) / 60);
};

/** Hours people worked on projects. Most come from the attendance at a project's site; these screens show them all and take the exceptions. The export stays in Laravel. */
@Controller('work/timesheet')
@Screen('signed-in')
@RequirePermission(VIEW)
export class TimesheetsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects) {}

  /** Everything for who approves; for others their own and that of the people they manage. */
  private visible = (): Prisma.timesheetsWhereInput => (isApprover() ? {} : { OR: [{ user_id: currentUser().id }, { users_timesheets_user_idTousers: { manager_id: currentUser().id, deleted_at: null } }] });
  private async find(id: string): Promise<timesheets> {
    const sheet = await this.prisma.db.timesheets.findFirst({ where: { id: BigInt(id) } });
    if (!sheet) throw new NotFound();
    return sheet;
  }
  private async open(id: string): Promise<timesheets> {
    const sheet = await this.find(id);
    if (!(await this.prisma.db.timesheets.count({ where: { AND: [{ id: sheet.id }, this.visible()] } }))) throw new Refused();
    return sheet;
  }
  /** Administrators, and anyone but the person whose hours these are: approvers and the direct manager. */
  private async mayApprove(sheet: timesheets) {
    const user = currentUser();
    if (user.isAdmin) return true;
    if (sheet.user_id === user.id) return false;
    return user.can(APPROVE) || (await this.prisma.db.users.count({ where: { id: sheet.user_id, manager_id: user.id } })) > 0;
  }
  /** The month's salary is paid and was spread over the projects by these hours. */
  private isPaid = async ({ user_id: userId, date: at }: timesheets) => (await this.prisma.db.salaries.count({ where: { user_id: userId, status: 'paid', year: at.getUTCFullYear(), month: at.getUTCMonth() + 1 } })) > 0;
  private isLocked = async (sheet: timesheets) => sheet.status === 'approved' && this.isPaid(sheet);

  private async named(rows: timesheets[]) {
    const [people, projects, tasks] = await Promise.all([
      this.projects.users(rows.flatMap((row) => [row.user_id, row.approved_by])), this.prisma.db.projects.findMany({ where: { id: { in: rows.flatMap((row) => row.project_id ?? []) } }, select: { id: true, name: true } }),
      this.prisma.db.tasks.findMany({ where: { id: { in: rows.flatMap((row) => row.task_id ?? []) } }, select: { id: true, name: true } }),
    ]);
    const person = (id: bigint | null) => { const found = people.get(id!); return found ? { id: found.id, name: found.name } : null; };
    return (row: timesheets) => ({ user: person(row.user_id), project: projects.find(({ id }) => id === row.project_id) ?? null, task: tasks.find(({ id }) => id === row.task_id) ?? null, approver: person(row.approved_by) });
  }
  private shown = (row: timesheets) => ({
    id: row.id, date: row.date, due_date: row.due_date, start_time: clock(row.start_time), end_time: clock(row.end_time), hours: row.hours.toFixed(2), description: row.description, progress_percentage: row.progress_percentage,
    status: row.status, is_delayed: row.is_delayed, delay_notes: row.delay_notes,
  });

  /** Days without a time: the edit form sends them back as it got them. */
  private opened = (row: timesheets) => ({ ...this.shown(row), date: day(row.date), due_date: day(row.due_date) });

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = this.prisma;
    const [visible, perPage, status] = [this.visible(), perPageOf(req, 15), asked('status')];
    const where = { ...visible, ...(status && { status }) };
    const count = (more: Prisma.timesheetsWhereInput = {}) => db.timesheets.count({ where: { ...visible, ...more } });
    const [rows, found, total, pending, approved, delayed] = await Promise.all([
      db.timesheets.findMany({ where, orderBy: [{ date: 'desc' }, { id: 'desc' }], take: perPage, skip: (pageOf(req) - 1) * perPage }), db.timesheets.count({ where }), count(), count({ status: 'pending' }), count({ status: 'approved' }), count({ is_delayed: true }),
    ]);
    const namesOf = await this.named(rows);
    return this.web.page('Work/Timesheets/Index', {
      timesheets: paginate(req, rows.map((row) => { const { approver: _, ...names } = namesOf(row); return { ...row, ...this.shown(row), ...names }; }), found, perPage), stats: { total, pending, approved, delayed }, filters: filtersOf(req, ['status']),
    });
  }

  private async choices() {
    const { db } = this.prisma;
    const [projects, tasks, users] = await Promise.all([
      db.projects.findMany({ orderBy: { id: 'asc' }, select: { id: true, name: true, code: true } }), db.tasks.findMany({ orderBy: { id: 'asc' }, select: { id: true, name: true, project_id: true } }),
      db.users.findMany({ orderBy: { name: 'asc' }, select: { id: true, name: true, email: true } }),
    ]);
    return { projects, tasks, users, canAssign: isApprover() };
  }
  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Work/Timesheets/Create', await this.choices()); }

  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const sheet = await this.open(id);
    return this.web.page('Work/Timesheets/Show', {
      timesheet: { ...this.opened(sheet), ...(await this.named([sheet]))(sheet), approved_at: sheet.approved_at, created_at: sheet.created_at, updated_at: sheet.updated_at }, canApprove: sheet.status === 'pending' && (await this.mayApprove(sheet)),
    });
  }
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const sheet = await this.open(id);
    return this.web.page('Work/Timesheets/Edit', { timesheet: { ...this.opened(sheet), user_id: sheet.user_id, project_id: sheet.project_id, task_id: sheet.task_id }, ...(await this.choices()) });
  }

  // Changes

  /** Either the hours or both ends of them. */
  private async form() {
    const { start_time: start, end_time: end, hours } = formBody();
    const own = { tenant_id: currentUser().tenantId ?? undefined };
    return validForm({
      user_id: nullable(...(isApprover() ? [exists('users', own)] : [])), project_id: nullable(exists('projects', own)), task_id: nullable(exists('tasks', own)), date: required(date), due_date: nullable(date),
      start_time: (end || (hours ?? null) === null ? required : nullable)(clockTime(true)), end_time: nullable(clockTime(true)), hours: (end ? nullable : required)(amount(0, 24)),
      description: nullable(string()), progress_percentage: nullable(integer, between(0, 100)), status: required(oneOf('draft', 'pending')), is_delayed: nullable(flag), delay_notes: nullable(string(1000)),
    }, { start_time: end && !start ? 'start time مطلوب عند تعبئة end time.' : 'start time مطلوب إذا لم تُكتب الساعات.', hours: 'الساعات مطلوبة إذا لم يُكتب وقت الانتهاء.' });
  }
  /** Only what the form carried. Without a number of hours they are counted from the start and the end. */
  private read(form: Record<string, unknown>, sheet?: timesheets) {
    const sent = <T>(name: string, value: (given: unknown) => T) => (form[name] === undefined ? {} : { [name]: value(form[name]) });
    const times = { start_time: sheet?.start_time ?? null, end_time: sheet?.end_time ?? null, ...sent('start_time', timeOfDay), ...sent('end_time', timeOfDay) };
    const words = (value: unknown) => value as string | null;
    return {
      ...sent('project_id', idOf), ...sent('task_id', idOf), ...sent('due_date', parseDay), ...sent('description', words), ...sent('delay_notes', words), ...sent('progress_percentage', (value) => (value === null ? null : Number(text(value)))),
      ...times, date: parseDay(form.date)!, hours: float(form.hours) > 0 ? round(float(form.hours)) : hoursBetween(times.start_time, times.end_time), status: text(form.status), is_delayed: truthy(form.is_delayed), updated_at: this.projects.now(),
    };
  }
  private for = (form: Record<string, unknown>) => (isApprover() ? idOf(form.user_id) : null);

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const form = await this.form();
    const data = this.read(form);
    await this.prisma.db.timesheets.create({ data: { ...data, user_id: this.for(form) ?? currentUser().id, created_at: data.updated_at } });
    return this.web.redirect(HOME, { success: 'تم إنشاء سجل الوقت بنجاح' });
  }

  /** Any change sends it back for approval. */
  @Patch(':id') @RequirePermission(VIEW, EDIT) patch(@Param('id') id: string, @Res() res: Response) { return this.update(id, res); }
  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const sheet = await this.open(id);
    const form = await this.form();
    if (await this.isLocked(sheet)) return this.web.back({ error: PAID });
    const person = this.for(form);
    await this.prisma.db.timesheets.updateMany({ where: { id: sheet.id }, data: { ...this.read(form, sheet), ...(person && { user_id: person }), approved_by: null, approved_at: null } });
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم تحديث سجل الوقت بنجاح' });
  }

  @Delete(':id') @RequirePermission(DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const sheet = await this.open(id);
    if (await this.isLocked(sheet)) return this.web.back({ error: PAID });
    const now = this.projects.now();
    await this.prisma.db.timesheets.updateMany({ where: { id: sheet.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف سجل الوقت بنجاح' });
  }

  /** Two decisions at once: the first one stands. */
  private async decide(id: string, status: 'approved' | 'rejected', done: string) {
    const sheet = await this.find(id);
    if (!(await this.mayApprove(sheet))) throw new Refused();
    if (sheet.status !== 'pending') return this.web.back({ error: DECIDED });
    if (status === 'approved' && (await this.isPaid(sheet))) return this.web.back({ error: PAID });
    const now = this.projects.now();
    const { count } = await this.prisma.db.timesheets.updateMany({ where: { id: sheet.id, status: 'pending' }, data: { status, updated_at: now, ...(status === 'approved' && { approved_by: currentUser().id, approved_at: now }) } });
    return this.web.back(count ? { success: done } : { error: DECIDED });
  }
  @Post(':id/approve') @HttpCode(200) async approve(@Param('id') id: string, @Res() _res: Response) { return this.decide(id, 'approved', 'تم الموافقة على سجل الوقت'); }
  @Post(':id/reject') @HttpCode(200) async reject(@Param('id') id: string, @Res() _res: Response) { return this.decide(id, 'rejected', 'تم رفض سجل الوقت'); }
}
