import { Controller, Get, Param, Put, Res } from '@nestjs/common';
import { appreciations as Appreciation, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, date, every, exists, flag, integer, nullable, parseDay, required, sometimes, string, text, validForm, wrongFields } from '../../common/fields';
import { float, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { clean } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { asked, askedId, flagged } from '../inventory/lookups';
import { arabicFirst } from './hr-lists.service';
import { HrService, upToToday } from './hr.service';
import { monthPerformance } from './performance';

const { sql } = Prisma;
const [VIEW, CREATE, EDIT] = ['hr.appreciations.view', 'hr.appreciations.create', 'hr.appreciations.edit'];
/** Whose work may be appreciated. */
const RECIPIENTS = { status: 'active', deleted_at: null, role: { in: ['superadmin', 'admin', 'manager', 'employee', 'staff', 'accountant'] } };
const part = (field: 'year' | 'month') => { const value = asked(field); return value ? sql`extract(${Prisma.raw(field)} from a.award_date) = ${/^\d{1,4}$/.test(value) ? Number(value) : -1}` : sql`true`; };

/** Awards given to employees. Giving one makes its certificate file, so that stays in Laravel. */
@Controller('hr')
@Screen('signed-in')
@RequirePermission(VIEW)
export class AppreciationsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService) {}

  private seesEveryone = () => currentUser().can('hr.employees.view');
  /** Laravel leaves the company of an award empty, so it is the company of the person who got it. */
  private own = () => { const { tenantId } = currentUser(); return tenantId === null ? sql`true` : sql`u.tenant_id = ${tenantId}`; };

  /** Only the names of people, where Laravel's own page and answer hold every column of their accounts. */
  private async rows(rows: Appreciation[], whole = false) {
    const [person, types] = await Promise.all([this.hr.people(rows.flatMap((row) => [row.user_id, row.awarded_by])), this.prisma.db.award_types.findMany({ where: { id: { in: rows.map((row) => row.award_type_id) } } })]);
    return rows.map((row) => {
      const giver = person(row.awarded_by);
      const type = types.find((one) => one.id === row.award_type_id);
      return { ...row, value: row.value.toFixed(2), user: person(row.user_id), award_type: type ? (whole ? { ...type, default_amount: type.default_amount.toFixed(2) } : { id: type.id, name: type.name, icon: type.icon, color: type.color }) : null, awarded_by: giver && { id: giver.id, name: giver.name } };
    });
  }

  private async list(where: Prisma.Sql, perPage: number) {
    const { req } = web();
    const { db } = context();
    const from = sql`from appreciations a join users u on u.id = a.user_id where ${all(this.own(), sql`a.deleted_at is null`, askedId('award_type_id') === null ? sql`true` : sql`a.award_type_id = ${askedId('award_type_id')}`, part('year'), where)}`;
    const [rows, [count]] = await Promise.all([db.$queryRaw<Appreciation[]>`select a.* ${from} order by a.award_date desc, a.id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`, db.$queryRaw<{ n: bigint }[]>`select count(*) n ${from}`]);
    return paginate(req, await this.rows(rows), Number(count!.n), perPage);
  }
  private types = () => this.prisma.db.award_types.findMany({ where: { is_active: true }, orderBy: arabicFirst });
  private choices = async () => (await this.types()).map(({ id, name, name_ar, icon, color }) => ({ id, name, name_ar, icon, color }));

  private async people() {
    const rows = await context().db.users.findMany({ where: { ...RECIPIENTS, ...this.hr.company() }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true, designation_id: true, department_id: true } });
    const names = { select: { id: true, name: true } };
    const [titles, units] = await Promise.all([context().db.designations.findMany({ ...names, where: { id: { in: rows.flatMap((row) => row.designation_id ?? []) } } }), this.prisma.db.departments.findMany(names)]);
    return rows.map(({ designation_id: title, department_id: unit, ...row }) => ({ ...row, designation_name: titles.find((one) => one.id === title)?.name ?? null, department_name: units.find((one) => one.id === unit)?.name ?? null }));
  }

  @Get('appreciations')
  async index(@Res() _res: Response) {
    const everyone = this.seesEveryone();
    const person = everyone ? askedId('user_id') : currentUser().id;
    const shown = asked('is_public');
    return this.web.page('HR/Appreciations/Index', {
      appreciations: await this.list(all(person === null ? sql`true` : sql`a.user_id = ${person}`, part('month'), shown ? sql`a.is_public = ${flagged(shown)}` : sql`true`), 15),
      awardTypes: await this.choices(), employees: everyone ? await this.people() : [], filters: filtersOf(web().req, ['user_id', 'award_type_id', 'year', 'month', 'is_public']),
    });
  }

  @Get('appreciations-board')
  async board(@Res() _res: Response) {
    return this.web.page('HR/Appreciations/Board', { appreciations: await this.list(sql`a.is_public`, 12), awardTypes: await this.choices(), filters: filtersOf(web().req, ['award_type_id', 'year']) });
  }

  @Get('appreciations/create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    return this.web.page('HR/Appreciations/Create', {
      awardTypes: (await this.types()).map((type) => ({ id: type.id, name: type.name, name_ar: type.name_ar, display_name: type.name_ar ?? type.name, icon: type.icon, color: type.color, default_amount: type.default_amount.toFixed(2), type: type.type })),
      employees: await this.people(),
    });
  }

  /** What helps to decide on an award: earlier ones, tasks, leave days and this month's performance. */
  @Get('appreciations/employee-context') @RequirePermission(CREATE)
  async about(@Res() _res: Response) {
    const query = clean(web().req.query) as Record<string, unknown>;
    const errors = await wrongFields(query, { user_id: required(every(integer, exists('users', { ...RECIPIENTS, ...this.hr.company() }))) });
    if (Object.keys(errors).length) throw new ValidationError(errors);
    const id = BigInt(text(query.user_id));
    const now = this.hr.now();
    const [year, month] = [now.getUTCFullYear(), now.getUTCMonth() + 1];
    const thisYear = { gte: new Date(Date.UTC(year, 0, 1)), lt: new Date(Date.UTC(year + 1, 0, 1)) };
    const { appreciations, employee_performance: performance } = context().db;
    const { tasks, leaves } = this.prisma.db;
    const [given, last, done, open, days, score] = await Promise.all([
      appreciations.findMany({ where: { user_id: id, deleted_at: null, award_date: thisYear }, select: { value: true } }), appreciations.findFirst({ where: { user_id: id, deleted_at: null }, orderBy: [{ award_date: 'desc' }, { id: 'desc' }] }),
      tasks.count({ where: { assigned_to: id, completed_at: thisYear } }), tasks.count({ where: { assigned_to: id, completed_at: null } }), leaves.findMany({ where: { user_id: id, status: 'approved', start_date: thisYear }, select: { total_days: true } }),
      performance.findUnique({ where: { user_id_year_month: { user_id: id, year, month } } }),
    ]);
    return this.web.json({ success: true, data: {
      appreciations_ytd_count: given.length, appreciations_ytd_value: sum(given.map((row) => row.value)), last_appreciation: last && { award_date: dayText(last.award_date), award_name: last.award_name, value: last.value.toFixed(2) },
      tasks_completed_ytd: done, tasks_open: open, leave_days_ytd: sum(days.map((row) => row.total_days)),
      performance_current_month: score && { performance_score: float(score.performance_score), attendance_percentage: score.attendance_percentage, total_appreciations: score.total_appreciations, late_count: score.late_count, leave_days: score.leave_days },
    } });
  }

  private async find(id: string): Promise<Appreciation> {
    const [row] = await context().db.$queryRaw<Appreciation[]>`select a.* from appreciations a join users u on u.id = a.user_id where a.id = ${BigInt(id)} and a.deleted_at is null and ${this.own()}`;
    if (!row) throw new NotFound();
    return row;
  }
  private full = async (row: Appreciation) => (await this.rows([row], true))[0]!;

  @Get('appreciations/:id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!this.seesEveryone() && row.user_id !== currentUser().id) throw new Refused();
    return this.web.page('HR/Appreciations/Show', { appreciation: await this.full(row) });
  }

  @Get('appreciations/:id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('HR/Appreciations/Edit', {
      appreciation: { ...(await this.full(row)), awarded_by: row.awarded_by }, awardTypes: (await this.prisma.db.award_types.findMany({ where: { is_active: true }, orderBy: { id: 'asc' } })).map((type) => ({ ...type, default_amount: type.default_amount.toFixed(2) })), employees: await this.people(),
    });
  }

  @Put('appreciations/:id') @RequirePermission(VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const body = await validForm({
      award_name: required(string(255)), description: required(string(1000)), value: nullable(amount(0, 999_999.99)), award_date: required(every(date, upToToday(this.hr.today()))), achievement: required(string(500)), notes: nullable(string(1000)),
      // A certificate comes as a file, and forms with files go to Laravel.
      certificate: nullable((_, label) => `يرجى إرفاق ملف صالح في ${label}.`), is_public: sometimes(flag),
    });
    const now = this.hr.now();
    const day = parseDay(body.award_date)!;
    const saved = await context().db.appreciations.update({ where: { id: row.id }, data: {
      award_name: text(body.award_name), description: text(body.description), award_date: day, achievement: text(body.achievement), ...(body.value !== undefined && { value: text(body.value) || 0 }), ...(body.notes !== undefined && { notes: text(body.notes) || null }),
      ...(body.is_public !== undefined && { is_public: flagged(body.is_public) }), updated_at: now,
    } });
    const person = await context().db.users.findUnique({ where: { id: row.user_id } });
    if (person) await monthPerformance(this.prisma, person, day.getUTCFullYear(), day.getUTCMonth() + 1, now);
    return this.web.json({ message: 'Appreciation updated successfully', appreciation: await this.full(saved) });
  }
}
