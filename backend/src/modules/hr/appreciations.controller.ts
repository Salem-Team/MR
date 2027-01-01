import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { appreciations as Appreciation, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { Exports } from '../../common/exports.service';
import { html } from '../../common/html';
import { NotificationsService } from '../../common/notifications.service';
import { PdfPrinter } from '../../common/pdf';
import { PrintParts } from '../../common/print';
import { PublicFiles } from '../../common/public-files';
import { randomName } from '../../common/uploads';
import { amount, between, date, eachOf, every, exists, flag, integer, list, nullable, parseDay, required, sometimes, string, text, validForm } from '../../common/fields';
import { float, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all } from '../clients/client-scope';
import { asked, askedId, flagged } from '../inventory/lookups';
import { attachment, Attachments, endingOf } from './attachments.service';
import { arabicFirst } from './hr-lists.service';
import { askedForm, HrService, upToToday } from './hr.service';
import { monthPerformance, summaryOf, trendOf } from './performance';

const { sql } = Prisma;
const [VIEW, CREATE, EDIT] = ['hr.appreciations.view', 'hr.appreciations.create', 'hr.appreciations.edit'];
/** Whose work may be appreciated. */
const RECIPIENTS = { status: 'active', deleted_at: null, role: { in: ['superadmin', 'admin', 'manager', 'employee', 'staff', 'accountant'] } };
const part = (field: 'year' | 'month') => { const value = asked(field); return value ? sql`extract(${Prisma.raw(field)} from a.award_date) = ${/^\d{1,4}$/.test(value) ? Number(value) : -1}` : sql`true`; };

const FOLDER = 'hr/certificates';
const certificate = attachment(5120, 'pdf', 'jpg', 'jpeg', 'png');

/** Awards given to employees, each with its certificate: the file that came with it, or one made here. */
@Controller('hr')
@Screen('signed-in')
@RequirePermission(VIEW)
export class AppreciationsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly attachments: Attachments, private readonly files: PublicFiles, private readonly printer: PdfPrinter, private readonly parts: PrintParts,
    private readonly exports: Exports, private readonly notifications: NotificationsService,
  ) {}

  private seesEveryone = () => currentUser().can('hr.employees.view');
  /** Laravel leaves the company of an award empty, so it is the company of the person who got it. */
  private own = () => { const { tenantId } = currentUser(); return tenantId === null ? sql`true` : sql`u.tenant_id = ${tenantId}`; };

  /** Only the names of people, where Laravel's own page and answer hold every column of their accounts. */
  private async rows(rows: Appreciation[], whole = false, contact = false) {
    const [person, types] = await Promise.all([this.hr.people(rows.flatMap((row) => [row.user_id, row.awarded_by]), false, contact), this.prisma.db.award_types.findMany({ where: { id: { in: rows.map((row) => row.award_type_id) } } })]);
    return rows.map((row) => {
      const giver = person(row.awarded_by);
      const type = types.find((one) => one.id === row.award_type_id);
      return { ...row, value: row.value.toFixed(2), user: person(row.user_id), award_type: type ? (whole ? { ...type, default_amount: type.default_amount.toFixed(2) } : { id: type.id, name: type.name, icon: type.icon, color: type.color }) : null, awarded_by: giver && { id: giver.id, name: giver.name } };
    });
  }

  private async list(where: Prisma.Sql, perPage: number, contact = false) {
    const { req } = web();
    const { db } = context();
    const from = sql`from appreciations a join users u on u.id = a.user_id where ${all(this.own(), sql`a.deleted_at is null`, askedId('award_type_id') === null ? sql`true` : sql`a.award_type_id = ${askedId('award_type_id')}`, part('year'), where)}`;
    const [rows, [count]] = await Promise.all([db.$queryRaw<Appreciation[]>`select a.* ${from} order by a.award_date desc, a.id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`, db.$queryRaw<{ n: bigint }[]>`select count(*) n ${from}`]);
    return paginate(req, await this.rows(rows, false, contact), Number(count!.n), perPage);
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
      appreciations: await this.list(all(person === null ? sql`true` : sql`a.user_id = ${person}`, part('month'), shown ? sql`a.is_public = ${flagged(shown)}` : sql`true`), 15, true),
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
    const query = await askedForm({ user_id: required(every(integer, exists('users', { ...RECIPIENTS, ...this.hr.company() }))) });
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

  // Answers without a screen

  /** The awards of a year, counted by month and by kind. */
  @Get('appreciations/statistics')
  async statistics(@Res() _res: Response) {
    const year = asked('year') ? Math.min(Number(askedId('year') ?? 0), 9999) : this.hr.now().getUTCFullYear();
    const person = askedId('user_id');
    const rows = sql`from appreciations a join users u on u.id = a.user_id where ${all(this.own(), sql`a.deleted_at is null`, sql`extract(year from a.award_date) = ${year}`, person === null ? sql`true` : sql`a.user_id = ${person}`)}`;
    const { db } = context();
    type Group = { key: bigint | number; count: bigint; total: string };
    const [[whole], months, kinds] = await Promise.all([
      db.$queryRaw<{ count: bigint; total: string | null; shown: bigint; papers: bigint }[]>`select count(*) as count, sum(a.value)::text as total, count(*) filter (where a.is_public) as shown, count(a.certificate_path) as papers ${rows}`,
      db.$queryRaw<Group[]>`select extract(month from a.award_date)::int as key, count(*) as count, sum(a.value)::text as total ${rows} group by 1`, db.$queryRaw<Group[]>`select a.award_type_id as key, count(*) as count, sum(a.value)::text as total ${rows} group by 1 order by 2 desc, 1`,
    ]);
    const types = await this.prisma.db.award_types.findMany({ where: { id: { in: kinds.map((kind) => kind.key as bigint) } }, select: { id: true, name: true, icon: true, color: true } });
    return this.web.json({ success: true, data: {
      year: asked('year') || year, total_appreciations: whole!.count, total_value: whole!.total ?? 0, public_appreciations: whole!.shown, with_certificates: whole!.papers,
      monthly_distribution: Array.from({ length: 12 }, (_, i) => {
        const found = months.find((month) => month.key === i + 1);
        return { month: i + 1, month_name: new Date(Date.UTC(2000, i, 1)).toLocaleDateString('en-US', { month: 'long', timeZone: 'UTC' }), count: found?.count ?? 0, total_value: found?.total ?? 0 };
      }),
      award_type_distribution: kinds.map((kind) => ({ award_type_id: kind.key, count: kind.count, total_value: kind.total, award_type: types.find((type) => type.id === kind.key) ?? null })),
    } });
  }

  /** One person's month, worked out now if it was not yet, with the months before it. Or everyone's together. */
  @Get('appreciations/performance') @RequirePermission('hr.performance.view')
  async performance(@Res() _res: Response) {
    const asks = await askedForm({ user_id: nullable(exists('users', this.hr.company())), year: nullable(every(integer, between(2020, 2030))), month: nullable(every(integer, between(1, 12))) });
    const now = this.hr.now();
    const [id, year, month] = [askedId('user_id'), Number(text(asks.year)) || now.getUTCFullYear(), Number(text(asks.month)) || now.getUTCMonth() + 1];
    const { employee_performance: kept } = this.prisma.db;
    if (id !== null) {
      const find = () => kept.findFirst({ where: { user_id: id, year, month } });
      const row = (await find()) ?? (await this.worked([id], year, month), await find());
      const months = await kept.findMany({ where: { user_id: id }, orderBy: [{ year: 'desc' }, { month: 'desc' }], take: 6 });
      return this.web.json({ success: true, data: { performance: row && summaryOf(row), trend: months.reverse().map(trendOf) } });
    }
    const rows = await kept.findMany({ where: { year, month }, orderBy: { id: 'asc' } });
    const average = (values: unknown[]) => (values.length ? sum(values) / values.length : null);
    return this.web.json({ success: true, data: {
      total_employees: rows.length, average_score: average(rows.map((row) => row.performance_score)), average_attendance: average(rows.map((row) => row.attendance_percentage)), total_appreciations: sum(rows.map((row) => row.total_appreciations)),
      top_performers: rows.sort((a, b) => float(b.performance_score) - float(a.performance_score)).slice(0, 5).map(summaryOf),
    } });
  }

  @Get('appreciations/top-performers') @RequirePermission(VIEW, 'hr.performance.view')
  async best(@Res() _res: Response) {
    const year = asked('year') ? Math.min(Number(askedId('year') ?? 0), 9999) : this.hr.now().getUTCFullYear();
    return this.web.json({ success: true, data: await context().db.$queryRaw`select a.user_id, u.name, u.employee_code, count(*) as total_appreciations, sum(a.value)::text as total_value from appreciations a join users u on u.id = a.user_id
      where ${this.own()} and a.deleted_at is null and u.deleted_at is null and extract(year from a.award_date) = ${year} group by a.user_id, u.name, u.employee_code order by count(*) desc, sum(a.value) desc, a.user_id limit ${/^\d{1,4}$/.test(asked('limit')) ? Number(asked('limit')) : 10}` });
  }

  private async worked(ids: bigint[], year: number, month: number) {
    for (const person of await this.prisma.db.users.findMany({ where: { id: { in: ids } }, orderBy: { id: 'asc' } })) await monthPerformance(this.prisma, person, year, month, this.hr.now());
  }

  /** Works out a month for the people named, or for everyone at work. */
  @Post('appreciations/calculate-performance') @RequirePermission('hr.performance.manage')
  async calculate(@Res() _res: Response) {
    const body = await validForm((sent) => ({ year: required(every(integer, between(2020, 2030))), month: required(every(integer, between(1, 12))), user_ids: nullable(list), ...eachOf(sent, 'user_ids', { '': () => required(exists('users', { ...this.hr.company(), deleted_at: null })) }) }));
    const named = Object.values((body.user_ids ?? {})).map((id) => BigInt(text(id)));
    const ids = named.length ? named : (await this.prisma.db.users.findMany({ where: { status: 'active' }, select: { id: true } })).map((row) => row.id);
    await this.worked(ids, Number(text(body.year)), Number(text(body.month)));
    return this.web.json({ message: `Performance metrics calculated for ${ids.length} employees`, period: `${text(body.year)}-${text(body.month).padStart(2, '0')}` });
  }

  private async find(id: string): Promise<Appreciation> {
    const [row] = await context().db.$queryRaw<Appreciation[]>`select a.* from appreciations a join users u on u.id = a.user_id where a.id = ${BigInt(id)} and a.deleted_at is null and ${this.own()}`;
    if (!row) throw new NotFound();
    return row;
  }
  private full = async (row: Appreciation) => (await this.rows([row], true))[0]!;

  /** When it cannot be drawn the award stays without one, as in Laravel. */
  private async draw(row: Appreciation, recipient: string, giver: string, type: string): Promise<string | null> {
    const { office, logo } = await this.parts.look();
    const bytes = await this.printer.print(html`<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>شهادة تقدير</title><style>${await this.parts.fonts()}
      @page { size: A4 landscape; margin: 20mm; } body { margin: 0; font-family: 'CairoPdf', 'CairoPdfLatin', sans-serif; color: #0f172a; }
      .certificate { border: 10px solid #1C75BC; border-radius: 14px; min-height: 150mm; padding: 24px 30px; position: relative; box-sizing: border-box; text-align: center; }
      .corner { position: absolute; top: 10px; width: 80px; height: 80px; border: 4px solid #1C75BC; border-bottom: 0; opacity: .35; } .right { right: 10px; border-left: 0; } .left { left: 10px; border-right: 0; }
      .logo { max-height: 70px; margin-bottom: 8px; } p { margin: 10px 0; font-size: 22px; } .title { font-size: 48px; font-weight: 700; color: #1C75BC; margin: 0; } .subtitle { font-size: 24px; margin: 2px 0 12px; color: #334155; }
      .recipient { font-size: 40px; font-weight: 700; color: #0b3d91; margin: 12px 0 8px; } .achievement { font-size: 20px; margin: 14px auto; max-width: 90%; line-height: 1.8; overflow-wrap: anywhere; }
      .footer { display: flex; margin-top: 24px; font-size: 18px; } .footer > div { flex: 1; } .muted { color: #475569; font-size: 16px; margin-top: 20px; }
    </style></head><body><div class="certificate"><div class="corner right"></div><div class="corner left"></div>
      ${logo ? html`<img src="${logo}" alt="Logo" class="logo">` : ''}<p class="title">شهادة تقدير</p><p class="subtitle">${office}</p>
      <p>تُمنح هذه الشهادة إلى</p><p class="recipient">${recipient}</p><p>تقديراً لـ <strong>${row.award_name}</strong></p><p class="achievement">${row.achievement ?? row.description ?? ''}</p>
      <div class="footer"><div><div>تاريخ المنح</div><strong>${dayText(row.award_date)}</strong></div><div><div>مقدم التقدير</div><strong>${giver}</strong></div></div><p class="muted">نوع التقدير: ${type}</p>
    </div></body></html>`, { landscape: true });
    if (!bytes) return null;
    // The folder is open to whoever knows a file's name, so the name cannot be guessed.
    const path = `${FOLDER}/certificate_${row.id}_${randomName(24)}.pdf`;
    await this.files.put(path, bytes);
    return path;
  }
  private async score(userId: bigint, day: Date) {
    const person = await context().db.users.findUnique({ where: { id: userId } });
    if (person) await monthPerformance(this.prisma, person, day.getUTCFullYear(), day.getUTCMonth() + 1, this.hr.now());
  }

  @Post('appreciations') @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const ids = (await this.types()).map((type) => String(type.id));
    const body = await validForm({
      user_id: required(integer, async (value, label) => ((await exists('users', { ...RECIPIENTS, ...this.hr.company() })(value, label)) ? 'الموظف غير صالح أو غير مفعّل أو لا يندرج ضمن قائمة الموظفين.' : null)),
      award_type_id: required(integer, (value) => (ids.includes(text(value)) ? null : 'نوع التقدير غير صالح أو غير مفعّل.')), award_name: required(string(255)), description: required(string(1000)), value: nullable(amount(0, 999_999.99)),
      award_date: required(every(date, upToToday(this.hr.today()))), achievement: required(string(500)), notes: nullable(string(1000)), certificate, is_public: nullable(flag),
    });
    const now = this.hr.now();
    const type = (await this.types()).find((one) => String(one.id) === text(body.award_type_id))!;
    const day = parseDay(body.award_date)!;
    const userId = BigInt(text(body.user_id));
    let saved = await this.attachments.with(body.certificate, FOLDER, (path) => context().db.appreciations.create({ data: {
      user_id: userId, award_type_id: type.id, award_name: text(body.award_name), description: text(body.description), value: text(body.value) || type.default_amount, award_date: day, achievement: text(body.achievement), notes: text(body.notes) || null,
      is_public: body.is_public === undefined || body.is_public === null || flagged(body.is_public), awarded_by: currentUser().id, certificate_path: path ?? null, tenant_id: currentUser().tenantId, created_at: now, updated_at: now,
    } }));
    const named = type.name_ar || type.name;
    if (!saved.certificate_path) {
      const person = await this.hr.people([userId, saved.awarded_by]);
      const path = await this.draw(saved, person(userId)?.name ?? '-', person(saved.awarded_by)?.name ?? 'الإدارة', named);
      if (path) saved = await context().db.appreciations.update({ where: { id: saved.id }, data: { certificate_path: path } });
    }
    await this.score(userId, day);
    await this.notifications.send([userId], {
      type: 'success', title: 'تم منحك تقديراً جديداً', message: `حصلت على ${named} بعنوان: ${saved.award_name}`, path: `/hr/appreciations/${saved.id}`, label: 'عرض الشهادة', meta: { appreciation_id: Number(saved.id), award_type: named }, icon: 'tabler-award',
    });
    if (web().inertia) return this.web.redirect(`/hr/appreciations/${saved.id}`, { success: 'تم حفظ التقدير بنجاح وإنشاء الشهادة.' });
    return this.web.json({ message: 'تم إنشاء التقدير بنجاح', appreciation: await this.full(saved) }, 201);
  }

  @Get('appreciations/:id/download-certificate')
  async download(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    if (!this.seesEveryone() && row.user_id !== currentUser().id) throw new Refused();
    const person = await context().db.users.findUnique({ where: { id: row.user_id }, select: { employee_code: true } });
    return this.attachments.download(row.certificate_path, await this.exports.named(`certificate_${person?.employee_code ?? ''}_${row.id}`, endingOf(row.certificate_path) || 'pdf'));
  }

  @Delete('appreciations/:id') @RequirePermission(VIEW, EDIT)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await context().db.appreciations.update({ where: { id: row.id }, data: { deleted_at: this.hr.now(), updated_at: this.hr.now() } });
    await this.files.remove(row.certificate_path);
    await this.score(row.user_id, row.award_date);
    return this.web.json({ message: 'Appreciation deleted successfully' });
  }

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
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }
  @Patch('appreciations/:id') @RequirePermission(VIEW, EDIT)
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const row = await this.find(id);
    const body = await validForm({
      award_name: required(string(255)), description: required(string(1000)), value: nullable(amount(0, 999_999.99)), award_date: required(every(date, upToToday(this.hr.today()))), achievement: required(string(500)), notes: nullable(string(1000)),
      certificate, is_public: sometimes(flag),
    });
    const now = this.hr.now();
    const day = parseDay(body.award_date)!;
    const saved = await this.attachments.with(body.certificate, FOLDER, (path) => context().db.appreciations.update({ where: { id: row.id }, data: {
      ...(path && { certificate_path: path }),
      award_name: text(body.award_name), description: text(body.description), award_date: day, achievement: text(body.achievement), ...(body.value !== undefined && { value: text(body.value) || 0 }), ...(body.notes !== undefined && { notes: text(body.notes) || null }),
      ...(body.is_public !== undefined && { is_public: flagged(body.is_public) }), updated_at: now,
    } }), row.certificate_path);
    await this.score(row.user_id, day);
    return this.web.json({ message: 'Appreciation updated successfully', appreciation: await this.full(saved) });
  }
}
