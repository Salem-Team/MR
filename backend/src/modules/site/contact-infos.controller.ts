import { createHash, randomUUID } from 'node:crypto';
import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { site_contact_infos as Info } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { called, Check, formBody, nullable, oneOf, required, string, text, wrongFields } from '../../common/fields';
import { ValidationError } from '../../common/errors';
import { float } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { slugOf } from '../roles/job-titles';
import { crud, freeSlug, IN_ORDER, place, shown, SiteContent, slugShape } from './site';

const HOME = '/site/contact-infos';
const AREA = 'site.contact_infos';
const TYPES = { email: 'البريد الإلكتروني', phone_mobile: 'موبايل', phone_landline: 'أرضي', branch: 'فرع / عنوان' };
const OF_BRANCHES = ['slug', 'locality', 'governorate', 'telephone'];

/** "street - area - governorate": the last two parts. */
export function partsOf(address: string) {
  const last = /(?:–|-)\s*([^–-]+)\s*$/u.exec(address);
  if (!last) return { locality: '', governorate: '' };
  return { locality: /(?:–|-)\s*([^–-]+)\s*$/u.exec(address.slice(0, last.index).trim())?.[1]?.trim() ?? '', governorate: last[1]!.trim() };
}
export const latin = (value: string) => slugOf(value, '-') || `branch-${createHash('md5').update(value).digest('hex').slice(0, 8)}`;

/** Phones, mails and branches shown at the foot of every public page. Each branch has a page of its own at its slug. */
@Controller('site/contact-infos')
@Screen('signed-in')
export class ContactInfosController {
  constructor(private readonly web: WebService, private readonly site: SiteContent) {}
  private get infos() { return this.site.prisma.db.site_contact_infos; }

  @Get() @RequirePermission(`${AREA}.view`)
  async index(@Res() _res: Response) { return this.web.page('SiteContactInfos/Index', { items: await this.infos.findMany({ orderBy: IN_ORDER }), types: TYPES, can: crud(AREA) }); }
  @Get('create') @RequirePermission(`${AREA}.create`)
  async create(@Res() _res: Response) { return this.web.page('SiteContactInfos/Create', { types: TYPES }); }
  @Get(':id/edit') @RequirePermission(`${AREA}.edit`)
  async edit(@Param('id') id: string, @Res() _res: Response) { return this.web.page('SiteContactInfos/Edit', { item: await this.site.one('site_contact_infos', id), types: TYPES }); }

  private isTaken = async (slug: string, id?: bigint) => (await this.infos.count({ where: { slug, ...(id && { id: { not: id } }) } })) > 0;

  private async form(info?: Info) {
    const body = formBody();
    if (typeof body.slug === 'string') body.slug = body.slug.toLowerCase();
    const isBranch = body.type === 'branch';
    if (!isBranch) for (const name of OF_BRANCHES) body[name] = null;
    const free: Check = async (value) => ((await this.isTaken(text(value), info?.id)) ? 'رابط الفرع مستخدم بالفعل.' : null);
    const errors = await wrongFields(body, {
      type: called('نوع عنصر التواصل', required(string(), oneOf(...Object.keys(TYPES)))), label: nullable(string(120)), value: called('قيمة عنصر التواصل', required(string(2000))), value_extra: called('قيمة إضافية', nullable(string(2000))),
      slug: called('رابط الفرع', nullable(string(120), slugShape('رابط الفرع يجب أن يكون بالإنجليزية الصغيرة مع شرطات فقط (مثال: faisal-giza).'), free)), locality: called('المنطقة', nullable(string(120))), governorate: called('المحافظة', nullable(string(120))),
      telephone: called('هاتف الفرع', nullable(string(40))), sort_order: called('ترتيب العرض', place), is_active: called('حالة الظهور', shown),
    }, { type: 'نوع عنصر التواصل مطلوب.', value: 'قيمة عنصر التواصل مطلوبة.' });
    if (Object.keys(errors).length) throw new ValidationError(errors);
    const sent = Object.fromEntries(['label', 'value_extra', ...OF_BRANCHES].filter((name) => body[name] !== undefined).map((name) => [name, text(body[name]) || null]));
    return { ...sent, type: text(body.type), value: text(body.value), sort_order: float(body.sort_order), is_active: flagged(body.is_active, true), ...(isBranch && { slug: await this.slugFor(body, info) }), updated_at: this.site.now() };
  }

  /** Left empty, a branch keeps the address people already have: its own slug, or the one its public page was given. */
  private async slugFor(body: Record<string, unknown>, info?: Info) {
    const given = text(body.slug) || info?.slug?.trim().toLowerCase() || (info && (await this.publicSlug(info)));
    if (given) return this.withinColumn(given, info?.id);
    const seed = text(body.locality) || text(body.label) || 'branch';
    const area = slugOf(text(body.governorate), '-');
    return this.withinColumn(`${slugOf(seed, '-') || `branch-${randomUUID().slice(0, 8)}`}${area && `-${area}`}`, info?.id);
  }
  private withinColumn = (slug: string, id?: bigint) => freeSlug(slug.slice(0, 120), 120, (one) => this.isTaken(one, id));

  private async publicSlug(info: Info) {
    const shownBranches = await this.infos.findMany({ where: { type: 'branch', is_active: true }, orderBy: IN_ORDER, select: { id: true } });
    const at = shownBranches.findIndex(({ id }) => id === info.id);
    if (at < 0) return null;
    const { locality, governorate } = partsOf(info.value.trim());
    return `${latin(locality || info.label?.trim() || `branch-${at + 1}`)}${governorate && `-${latin(governorate)}`}`;
  }

  @Post() @RequirePermission(`${AREA}.create`)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.infos.create({ data: { ...data, created_at: data.updated_at } });
    return this.done('تمت إضافة عنصر الاتصال بنجاح.');
  }
  @Put(':id') @RequirePermission(`${AREA}.edit`)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const info = await this.site.one('site_contact_infos', id);
    await this.infos.updateMany({ where: { id: info.id }, data: await this.form(info) });
    return this.done('تم تحديث عنصر الاتصال بنجاح.');
  }
  @Delete(':id') @RequirePermission(`${AREA}.delete`)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const { id: found } = await this.site.one('site_contact_infos', id);
    await this.infos.deleteMany({ where: { id: found } });
    return this.done('تم حذف عنصر الاتصال بنجاح.');
  }
  private async done(success: string) { await this.site.everyPageChanged(); return this.web.redirect(HOME, { success }); }
}
