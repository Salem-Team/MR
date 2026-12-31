import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { landing_feature_items as Item } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { eachOf, flag, formBody, list, maxItems, nullable, required, string, text, validForm } from '../../common/fields';
import { float, truthy } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { keysOf } from '../clients/checks';
import { flagged } from '../inventory/lookups';
import { aboutSection, highlights, LENGTHS } from './landing-defaults';
import { IN_ORDER, place, shown, SiteContent, words } from './site';

const HOME = '/landing/about';
const AREA = 'landing.about';
const NEEDED = ['eyebrow', 'title', 'why_eyebrow', 'why_title'];
/** Cleared when the form leaves them out. The other texts then stay as they were. */
const CLEARED = ['subtitle', 'body', 'cta_label', 'cta_href', 'visual_brand_label', 'why_subtitle'];
const KINDS = new Map([
  ['features', { table: 'landing_feature_items' as const, kind: 'feature', icon: 'tabler-award', untitled: 'عنوان الميزة مطلوب.', added: 'تمت إضافة ميزة «لماذا نحن».', saved: 'تم تحديث الميزة.', gone: 'تم حذف الميزة.' }],
  ['process', { table: 'landing_process_steps' as const, kind: 'process', icon: 'tabler-circle-check', untitled: 'عنوان الخطوة مطلوب.', added: 'تمت إضافة خطوة العمل.', saved: 'تم تحديث خطوة العمل.', gone: 'تم حذف خطوة العمل.' }],
]);
const shownItem = ({ id, icon, title, description, sort_order, is_active }: Item) => ({ id, icon, title, description, sort_order, is_active });
/** The texts of the public home page, with "why us" and "how we work" on it. */
@Controller('landing/about')
@Screen('signed-in')
export class LandingAboutController {
  constructor(private readonly web: WebService, private readonly site: SiteContent) {}
  private get db() { return this.site.prisma.db; }

  @Get() @RequirePermission(`${AREA}.view`)
  async index(@Res() _res: Response) {
    const [about, features, steps] = await Promise.all([this.site.about(), this.db.landing_feature_items.findMany({ orderBy: IN_ORDER }), this.db.landing_process_steps.findMany({ orderBy: IN_ORDER })]);
    return this.web.page('LandingAbout/Index', { section: aboutSection(about), features: features.map(shownItem), processSteps: steps.map(shownItem), aboutTablesReady: true, processTablesReady: true });
  }

  @Put('section') @RequirePermission(`${AREA}.edit`)
  async saveSection(@Res() _res: Response) {
    const names = Object.keys(LENGTHS) as (keyof typeof LENGTHS)[];
    const body = await validForm((sent) => ({
      is_visible: required(flag), why_is_visible: required(flag), ...Object.fromEntries(names.map((name) => [name, NEEDED.includes(name) ? required(string(LENGTHS[name])) : words(LENGTHS[name])])),
      highlights: nullable(list, maxItems(6)), ...eachOf(sent, 'highlights', { icon: () => words(80), label: () => required(string(120)) }),
    }), {
      eyebrow: 'شارة قسم من نحن مطلوبة.', title: 'عنوان قسم من نحن مطلوب.', why_eyebrow: 'شارة قسم لماذا نحن مطلوبة.', why_title: 'عنوان قسم لماذا نحن مطلوب.', ...Object.fromEntries(keysOf(formBody().highlights).map((key) => [`highlights.${key}.label`, `highlights.${key}.label مطلوب عند تعبئة highlights.`])),
    });
    await this.site.about({
      is_visible: truthy(body.is_visible), why_is_visible: truthy(body.why_is_visible), highlights: highlights(body.highlights),
      ...Object.fromEntries(names.filter((name) => body[name] !== undefined || CLEARED.includes(name)).map((name) => [name, text(body[name]) || null])),
    });
    return this.web.redirect(HOME, { success: 'تم حفظ محتوى الصفحة الرئيسية بنجاح.' });
  }

  private kind(name: string) { const kind = KINDS.get(name); if (!kind) throw new NotFound(); return kind; }
  private async form(kind: string) {
    const { icon, untitled } = this.kind(kind);
    const body = await validForm({ icon: words(80), title: required(string(200)), description: words(500), sort_order: place, is_active: shown }, { title: untitled });
    return { icon: text(body.icon) || icon, title: text(body.title), description: text(body.description) || null, sort_order: float(body.sort_order), is_active: flagged(body.is_active, true), updated_at: this.site.now() };
  }
  /** Both tables have the same columns. */
  private table = (kind: string) => this.db[this.kind(kind).table] as unknown as TenantTable;

  @Get(':kind/create') @RequirePermission(`${AREA}.create`)
  async create(@Param('kind') kind: string, @Res() _res: Response) { return this.web.page('LandingAbout/Create', { kind: this.kind(kind).kind }); }
  @Get(':kind/:id/edit') @RequirePermission(`${AREA}.edit`)
  async edit(@Param('kind') kind: string, @Param('id') id: string, @Res() _res: Response) {
    return this.web.page('LandingAbout/Edit', { kind: this.kind(kind).kind, feature: shownItem(await this.site.one(this.kind(kind).table, id)) });
  }
  @Post(':kind') @RequirePermission(`${AREA}.create`)
  async store(@Param('kind') kind: string, @Res() _res: Response) {
    const data = await this.form(kind);
    await this.table(kind).create({ data: { ...data, created_at: data.updated_at } });
    return this.web.redirect(HOME, { success: this.kind(kind).added });
  }
  @Put(':kind/:id') @RequirePermission(`${AREA}.edit`)
  async update(@Param('kind') kind: string, @Param('id') id: string, @Res() _res: Response) {
    const item = await this.site.one(this.kind(kind).table, id);
    await this.table(kind).updateMany({ where: { id: item.id }, data: await this.form(kind) });
    return this.web.redirect(HOME, { success: this.kind(kind).saved });
  }
  @Delete(':kind/:id') @RequirePermission(`${AREA}.delete`)
  async destroy(@Param('kind') kind: string, @Param('id') id: string, @Res() _res: Response) {
    const item = await this.site.one(this.kind(kind).table, id);
    await this.table(kind).deleteMany({ where: { id: item.id } });
    return this.web.redirect(HOME, { success: this.kind(kind).gone });
  }
}
type TenantTable = SiteContent['prisma']['db']['landing_feature_items'];
