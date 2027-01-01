import { readFile } from 'node:fs/promises';
import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { landing_contacts as Message, landing_footer_settings as Footer, landing_trusted_partners as Partner } from '@prisma/client';
import type { Response } from 'express';
import { RequireAnyPermission, RequirePermission } from '../../auth/auth.guard';
import { web } from '../../common/context';
import { between, Check, flag, integer, nullable, plainForm, required, say, string, text, validForm } from '../../common/fields';
import { float, truthy } from '../../common/numbers';
import { pageOf, paginate } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { file, kinds, maxKilobytes, randomName, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { url } from '../clients/client-form.service';
import { fileUrl } from '../clients/documents';
import { email } from '../finance/paper-form';
import { IN_ORDER, place, SiteContent, words } from './site';

/** Any one of them opens the map of the website's screens. */
const HUB = ['landing.content.view', 'site.contact_infos.view', 'site.services.view', 'site.resource_articles.view', 'site.blog_settings.edit', 'site.article_leads.view', 'landing.contacts.view', 'landing.trusted.view', 'landing.stats.view', 'landing.about.view', 'landing.footer.view'];
const MESSAGES_A_PAGE = 20;
export const TRUST = 'يثق بنا شركات ومؤسسات رائدة';
export const FOOTER_TEXTS = ['map_embed_url', 'map_external_url', 'footer_tagline', 'footer_intro', 'heading_about', 'heading_services', 'heading_quick_links', 'heading_contact'] as const;
const shownMessage = ({ id, name, email: address, phone, message, created_at }: Message) => ({ id, name, email: address, phone, message, created_at });
const shownPartner = ({ id, name, show_name, icon, logo_path: logo, sort_order, is_active }: Partner) => ({ id, name, show_name, icon, logo_url: logo ? fileUrl(logo) : null, sort_order, is_active });

/** Messages visitors left, who trusts the company, and the foot of the page. */
@Controller('landing')
@Screen('signed-in')
export class LandingController {
  constructor(private readonly web: WebService, private readonly site: SiteContent, private readonly files: PublicFiles) {}
  private get db() { return this.site.prisma.db; }

  @Get('content') @RequireAnyPermission(...HUB)
  async hub(@Res() _res: Response) { return this.web.page('LandingContent/Index', { accessSlugs: HUB }); }

  @Get('contacts') @RequirePermission('landing.contacts.view')
  async messages(@Res() _res: Response) {
    const { req } = web();
    const { landing_contacts: all } = this.db;
    const [rows, total] = await Promise.all([all.findMany({ orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: MESSAGES_A_PAGE, skip: (pageOf(req) - 1) * MESSAGES_A_PAGE }), all.count()]);
    return this.web.page('LandingContacts/Index', { contacts: paginate(req, rows, total, MESSAGES_A_PAGE) });
  }
  @Get('contacts/:id') @RequirePermission('landing.contacts.view')
  async message(@Param('id') id: string, @Res() _res: Response) { return this.web.page('LandingContacts/Show', { contact: shownMessage(await this.site.one('landing_contacts', id)) }); }
  @Get('contacts/:id/edit') @RequirePermission('landing.contacts.edit')
  async editMessage(@Param('id') id: string, @Res() _res: Response) { return this.web.page('LandingContacts/Edit', { contact: shownMessage(await this.site.one('landing_contacts', id)) }); }

  @Put('contacts/:id') @RequirePermission('landing.contacts.edit')
  async saveMessage(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('landing_contacts', id);
    const body = await validForm({ name: required(string(255)), email: nullable(say('أدخل بريداً إلكترونياً صحيحاً.', email), string(255)), phone: words(30), message: required(string(2000)) }, { name: 'الاسم مطلوب.', message: 'الرسالة مطلوبة.' });
    const sent = Object.fromEntries(['email', 'phone'].filter((name) => body[name] !== undefined).map((name) => [name, text(body[name]) || null]));
    await this.db.landing_contacts.updateMany({ where: { id: found }, data: { ...sent, name: text(body.name), message: text(body.message), updated_at: this.site.now() } });
    return this.web.redirect('/landing/contacts', { success: 'تم تحديث الرسالة بنجاح.' });
  }
  @Delete('contacts/:id') @RequirePermission('landing.contacts.delete')
  async deleteMessage(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('landing_contacts', id);
    await this.db.landing_contacts.deleteMany({ where: { id: found } });
    return this.web.redirect('/landing/contacts', { success: 'تم حذف الرسالة بنجاح.' });
  }

  private async trust() {
    const now = this.site.now();
    return (await this.db.landing_trust_settings.findFirst({ orderBy: { id: 'asc' } })) ?? this.db.landing_trust_settings.create({ data: { heading: TRUST, created_at: now, updated_at: now } });
  }
  @Get('trust') @RequirePermission('landing.trusted.view')
  async partners(@Res() _res: Response) {
    const [{ heading }, partners] = await Promise.all([this.trust(), this.db.landing_trusted_partners.findMany({ orderBy: IN_ORDER })]);
    return this.web.page('LandingTrust/Index', { settings: { heading }, partners: partners.map(shownPartner), trustTablesReady: true });
  }
  @Put('trust/heading') @RequirePermission('landing.trusted.edit')
  async saveHeading(@Res() _res: Response) {
    const body = await validForm({ heading: required(string(500)) }, { heading: 'نص العنوان مطلوب.' });
    await this.db.landing_trust_settings.updateMany({ where: { id: (await this.trust()).id }, data: { heading: text(body.heading), updated_at: this.site.now() } });
    return this.web.redirect('/landing/trust', { success: 'تم حفظ عنوان قسم الثقة.' });
  }
  /** A drawing may carry a script, which would run when its file is opened by itself. */
  private plainDrawing: Check = async (value) => (value instanceof Upload && value.kind === 'svg' && /<(script|foreignObject|iframe|embed|object)|\son\w+\s*=|javascript:|<!ENTITY/i.test((await readFile(value.path)).toString('utf8')) ? 'ملف SVG يحتوي على أوامر برمجية. احفظه كصورة PNG أو ارفع نسخة بدونها.' : null);
  private async savePartner(old: Partner | null) {
    const body = await validForm({
      name: required(string(255)), show_name: nullable(flag), icon: words(80), logo: nullable(file, say('اللوجو يجب أن يكون صورة بصيغة PNG أو JPG أو JPEG أو WEBP أو SVG.', kinds('png', 'jpg', 'jpeg', 'webp', 'svg')), say('حجم اللوجو يجب ألا يتجاوز 3 ميجابايت.', maxKilobytes(3072)), this.plainDrawing), remove_logo: nullable(flag), sort_order: place, is_active: nullable(flag),
    }, { name: 'اسم الشريك أو الجهة مطلوب.' });
    const on = (name: string) => body[name] === undefined || truthy(body[name]);
    const now = this.site.now();
    const logo = body.logo instanceof Upload ? body.logo : null;
    const path = logo && (await this.files.keep(logo, 'landing/trusted-partners', `${randomName(40)}.${logo.kind}`));
    const data = { name: text(body.name), icon: text(body.icon) || 'tabler-building', show_name: on('show_name'), sort_order: Number(body.sort_order ?? 0), is_active: on('is_active'), ...(path ? { logo_path: path } : old && truthy(body.remove_logo) && { logo_path: null }), updated_at: now };
    try { await (old ? this.db.landing_trusted_partners.updateMany({ where: { id: old.id }, data }) : this.db.landing_trusted_partners.create({ data: { ...data, created_at: now } })); } catch (error) { await this.files.remove(path); throw error; }
    if (old && 'logo_path' in data) await this.files.remove(old.logo_path);
  }
  @Post('trust/partners') @RequirePermission('landing.trusted.create')
  async store(@Res() _res: Response) {
    await this.savePartner(null);
    return this.web.redirect('/landing/trust', { success: 'تمت إضافة العنصر بنجاح.' });
  }
  @Put('trust/partners/:id') @RequirePermission('landing.trusted.edit')
  async update(@Param('id') id: string, @Res() _res: Response) {
    await this.savePartner(await this.site.one('landing_trusted_partners', id));
    return this.web.redirect('/landing/trust', { success: 'تم تحديث العنصر بنجاح.' });
  }
  @Delete('trust/partners/:id') @RequirePermission('landing.trusted.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const partner = await this.site.one('landing_trusted_partners', id);
    await this.db.landing_trusted_partners.deleteMany({ where: { id: partner.id } });
    await this.files.remove(partner.logo_path);
    return this.web.redirect('/landing/trust', { success: 'تم حذف العنصر بنجاح.' });
  }
  @Get('trust/partners/create') @RequirePermission('landing.trusted.create')
  async addPartner(@Res() _res: Response) { return this.web.page('LandingTrust/Create', {}); }
  @Get('trust/partners/:id/edit') @RequirePermission('landing.trusted.edit')
  async editPartner(@Param('id') id: string, @Res() _res: Response) { return this.web.page('LandingTrust/Edit', { partner: shownPartner(await this.site.one('landing_trusted_partners', id)) }); }

  private saveFooterRow = (data: Partial<Footer> = {}) => this.site.settings('landing_footer_settings', {}, data);
  @Get('footer') @RequirePermission('landing.footer.view')
  async footer(@Res() _res: Response) {
    const row = await this.saveFooterRow();
    return this.web.page('LandingFooter/Index', {
      settings: { map_enabled: row.map_enabled, map_height_px: row.map_height_px, show_vendor_credit: row.show_vendor_credit, ...Object.fromEntries(FOOTER_TEXTS.map((name) => [name, row[name] ?? ''])) }, footerTablesReady: true,
    });
  }
  @Put('footer') @RequirePermission('landing.footer.edit')
  async saveFooter(@Res() _res: Response) {
    const body = await plainForm({
      map_enabled: required(flag), map_height_px: required(integer, between(200, 900)), map_embed_url: words(8000), map_external_url: nullable(string(2048), url('رابط الخريطة الخارجي يجب أن يكون عنوان https صالحاً.')), footer_tagline: words(500), footer_intro: words(5000),
      heading_about: words(120), heading_services: words(120), heading_quick_links: words(120), heading_contact: words(120), show_vendor_credit: required(flag),
    });
    const embed = text(body.map_embed_url);
    if (embed && !embed.startsWith('https://')) return this.web.backWithErrors({ map_embed_url: ['رابط التضمين يجب أن يبدأ بـ https:// (مثال: خرائط Google أو OpenStreetMap embed).'] });
    await this.saveFooterRow({ map_enabled: truthy(body.map_enabled), map_height_px: float(body.map_height_px), show_vendor_credit: truthy(body.show_vendor_credit), ...Object.fromEntries(FOOTER_TEXTS.map((name) => [name, text(body[name]) || null])) });
    return this.web.redirect('/landing/footer', { success: 'تم حفظ إعدادات الفوتر والخريطة.' });
  }
}
