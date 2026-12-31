import { Controller, Delete, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import { kpi_periods, kpis, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, Check, date, eachOf, exists, flag, formBody, list, nullable, oneOf, parseDay, required, Rule, sometimes, string, text, validForm, wrongFields } from '../../common/fields';
import { float, round, truthy } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { asked, askedId } from '../inventory/lookups';
import { Projects } from '../work/projects.service';
import ui from './kpi-ui.json';
import { Kpi, KpiValues, reached, Span, STATUSES, statusOf } from './kpi-values.service';

const HOME = '/kpis';
const [VIEW, CREATE, EDIT, DELETE, MANAGE] = ['kpis.view', 'kpis.create', 'kpis.edit', 'kpis.delete', 'kpis.manage'] as const;
const SORTS = ['name', 'target_value', 'created_at', 'is_active', 'calculation_type'];
const NAMED = { select: { id: true, name: true } } as const;
const LARGEST = 9_999_999_999_999.99;
const valuesOf = (options: { value: string }[]) => options.map(({ value }) => value);
const can = () => { const user = currentUser(); return { create: user.can(CREATE), edit: user.can(EDIT), delete: user.can(DELETE), manage: user.can(MANAGE) }; };
const shownPeriod = (period: kpi_periods) => ({ id: period.id, name: period.name, period_type: period.period_type, start_date: dayText(period.start_date), end_date: dayText(period.end_date), target_value: period.target_value.toNumber(), order: period.order });

/** The parts of the rule that are kept. */
const RULE: Record<string, (own: object) => Rule> = {
  type: () => required(string(), oneOf(...valuesOf(ui.form.calculationRuleOptions))), project_id: (own) => nullable(exists('projects', own)), performance_direction: () => nullable(oneOf(...valuesOf(ui.form.performanceDirectionOptions))),
  metric: () => nullable(oneOf(...valuesOf(ui.form.hrMetricOptions))), count_incomplete_as_present: () => nullable(flag), invoice_statuses: () => nullable(list), expense_statuses: () => nullable(list), status_filter: () => nullable(list),
};
const LISTS = ['invoice_statuses', 'expense_statuses', 'status_filter'];

/** Indicators, their periods and what was measured. */
@Controller('kpis')
@Screen('signed-in')
@RequirePermission(VIEW)
export class KpisController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly values: KpiValues) {}

  private own = () => ({ tenant_id: currentUser().tenantId ?? undefined });
  private async find(id: string): Promise<kpis> {
    const kpi = await this.prisma.db.kpis.findFirst({ where: { id: BigInt(id) } });
    if (!kpi) throw new NotFound();
    return kpi;
  }
  /** Laravel keeps the figures of the list for a minute. */
  private changed() { const { tenantId } = currentUser(); return web().cache.forget(`kpi:index:stats:${tenantId ?? 0}`, `kpi:index:meas_by_day:${tenantId ?? 0}`); }
  private department = async ({ department_id: id }: Pick<kpis, 'department_id'>) => (id === null ? null : this.prisma.db.departments.findFirst({ where: { id }, ...NAMED }));
  private departments = () => this.prisma.db.departments.findMany({ where: { is_active: true }, orderBy: { name: 'asc' }, ...NAMED });
  private projectNames = () => this.prisma.db.projects.findMany({ where: { status: { not: 'cancelled' } }, orderBy: { name: 'asc' }, take: 500, select: { id: true, name: true, code: true } });
  private periods = (kpi: Pick<kpis, 'id'>, where: Prisma.kpi_periodsWhereInput = {}) => this.prisma.db.kpi_periods.findMany({ where: { ...where, kpi_id: kpi.id }, orderBy: [{ order: 'asc' }, { id: 'asc' }] });
  private head = async (kpi: kpis) => ({ id: kpi.id, name: kpi.name, description: kpi.description, department: await this.department(kpi), calculation_type: kpi.calculation_type, target_value: kpi.target_value.toNumber(), unit: kpi.unit });

  private async span(): Promise<Span> {
    const [from, to] = [asked('context_start'), asked('context_end')];
    if (!from && !to) return null;
    const ordered: Check = (value, label) => (parseDay(from) && parseDay(value)! < parseDay(from)! ? `يجب أن يكون ${label} بعد أو يساوي التاريخ المرجعي.` : null);
    const errors = await wrongFields({ context_start: from || null, context_end: to || null }, { context_start: required(date), context_end: required(date, ordered) });
    if (Object.keys(errors).length) throw new ValidationError(errors);
    return [dayText(parseDay(from)!), dayText(parseDay(to)!)];
  }

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const { db } = this.prisma;
    const span = await this.span();
    const [department, project, type, active, search, order, perPage] = [askedId('department_id'), asked('project_id'), asked('calculation_type'), asked('is_active'), asked('search'), asked('sort'), perPageOf(req, 15)];
    const like = { contains: search, mode: 'insensitive' as const };
    const where: Prisma.kpisWhereInput = {
      ...(department !== null && { department_id: department }), ...(project && { calculation_rule: { path: ['project_id'], equals: Math.trunc(float(project)) } }), ...(type && { calculation_type: type }), ...(active && { is_active: active === '1' }),
      ...(search && { OR: [{ name: like }, { description: like }, { departments: { name: like, deleted_at: null } }] }),
    };
    const since = new Date(new Date(this.projects.today()).getTime() - 30 * 86_400_000);
    const direction = asked('direction').toLowerCase() === 'asc' ? 'asc' as const : 'desc' as const;
    const count = (more: Prisma.kpisWhereInput = {}) => db.kpis.count({ where: more });
    const [rows, found, departments, projects, days, total, activeCount, dynamic, manual] = await Promise.all([
      db.kpis.findMany({ where, orderBy: [{ [SORTS.includes(order) ? order : 'created_at']: direction }, { id: direction }], take: perPage, skip: (pageOf(req) - 1) * perPage }), db.kpis.count({ where }), this.departments(), this.projectNames(),
      db.kpi_measurements.groupBy({ by: ['measured_at'], where: { measured_at: { gte: since } }, _count: true, orderBy: { measured_at: 'asc' } }), count(), count({ is_active: true }), count({ calculation_type: 'dynamic' }), count({ calculation_type: 'manual' }),
    ]);
    const names = new Map((await db.departments.findMany({ where: { id: { in: rows.flatMap((row) => row.department_id ?? []) } }, ...NAMED })).map((row) => [row.id, row]));
    const shown = await Promise.all(rows.map(async (kpi) => {
      const current = await this.values.current(kpi, span);
      const percent = reached(kpi, current);
      return {
        id: kpi.id, name: kpi.name, description: kpi.description, department: names.get(kpi.department_id!) ?? null, calculation_type: kpi.calculation_type, target_value: kpi.target_value.toNumber(), current_value: current, unit: kpi.unit, is_active: kpi.is_active,
        performance_status: statusOf(percent), achievement_percent: percent,
      };
    }));
    const mix = Object.fromEntries(STATUSES.map((status) => [status, shown.filter((row) => row.performance_status === status).length]));
    return this.web.page('KPIs/Index', {
      kpis: paginate(req, shown, found, perPage), stats: { total, active: activeCount, dynamic, manual }, departments, projects,
      filters: filtersOf(req, ['search', 'department_id', 'project_id', 'calculation_type', 'is_active', 'sort', 'direction', 'context_start', 'context_end']), pageStatusMix: mix,
      pageInsights: { avg_achievement_percent: shown.length ? round(shown.reduce((all, row) => all + row.achievement_percent, 0) / shown.length, 1) : 0, on_track_count: mix.on_track, page_count: shown.length },
      measurementsByDay: days.map((row) => ({ date: dayText(row.measured_at), count: row._count })), can: can(), kpiUi: ui.index,
    });
  }

  private async choices() {
    const [departments, tasks, projects] = await Promise.all([this.departments(), this.prisma.db.tasks.findMany({ orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 100, select: { id: true, name: true, status: true, assigned_to: true } }), this.projectNames()]);
    return { departments, tasks, projects, kpiUi: ui.form };
  }
  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('KPIs/Create', await this.choices()); }

  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const { db } = this.prisma;
    const kpi = await this.find(id);
    const [head, current, periods, measured, tasks] = await Promise.all([
      this.head(kpi), this.values.current(kpi), this.periods(kpi), db.kpi_measurements.findMany({ where: { kpi_id: kpi.id }, orderBy: [{ measured_at: 'desc' }, { id: 'desc' }], take: 20 }), db.kpi_tasks.findMany({ where: { kpi_id: kpi.id }, orderBy: { id: 'asc' } }),
    ]);
    const linked = await db.tasks.findMany({ where: { id: { in: tasks.flatMap((row) => row.task_id ?? []) } }, select: { id: true, name: true, status: true, assigned_to: true } });
    const people = await this.projects.users([...measured.map((row) => row.created_by), ...linked.map((row) => row.assigned_to)]);
    const percent = reached(kpi, current);
    return this.web.page('KPIs/Show', {
      kpiUi: ui.show, kpi: { ...head, calculation_rule: kpi.calculation_rule, current_value: current, is_active: kpi.is_active, performance_status: statusOf(percent), performance_percentage: percent },
      periods: await Promise.all(periods.map(async (period) => { const { value, percent: share, status } = await this.values.ofPeriod(kpi, period); return { ...shownPeriod(period), current_value: value, performance_percentage: share, performance_status: status }; })),
      measurements: measured.map((row) => {
        const person = people.get(row.created_by!);
        return { id: row.id, measured_value: row.measured_value.toNumber(), measured_at: dayText(row.measured_at), calculation_method: row.calculation_method, notes: row.notes, creator: person ? { id: person.id, name: person.name } : null };
      }),
      kpiTasks: tasks.map((row) => {
        const task = linked.find((one) => one.id === row.task_id);
        const person = people.get(task?.assigned_to ?? 0n);
        return { id: row.id, task_id: row.task_id, task_name: row.task_name, task: task ? { id: task.id, name: task.name, status: task.status, assigned_user: person ? { name: person.name } : null } : null, is_completed: row.is_completed, completed_at: row.completed_at && dayText(row.completed_at), notes: row.notes };
      }), can: can(),
    });
  }

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const { id: key, name, description, department_id, calculation_type, calculation_rule: rule, target_value: target, unit, is_active } = await this.find(id);
    return this.web.page('KPIs/Edit', { kpi: { id: key, name, description, department_id, calculation_type, calculation_rule: rule ?? ui.form.defaultCalculationRule, target_value: target.toNumber(), unit, is_active, periods: (await this.periods({ id: key })).map(shownPeriod) }, ...(await this.choices()) });
  }

  @Get(':id/report')
  async report(@Param('id') id: string, @Res() _res: Response) {
    const kpi = await this.find(id);
    const year = this.projects.today().slice(0, 4);
    const [from, to] = [asked('start_date') || `${year}-01-01`, asked('end_date') || `${year}-12-31`];
    const during = { gte: parseDay(from) ?? new Date(0), lte: parseDay(to) ?? new Date(0) };
    const [head, periods, measured] = await Promise.all([
      this.head(kpi), this.periods(kpi, { OR: [{ start_date: during }, { end_date: during }, { start_date: { lte: during.gte }, end_date: { gte: during.lte } }] }),
      this.prisma.db.kpi_measurements.findMany({ where: { kpi_id: kpi.id, measured_at: during }, orderBy: [{ measured_at: 'desc' }, { id: 'desc' }] }),
    ]);
    const worth = await Promise.all(periods.map((period) => this.values.ofPeriod(kpi, period)));
    return this.web.page('KPIs/Report', {
      kpiUi: ui.report, kpi: head, chartData: periods.map((period, at) => ({ period: period.name, target: period.target_value.toNumber(), actual: worth[at]!.value, percentage: worth[at]!.percent })),
      measurementsSeries: measured.map((row) => ({ date: dayText(row.measured_at), value: row.measured_value.toNumber(), method: row.calculation_method })),
      periodStatusDistribution: Object.fromEntries(STATUSES.map((status) => [status, worth.filter((one) => one.status === status).length])), filters: { start_date: from, end_date: to },
    });
  }

  // Changes

  private async form() {
    const body = formBody();
    const own = this.own();
    const dynamic = text(body.calculation_type) === 'dynamic';
    const rule = body.calculation_rule;
    const inside = rule !== null && typeof rule === 'object' && !Array.isArray(rule) ? rule as Record<string, unknown> : {};
    const manual = text(body.calculation_type) === 'manual';
    const form = await validForm({
      name: required(string(255)), description: nullable(string()), department_id: nullable(exists('departments', own)), calculation_type: required(oneOf(...valuesOf(ui.form.calculationTypeOptions))),
      ...(!manual && { calculation_rule: (dynamic ? required : nullable)(list) }),
      ...(dynamic && Object.fromEntries(Object.entries(RULE).flatMap(([name, build]) => [[`calculation_rule.${name}`, build(own)] as const, ...(LISTS.includes(name) ? Object.entries(eachOf(body, `calculation_rule.${name}`, { '': () => sometimes(string()) })) : [])]))),
      target_value: required(amount(0, LARGEST)), unit: required(string(50), oneOf(...valuesOf(ui.form.unitOptions))), is_active: sometimes(flag), periods: nullable(list),
      ...eachOf(body, 'periods', { name: () => required(string(255)), period_type: () => nullable(string(50), oneOf(...valuesOf(ui.form.periodTypeOptions))), start_date: () => required(date), end_date: () => required(date), target_value: () => nullable(amount(0, LARGEST)) }),
    }, {
      ...Object.fromEntries((dynamic ? ['calculation_rule', 'calculation_rule.type'] : []).map((name) => [name, `${name.replace('_', ' ')} مطلوب في هذه الحالة.`])),
      ...Object.fromEntries(Object.keys(body.periods !== null && typeof body.periods === 'object' ? body.periods : {}).flatMap((key) => ['name', 'start_date', 'end_date'].map((name) => [`periods.${key}.${name}`, `periods.${key}.${name} مطلوب عند تعبئة periods.`]))),
    });
    const periods = form.periods === undefined || form.periods === null ? null : Object.entries(form.periods).map(([key, value]) => [key, value as Record<string, unknown>] as const);
    const late = (periods ?? []).filter(([, period]) => parseDay(period.end_date)! < parseDay(period.start_date)!);
    if (late.length) throw new ValidationError(Object.fromEntries(late.map(([key]) => [`periods.${key}.end_date`, ['تاريخ الانتهاء يجب أن يكون بعد أو يساوي تاريخ البدء']])));
    const kept = Object.fromEntries(Object.keys(RULE).filter((name) => inside[name] !== undefined).map((name) => [name, inside[name]]));
    return {
      periods,
      data: {
        name: text(form.name), ...(form.description !== undefined && { description: form.description as string | null }), ...(form.department_id !== undefined && { department_id: idOf(form.department_id) }), calculation_type: text(form.calculation_type),
        calculation_rule: dynamic ? kept as Prisma.InputJsonObject : Prisma.DbNull, target_value: text(form.target_value), unit: text(form.unit), ...(form.is_active !== undefined && { is_active: truthy(form.is_active) }), updated_at: this.projects.now(),
      },
    };
  }
  private async addPeriods(tx: Prisma.TransactionClient, kpi: Pick<kpis, 'id' | 'target_value'>, periods: (readonly [string, Record<string, unknown>])[]) {
    const now = this.projects.now();
    await tx.kpi_periods.createMany({ data: periods.map(([key, period], at) => ({
      kpi_id: kpi.id, name: text(period.name), period_type: text(period.period_type) || 'month', start_date: parseDay(period.start_date)!, end_date: parseDay(period.end_date)!, target_value: text(period.target_value) || kpi.target_value, order: /^\d{1,9}$/.test(key) ? Number(key) : at, created_at: now, updated_at: now,
    })) });
  }

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const { data, periods } = await this.form();
    const { id } = await context().db.$transaction(async (plain) => {
      const tx = this.prisma.within(plain);
      const kpi = await tx.kpis.create({ data: { ...data, created_by: currentUser().id, created_at: data.updated_at } });
      if (periods?.length) await this.addPeriods(tx, kpi, periods);
      return kpi;
    });
    await this.changed();
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم إنشاء مؤشر الأداء بنجاح' });
  }

  /** The periods sent take the place of the old ones; what was measured in those stays without a period. */
  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const { id: key } = await this.find(id);
    const { data, periods } = await this.form();
    await context().db.$transaction(async (plain) => {
      const tx = this.prisma.within(plain);
      const kpi = await tx.kpis.update({ where: { id: key }, data });
      if (periods) { await tx.kpi_periods.deleteMany({ where: { kpi_id: key } }); if (periods.length) await this.addPeriods(tx, kpi, periods); }
    });
    await this.changed();
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم تحديث مؤشر الأداء بنجاح' });
  }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const now = this.projects.now();
    await this.prisma.db.kpis.updateMany({ where: { id: (await this.find(id)).id }, data: { deleted_at: now, updated_at: now } });
    await this.changed();
    return this.web.redirect(HOME, { success: 'تم حذف مؤشر الأداء بنجاح' });
  }

  private period = (kpi: Pick<kpis, 'id'>, id: bigint) => this.prisma.db.kpi_periods.findFirst({ where: { id, kpi_id: kpi.id } });
  private async measure(kpi: Kpi, row: Pick<Prisma.kpi_measurementsUncheckedCreateInput, 'kpi_period_id' | 'measured_value' | 'measured_at' | 'calculation_method' | 'notes'>) {
    const now = this.projects.now();
    await this.prisma.db.kpi_measurements.create({ data: { ...row, kpi_id: kpi.id, created_by: currentUser().id, created_at: now, updated_at: now } });
    await this.changed();
  }

  @Post(':id/calculate') @HttpCode(200) @RequirePermission(VIEW, MANAGE)
  async calculate(@Param('id') id: string, @Res() _res: Response) {
    const kpi = await this.find(id);
    const chosen = text(formBody().period_id) || asked('period_id');
    const period = chosen ? await this.period(kpi, /^\d{1,18}$/.test(chosen) ? BigInt(chosen) : 0n) : null;
    if (chosen && !period) throw new NotFound();
    if (kpi.calculation_type === 'dynamic') await this.measure(kpi, { kpi_period_id: period?.id ?? null, measured_value: await this.values.current(kpi, null, period), measured_at: new Date(this.projects.today()), calculation_method: 'auto' });
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم حساب قيمة المؤشر بنجاح' });
  }

  @Post(':id/measurements') @RequirePermission(VIEW, MANAGE)
  async addMeasurement(@Param('id') id: string, @Res() _res: Response) {
    const kpi = await this.find(id);
    if (kpi.calculation_type !== 'manual') return this.web.backWithErrors({ measured_value: ['القياس اليدوي متاح فقط للمؤشرات اليدوية'] });
    const inPeriod: Check = async (value, label) => (/^\d{1,18}$/.test(text(value)) && (await this.prisma.db.kpi_periods.count({ where: { id: BigInt(text(value)) } })) ? null : `القيمة المختارة في ${label} غير موجودة.`);
    const form = await validForm({ measured_value: required(amount(-LARGEST, LARGEST)), measured_at: required(date), notes: nullable(string(2000)), kpi_period_id: nullable(inPeriod) });
    const period = idOf(form.kpi_period_id);
    if (period && !(await this.period(kpi, period))) return this.web.backWithErrors({ kpi_period_id: ['الفترة غير مرتبطة بهذا المؤشر'] });
    await this.measure(kpi, { kpi_period_id: period, measured_value: text(form.measured_value), measured_at: parseDay(form.measured_at)!, calculation_method: 'manual', notes: (form.notes as string | undefined) ?? null });
    return this.web.back({ success: 'تم تسجيل القياس بنجاح' });
  }
  @Delete(':id/measurements/:row') @RequirePermission(VIEW, MANAGE)
  async removeMeasurement(@Param('id') id: string, @Param('row') row: string, @Res() _res: Response) {
    const kpi = await this.find(id);
    const measured = await this.prisma.db.kpi_measurements.findFirst({ where: { id: BigInt(row) } });
    if (measured?.kpi_id !== kpi.id) throw new NotFound(measured ? NOT_FOUND_MESSAGE : '');
    await this.prisma.db.kpi_measurements.deleteMany({ where: { id: measured.id } });
    await this.changed();
    return this.web.back({ success: 'تم حذف القياس' });
  }

  @Post(':id/tasks') @RequirePermission(VIEW, MANAGE)
  async addTask(@Param('id') id: string, @Res() _res: Response) {
    const kpi = await this.find(id);
    const form = await validForm({ task_id: nullable(exists('tasks', this.own())), task_name: nullable(string(255)), is_completed: sometimes(flag), completed_at: nullable(date), notes: nullable(string()) });
    if (!text(form.task_id) && !text(form.task_name)) return this.web.backWithErrors({ task_name: ['يجب تحديد مهمة أو إدخال اسم المهمة'] });
    const [now, done] = [this.projects.now(), truthy(form.is_completed)];
    await this.prisma.db.kpi_tasks.create({ data: {
      kpi_id: kpi.id, task_id: idOf(form.task_id), task_name: text(form.task_name) || null, is_completed: done, completed_at: parseDay(form.completed_at) ?? (done ? new Date(this.projects.today()) : null), notes: (form.notes as string | undefined) ?? null, created_by: currentUser().id, created_at: now, updated_at: now,
    } });
    return this.web.back({ success: 'تم إضافة المهمة بنجاح' });
  }
  private async task(id: string, row: string) {
    const kpi = await this.find(id);
    const task = await this.prisma.db.kpi_tasks.findFirst({ where: { id: BigInt(row) } });
    if (task?.kpi_id !== kpi.id) throw new NotFound(task ? NOT_FOUND_MESSAGE : '');
    return task;
  }
  @Put(':id/tasks/:row') @RequirePermission(VIEW, MANAGE)
  async updateTask(@Param('id') id: string, @Param('row') row: string, @Res() _res: Response) {
    const task = await this.task(id, row);
    const form = await validForm({ is_completed: required(flag), completed_at: nullable(date), notes: nullable(string()) });
    const done = truthy(form.is_completed);
    await this.prisma.db.kpi_tasks.updateMany({ where: { id: task.id }, data: { is_completed: done, completed_at: done ? parseDay(form.completed_at) ?? new Date(this.projects.today()) : null, ...(form.notes !== undefined && { notes: form.notes as string | null }), updated_at: this.projects.now() } });
    return this.web.back({ success: 'تم تحديث حالة المهمة بنجاح' });
  }
  @Delete(':id/tasks/:row') @RequirePermission(VIEW, MANAGE)
  async removeTask(@Param('id') id: string, @Param('row') row: string, @Res() _res: Response) {
    await this.prisma.db.kpi_tasks.deleteMany({ where: { id: (await this.task(id, row)).id } });
    return this.web.back({ success: 'تم حذف المهمة بنجاح' });
  }
}
