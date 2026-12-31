import { Controller, Delete, Get, Injectable, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context } from '../../common/context';
import { Check, exists, every, integer, nullable, amount, required, say, string, text, validForm } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { HrService } from './hr.service';

const OPENED = ['hr.employees.edit'];
const inRange = (min: number, max: number): Check => (value, label) => (Number(text(value)) >= min && Number(text(value)) <= max ? null : `يجب أن تكون قيمة ${label} بين ${min} و ${max}.`);

/** Also shown inside the HR settings screen. */
@Injectable()
export class WorkSites {
  constructor(private readonly prisma: TenantPrisma) {}

  async data() {
    const { db } = context();
    const [sites, projects] = await Promise.all([this.prisma.db.work_sites.findMany({ orderBy: [{ name: 'asc' }, { id: 'asc' }] }), this.prisma.db.projects.findMany({ select: { id: true, name: true, code: true }, orderBy: [{ name: 'asc' }, { id: 'asc' }] })]);
    const ids = { in: sites.map((site) => site.id) };
    const [own, extra] = await Promise.all([
      db.users.groupBy({ by: ['work_site_id'], where: { work_site_id: ids, deleted_at: null }, _count: true }), db.user_work_site.groupBy({ by: ['work_site_id'], where: { work_site_id: ids, users: { deleted_at: null } }, _count: true }),
    ]);
    const count = (rows: { work_site_id: bigint | null; _count: number }[], id: bigint) => rows.find((row) => row.work_site_id === id)?._count ?? 0;
    return {
      sites: sites.map(({ deleted_at: _, ...site }) => ({ ...site, lat: Number(site.lat), lng: Number(site.lng), employees_count: count(own, site.id) + count(extra, site.id), extra_employees_count: count(extra, site.id), project: projects.find((p) => p.id === site.project_id) ?? null })),
      projects,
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

  private async form() {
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
