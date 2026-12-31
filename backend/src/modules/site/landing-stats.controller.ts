import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { landing_stats as Stat } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { amount, atLeast, eachOf, flag, list, maxItems, nullable, required, string, text, validForm } from '../../common/fields';
import { float, truthy } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { NUMBERS } from './landing-defaults';
import { IN_ORDER, place, shown, SiteContent, words } from './site';

const HOME = '/landing/stats';
const AREA = 'landing.stats';
const shownStat = (stat: Stat) => ({
  id: stat.id, icon: stat.icon, value_prefix: stat.value_prefix, value_number: stat.value_number && stat.value_number.toNumber(), value_suffix: stat.value_suffix, value_static: stat.value_static, title: stat.title, description: stat.description, sort_order: stat.sort_order, is_active: stat.is_active,
});

/** "Our numbers" on the public home page. */
@Controller('landing/stats')
@Screen('signed-in')
export class LandingStatsController {
  constructor(private readonly web: WebService, private readonly site: SiteContent) {}
  private get db() { return this.site.prisma.db; }

  private section = (data: object = {}) => this.site.settings('landing_stat_section_settings', NUMBERS, data);

  @Get() @RequirePermission(`${AREA}.view`)
  async index(@Res() _res: Response) {
    const [section, stats] = await Promise.all([this.section(), this.db.landing_stats.findMany({ orderBy: IN_ORDER })]);
    const { is_visible, eyebrow, heading, subheading, trust_bar_items: items } = section;
    return this.web.page('LandingStats/Index', { section: { is_visible, eyebrow, heading, subheading, trust_bar_items: items !== null && typeof items === 'object' ? items : [] }, stats: stats.map(shownStat), statsTablesReady: true });
  }

  @Put('section') @RequirePermission(`${AREA}.edit`)
  async saveSection(@Res() _res: Response) {
    const body = await validForm((sent) => ({
      is_visible: required(flag), eyebrow: required(string(120)), heading: required(string(200)), subheading: words(500), trust_bar_items: required(list, atLeast(1), maxItems(6)),
      ...eachOf(sent, 'trust_bar_items', { icon: () => words(80), text: () => required(string(200)) }),
    }), { eyebrow: 'نص الشارة العلوية مطلوب.', heading: 'عنوان القسم مطلوب.', trust_bar_items: 'عناصر شريط الثقة مطلوبة.' });
    const items = Object.values(body.trust_bar_items as Record<string, { icon?: unknown; text: unknown }>);
    await this.section({
      is_visible: truthy(body.is_visible), eyebrow: text(body.eyebrow), heading: text(body.heading), subheading: text(body.subheading) || null, trust_bar_items: items.map(({ icon, text: line }) => ({ ...(icon !== undefined && { icon: text(icon) || null }), text: text(line) })),
    });
    return this.web.redirect(HOME, { success: 'تم حفظ إعدادات قسم الإحصائيات وشريط الثقة.' });
  }

  @Get('items/create') @RequirePermission(`${AREA}.create`)
  async create(@Res() _res: Response) { return this.web.page('LandingStats/Create', {}); }
  @Get('items/:id/edit') @RequirePermission(`${AREA}.edit`)
  async edit(@Param('id') id: string, @Res() _res: Response) { return this.web.page('LandingStats/Edit', { stat: shownStat(await this.site.one('landing_stats', id)) }); }

  /** Null when it has no value to show. */
  private async form() {
    const body = await validForm({
      icon: words(80), value_prefix: words(20), value_number: nullable(amount(0, 9_999_999_999_999)), value_suffix: words(20), value_static: words(80), title: required(string(200)), description: words(500), sort_order: place, is_active: shown,
    }, { title: 'عنوان البطاقة مطلوب.' });
    const [number, fixed] = [text(body.value_number) || null, text(body.value_static) || null];
    if (number === null && fixed === null) return null;
    return {
      icon: text(body.icon) || 'tabler-chart-bar', value_prefix: text(body.value_prefix), value_number: number, value_suffix: text(body.value_suffix), value_static: fixed, title: text(body.title), ...(body.description !== undefined && { description: text(body.description) || null }),
      sort_order: float(body.sort_order), is_active: flagged(body.is_active, true), updated_at: this.site.now(),
    };
  }
  private noValue = () => this.web.backWithErrors({ value_number: ['أدخل رقماً للعدّ التصاعدي أو نصاً ثابتاً للقيمة.'] });

  @Post('items') @RequirePermission(`${AREA}.create`)
  async store(@Res() _res: Response) {
    const data = await this.form();
    if (!data) return this.noValue();
    await this.db.landing_stats.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.redirect(HOME, { success: 'تمت إضافة الإحصائية.' });
  }
  @Put('items/:id') @RequirePermission(`${AREA}.edit`)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('landing_stats', id);
    const data = await this.form();
    if (!data) return this.noValue();
    await this.db.landing_stats.updateMany({ where: { id: found }, data });
    return this.web.redirect(HOME, { success: 'تم تحديث الإحصائية.' });
  }
  @Delete('items/:id') @RequirePermission(`${AREA}.delete`)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('landing_stats', id);
    await this.db.landing_stats.deleteMany({ where: { id: found } });
    return this.web.redirect(HOME, { success: 'تم حذف الإحصائية.' });
  }
}
