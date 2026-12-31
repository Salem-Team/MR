import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { nullable, required, string, text, validForm } from '../../common/fields';
import { float } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { slugOf } from '../roles/job-titles';
import { crud, freeSlug, IN_ORDER, place, shown, SiteContent, slugShape, words } from './site';

const HOME = '/site/services';
const AREA = 'site.services';
/** Titles whose public address is fixed. */
const KNOWN = new Map(Object.entries({
  'إدارة العمليات': 'operations', الاستشارات: 'consulting', 'التقارير والتحليل': 'reporting', 'دعم العملاء': 'customer-support', 'إعداد القوائم المالية': 'financial-statements', 'مراجعة الحسابات': 'audit',
  'الإقرارات الضريبية': 'tax-returns', 'الاستشارات المالية': 'financial-advisory', 'تأسيس الشركات': 'company-incorporation', 'إدارة الحسابات': 'accounting-management',
}));

/** The services the public website offers. */
@Controller('site/services')
@Screen('signed-in')
export class SiteServicesController {
  constructor(private readonly web: WebService, private readonly site: SiteContent) {}
  private get services() { return this.site.prisma.db.site_services; }

  @Get() @RequirePermission(`${AREA}.view`)
  async index(@Res() _res: Response) {
    const items = await this.services.findMany({ orderBy: IN_ORDER });
    const active = items.filter((item) => item.is_active).length;
    return this.web.page('SiteServices/Index', { items, can: crud(AREA), stats: { total: items.length, active, inactive: items.length - active, with_icon: items.filter((item) => item.icon && item.icon !== '0').length } });
  }
  @Get('create') @RequirePermission(`${AREA}.create`)
  async create(@Res() _res: Response) { return this.web.page('SiteServices/Create', {}); }
  @Get(':id/edit') @RequirePermission(`${AREA}.edit`)
  async edit(@Param('id') id: string, @Res() _res: Response) { return this.web.page('SiteServices/Edit', { item: await this.site.one('site_services', id) }); }

  private async form(id?: bigint) {
    const body = await validForm({
      title: required(string(255)), slug: nullable(string(120), slugShape('يجب أن يكون Slug بالإنجليزية وأرقام وشرطات فقط (مثل tax-returns).')), description: words(2000), meta_title: words(255), meta_description: words(320), icon: words(80), category: words(60),
      sort_order: place, is_active: shown,
    }, id ? {} : { title: 'عنوان الخدمة مطلوب.' });
    const title = text(body.title);
    const base = (text(body.slug) || KNOWN.get(title) || slugOf(title, '-') || (id ? `service-${id}` : 'service')).slice(0, 100);
    const slug = await freeSlug(base, 120, async (one) => (await this.services.count({ where: { slug: one, ...(id && { id: { not: id } }) } })) > 0);
    const sent = Object.fromEntries(['description', 'meta_title', 'meta_description', 'category'].filter((name) => body[name] !== undefined).map((name) => [name, text(body[name]) || null]));
    return { ...sent, title, slug, icon: text(body.icon) || 'tabler-briefcase', sort_order: float(body.sort_order), is_active: flagged(body.is_active, true), updated_at: this.site.now() };
  }

  @Post() @RequirePermission(`${AREA}.create`)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.services.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.redirect(HOME, { success: 'تمت إضافة الخدمة بنجاح.' });
  }
  @Put(':id') @RequirePermission(`${AREA}.edit`)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('site_services', id);
    await this.services.updateMany({ where: { id: found }, data: await this.form(found) });
    return this.web.redirect(HOME, { success: 'تم تحديث الخدمة بنجاح.' });
  }
  @Delete(':id') @RequirePermission(`${AREA}.delete`)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('site_services', id);
    await this.services.deleteMany({ where: { id: found } });
    return this.web.redirect(HOME, { success: 'تم حذف الخدمة بنجاح.' });
  }
}
