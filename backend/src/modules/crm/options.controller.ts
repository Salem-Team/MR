import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { between, flag, integer, required, string, plainForm } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';

export const OPTION_TYPES: Record<string, string> = {
  lead_source: 'مصادر العملاء', loss_reason: 'أسباب الخسارة', activity_type: 'أنواع الأنشطة', meeting_type: 'أنواع الاجتماعات', priority: 'الأولويات', area: 'المناطق', unit_type: 'أنواع الوحدات', unit_finishing: 'حالات الوحدات',
};
const UNIT_TYPES = ['unit_type', 'unit_finishing'];
const DEFAULTS: Record<string, string[]> = {
  lead_source: ['فيسبوك', 'إنستغرام', 'واتساب', 'مكالمة', 'الموقع الإلكتروني', 'إحالة', 'الحملات', 'إدخال يدوي', 'أخرى'],
  loss_reason: ['إمكانيات ضعيفة', 'تاريخ التسليم', 'المنطقة', 'طلب غير مناسب', 'لا يوجد رد', 'غير مهتم', 'تأجيل نهائي من العميل', 'خارج نطاق الخدمة', 'الرقم غلط', 'غير متاح دائمًا', 'تعاقد مع مكتب آخر', 'نظام السداد', 'التوقيت', 'عميل غير صالح', 'مكرر', 'أخرى'],
  activity_type: ['مكالمة', 'واتساب', 'رسالة نصية', 'بريد إلكتروني', 'اجتماع', 'معاينة', 'متابعة', 'إرسال خيارات', 'متابعة رأي العميل', 'أخرى'],
  meeting_type: ['اجتماع بالمكتب', 'اجتماع أونلاين', 'معاينة موقع', 'أخرى'],
  priority: ['منخفضة', 'متوسطة', 'عالية', 'عاجلة'],
  area: [],
  unit_type: ['شقة', 'فيلا', 'دوبلكس', 'شاليه'],
  unit_finishing: ['طوب أحمر', 'محارة', 'نصف تشطيب', 'متشطبة', 'تشطيب شركة', 'رفع كفاءة', 'تصميم', 'تنفيذ'],
};
/** Clients keep the name of their option in this column. */
const CLIENT_COLUMN: Record<string, string> = { lead_source: 'source', priority: 'priority', unit_type: 'unit_type', unit_finishing: 'unit_finishing' };
interface Option { id: bigint; tenant_id: bigint | null; type: string; name: string }

@Controller('system/settings/crm-options/:type')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class CrmOptionsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  private ability = (type: string, action: 'view' | 'edit') => (UNIT_TYPES.includes(type) ? 'clients.manage_unit_options' : `settings.system.${action}`);
  private allow(type: string, action: 'view' | 'edit') {
    if (!OPTION_TYPES[type]) throw new NotFound();
    if (!currentUser().can(this.ability(type, action))) throw new Denied();
  }

  @Get()
  index(@Res() _res: Response, @Param('type') type: string) {
    this.allow(type, 'view');
    return this.web.page('SystemSettings/CrmOptions', {
      type, title: OPTION_TYPES[type],
      options: () => this.prisma.db.crm_options.findMany({ where: { type }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }], select: { id: true, name: true, sort_order: true, is_active: true } }),
      canEdit: currentUser().can(this.ability(type, 'edit')),
      tabs: UNIT_TYPES.includes(type) ? UNIT_TYPES.map((unit) => ({ type: unit, title: OPTION_TYPES[unit] })) : [],
    });
  }

  @Post()
  async store(@Res() _res: Response, @Param('type') type: string) {
    this.allow(type, 'edit');
    const data = await this.form(type);
    const now = this.scope.now();
    await this.prisma.db.crm_options.create({ data: { type, ...data, created_at: now, updated_at: now } });
    return this.web.back({ success: 'تمت الإضافة بنجاح' });
  }

  @Post('restore-defaults')
  async restore(@Res() _res: Response, @Param('type') type: string) {
    this.allow(type, 'edit');
    const { db } = context();
    const mine = { type, tenant_id: currentUser().tenantId };
    const rows = await db.crm_options.findMany({ where: mine, select: { name: true, sort_order: true } });
    const now = this.scope.now();
    const order = Math.max(0, ...rows.map((row) => row.sort_order));
    const missing = DEFAULTS[type]!.filter((name) => !rows.some((row) => row.name === name));
    await db.crm_options.createMany({ data: missing.map((name, i) => ({ ...mine, name, sort_order: order + i + 1, is_active: true, created_at: now, updated_at: now })) });
    return this.web.back({ success: 'تمت استعادة القيم الافتراضية' });
  }

  @Put(':id')
  async update(@Res() _res: Response, @Param('type') type: string, @Param('id') id: string) {
    this.allow(type, 'edit');
    const option = await this.find(type, id);
    const data = await this.form(type, option);
    await context().db.$transaction(async (tx) => {
      // Records that hold the old name follow it, deleted ones too.
      if (data.name !== option.name) {
        const where = { tenant_id: option.tenant_id };
        const changed = { updated_at: this.scope.now() };
        const column = CLIENT_COLUMN[type];
        if (column) await tx.clients.updateMany({ where: { ...where, [column]: option.name }, data: { ...changed, [column]: data.name } });
        if (type === 'meeting_type') await tx.calendar_events.updateMany({ where: { ...where, meeting_type: option.name }, data: { ...changed, meeting_type: data.name } });
      }
      await tx.crm_options.update({ where: { id: option.id }, data: { ...data, updated_at: this.scope.now() } });
    });
    return this.web.back({ success: 'تم التحديث بنجاح' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('type') type: string, @Param('id') id: string) {
    this.allow(type, 'edit');
    const option = await this.find(type, id);
    const { db } = context();
    const where = { tenant_id: option.tenant_id };
    const column = CLIENT_COLUMN[type];
    const used = column ? await db.clients.count({ where: { ...where, [column]: option.name } }) : type === 'meeting_type' ? await db.calendar_events.count({ where: { ...where, meeting_type: option.name } }) : 0;
    if (used) throw new ValidationError({ name: ['لا يمكن حذف خيار مستخدم؛ يمكنك تعطيله بدلاً من ذلك'] });
    await db.crm_options.delete({ where: { id: option.id } });
    return this.web.back({ success: 'تم الحذف بنجاح' });
  }

  private async find(type: string, id: string): Promise<Option> {
    const option = /^\d{1,18}$/.test(id) ? await this.prisma.db.crm_options.findFirst({ where: { id: BigInt(id) } }) : null;
    if (option?.type !== type) throw option ? new NotFound(NOT_FOUND_MESSAGE) : new NotFound();
    return option;
  }

  private async form(type: string, option?: Option) {
    const tenant = option ? option.tenant_id : currentUser().tenantId;
    const free = async (name: unknown) => ((await context().db.crm_options.count({ where: { tenant_id: tenant, type, name: String(name), ...(option ? { id: { not: option.id } } : {}) } })) ? 'هذا الاسم موجود بالفعل' : null);
    const body = await plainForm({ name: required(string(50), free), sort_order: required(integer, between(0, 100_000)), is_active: required(flag) }, { name: 'الاسم مطلوب' });
    return { name: body.name as string, sort_order: Number(body.sort_order), is_active: truthy(body.is_active) };
  }
}
