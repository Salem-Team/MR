import { Controller, Delete, Get, Injectable, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { dayText } from '../../common/dates';
import { context, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { Check, exists, every, integer, nullable, amount, required, say, parseDay, string, text, validForm } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { contactOf, HrService } from './hr.service';

const OPENED = ['hr.employees.edit'];
/** In Laravel's words for a field called "date". A day written in another order is read too, as Laravel says both faults of it; what is no day at all has only the wrong form. */
const notPast = (today: Date): Check => (value, label) => {
  const day = parseDay(value) ?? parseDay(text(value).replace(/^(\d{1,2})-(\d{1,2})-(\d{4})$/, '$3-$2-$1'));
  return day && day < today ? `قيمة ${label} ليست تاريخًا صحيحًا.` : null;
};
const inRange = (min: number, max: number): Check => (value, label) => (Number(text(value)) >= min && Number(text(value)) <= max ? null : `يجب أن تكون قيمة ${label} بين ${min} و ${max}.`);

/** Laravel's HR_EMPLOYEES_ROSTER_ROLES. */
const STAFF = ['superadmin', 'admin', 'manager', 'branch_manager', 'employee', 'staff', 'accountant', 'moderator', 'sales', 'site_engineer', 'owner_secretary', 'designer_2d', 'designer_3d', 'technical_office'];

const PAIR = String.raw`(-?\d{1,3}(?:\.\d+)?)`;
const SHAPES = [`!3d${PAIR}!4d${PAIR}`, String.raw`[?&](?:q|query|ll|destination)=(?:loc:)?\s*${PAIR},\s*${PAIR}`, String.raw`/maps/search/${PAIR},\s*${PAIR}`, `/@${PAIR},${PAIR}`, String.raw`^${PAIR}\s*[,،]\s*${PAIR}$`].map((shape) => new RegExp(shape));
const decoded = (link: string) => { const spaced = link.replaceAll('+', ' '); try { return decodeURIComponent(spaced); } catch { return spaced; } };
/** Where a Google Maps link points. Only its short links are asked for, at Google itself, and nothing they lead to is followed. */
export async function placeOf(sent: string, ask: typeof fetch = fetch): Promise<{ lat: number; lng: number } | null> {
  let link = sent.trim();
  if (Buffer.byteLength(link) > 2000) return null;
  const short = /^https:\/\/(?:(maps\.app\.goo\.gl)(?::\d+)?(\/[^?#]*)?|(goo\.gl)(?::\d+)?(\/maps\/[^?#]*))(\?[^#]*)?(?:#.*)?$/i.exec(link);
  if (short) {
    try { link = (await ask(`https://${(short[1] ?? short[3])!.toLowerCase()}${short[2] ?? short[4] ?? ''}${short[5] ?? ''}`, { redirect: 'manual', signal: AbortSignal.timeout(5000) })).headers.get('location') ?? ''; }
    catch { return null; }
  }
  const found = SHAPES.map((shape) => shape.exec(decoded(link))).find(Boolean);
  return found ? { lat: Number(found[1]), lng: Number(found[2]) } : null;
}

/** Also shown inside the HR settings screen. */
@Injectable()
export class WorkSites {
  constructor(private readonly prisma: TenantPrisma, private readonly hr: HrService) {}

  /** Who can be sent to a site. */
  staff = () => ({ ...this.hr.company(), role: { in: STAFF }, deleted_at: null });

  async data() {
    const { db } = context();
    const today = this.hr.today();
    const [employees, daily] = await Promise.all([
      db.users.findMany({ where: { ...this.staff(), status: 'active' }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true } }),
      this.prisma.db.daily_work_sites.findMany({ where: { date: { gte: today }, users: { deleted_at: null } }, orderBy: [{ date: 'asc' }, { id: 'asc' }], include: { users: true, work_sites: true } }),
    ]);
    const [sites, projects] = await Promise.all([this.prisma.db.work_sites.findMany({ orderBy: [{ name: 'asc' }, { id: 'asc' }] }), this.prisma.db.projects.findMany({ select: { id: true, name: true, code: true }, orderBy: [{ name: 'asc' }, { id: 'asc' }] })]);
    const ids = { in: sites.map((site) => site.id) };
    const [own, extra] = await Promise.all([
      db.users.groupBy({ by: ['work_site_id'], where: { work_site_id: ids, deleted_at: null }, _count: true }), db.user_work_site.groupBy({ by: ['work_site_id'], where: { work_site_id: ids, users: { deleted_at: null } }, _count: true }),
    ]);
    const count = (rows: { work_site_id: bigint | null; _count: number }[], id: bigint) => rows.find((row) => row.work_site_id === id)?._count ?? 0;
    return {
      sites: sites.map(({ deleted_at: _, ...site }) => ({ ...site, lat: Number(site.lat), lng: Number(site.lng), employees_count: count(own, site.id) + count(extra, site.id), extra_employees_count: count(extra, site.id), project: projects.find((p) => p.id === site.project_id) ?? null })),
      projects, employees, today: dayText(today),
      assignments: daily.map(({ users, work_sites: site, ...row }) => ({ ...row, date: dayText(row.date), user: contactOf(users), work_site: site.deleted_at ? null : { id: site.id, name: site.name } })),
    };
  }
}

@Controller('hr/work-sites')
@Screen('signed-in')
@RequirePermission('hr.employees.edit')
export class WorkSitesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly sites: WorkSites) {}

  @Get() @OpenedByHrSettings(...OPENED)
  async index(@Res() _res: Response) { return this.web.page('HR/WorkSites/Index', await this.sites.data()); }

  @Post('daily')
  async chooseDay(@Res() _res: Response) {
    const known: Check = async (value) => ((await context().db.users.count({ where: { ...this.sites.staff(), id: idOf(value)! } })) ? null : 'الموظف غير موجود');
    const body = await validForm({
      user_id: required(integer, known), work_site_id: required(integer, exists('work_sites', { ...this.hr.company(), deleted_at: null })),
      date: required(every((value, label) => (/^\d{4}-\d\d-\d\d$/.test(text(value)) && parseDay(value) ? null : `صيغة ${label} غير صحيحة.`), notPast(this.hr.today()))),
    });
    const [user, day, now] = [idOf(body.user_id)!, parseDay(body.date)!, this.hr.now()];
    const data = { work_site_id: idOf(body.work_site_id)!, ...this.hr.company(), updated_at: now };
    await context().db.daily_work_sites.upsert({ where: { user_id_date: { user_id: user, date: day } }, update: data, create: { ...data, user_id: user, date: day, created_at: now } });
    return this.web.back({ success: 'تم تحديد لوكيشن اليوم' });
  }
  @Delete('daily/:id')
  async clearDay(@Res() _res: Response, @Param('id') id: string) {
    if (!(await this.prisma.db.daily_work_sites.deleteMany({ where: { id: BigInt(id) } })).count) throw new NotFound();
    return this.web.back({ success: 'تم حذف التحديد' });
  }

  private async form() {
    const { req } = web();
    const link = text((req.body as Record<string, unknown> | undefined)?.map_url).trim();
    if (link) {
      // The link itself is not kept, only where it points.
      const place = await placeOf(link);
      if (!place) throw new ValidationError({ map_url: ['تعذر قراءة الإحداثيات من اللينك. الصق اللينك الكامل من خرائط جوجل أو اكتب الإحداثيات مثل: 30.0444, 31.2357'] });
      req.body = { ...(req.body as object), ...place };
    }
    const degrees = (limit: number) => required(amount(-Infinity, Infinity), inRange(-limit, limit));
    const body = await validForm({
      name: required(string(255)), lat: degrees(90), lng: degrees(180), radius: required(integer, inRange(20, 5000)),
      project_id: nullable(every(integer, say('المشروع غير موجود', exists('projects', { ...this.hr.company(), deleted_at: null })))),
    });
    return { name: text(body.name), lat: text(body.lat), lng: text(body.lng), radius: Number(text(body.radius)), ...(body.project_id === undefined ? {} : { project_id: idOf(body.project_id) }), updated_at: this.hr.now() };
  }

  @Post() @OpenedByHrSettings(...OPENED)
  async store(@Res() _res: Response) {
    await this.prisma.db.work_sites.create({ data: { ...(await this.form()), created_at: this.hr.now() } });
    return this.web.back({ success: 'تم إضافة الموقع' });
  }

  @Put(':id') @OpenedByHrSettings(...OPENED)
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  @Patch(':id') @OpenedByHrSettings(...OPENED)
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const site = await this.find(id);
    await this.prisma.db.work_sites.update({ where: { id: site.id }, data: await this.form() });
    return this.web.back({ success: 'تم تحديث الموقع' });
  }

  /** A site people belong to stays: without it they could check in from anywhere. */
  @Delete(':id') @OpenedByHrSettings(...OPENED)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const { id: site } = await this.find(id);
    const live = { deleted_at: null };
    if ((await context().db.users.count({ where: { work_site_id: site, ...live } })) || (await context().db.user_work_site.count({ where: { work_site_id: site, users: live } }))) return this.web.back({ error: 'الموقع محدد لموظفين. انقلهم إلى موقع آخر أولاً' });
    // The people sent there on a day would check in from anywhere too.
    if (await this.prisma.db.daily_work_sites.count({ where: { work_site_id: site, date: { gte: this.hr.today() } } })) return this.web.back({ error: 'الموقع محدد لموظفين في «لوكيشن اليوم». احذف التحديد أولاً' });
    const now = this.hr.now();
    await this.prisma.db.work_sites.update({ where: { id: site }, data: { deleted_at: now, updated_at: now } });
    return this.web.back({ success: 'تم حذف الموقع' });
  }

  private async find(id: string) {
    const site = await this.prisma.db.work_sites.findFirst({ where: { id: BigInt(id) } });
    if (!site) throw new NotFound();
    return site;
  }
}
