import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { between, distinct, eachOf, exists, flag, integer, list, matches, nullable, required, Rule, say, string, plainForm } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientScope } from '../clients/client-scope';
import { LeadStatusesService } from './lead-statuses.service';
import { randomKey } from './random-key';

const fail = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };
interface Status { id: bigint; tenant_id: bigint | null; key: string; is_default: boolean }

@Controller()
@Screen('signed-in')
@RequirePermission('clients.manage_lead_statuses')
export class LeadStatusesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly statuses: LeadStatusesService) {}

  @Get('system/settings/crm-stages')
  async index(@Res() _res: Response) {
    await this.statuses.defaultPipeline();
    return this.web.page('SystemSettings/CrmStages', {
      pipelines: () => this.prisma.db.lead_pipelines.findMany({ orderBy: [{ is_default: 'desc' }, { id: 'asc' }], select: { id: true, name: true, is_default: true } }),
      stages: () => this.statuses.withClients(),
    });
  }

  @Post('system/settings/crm-stages/reorder')
  async reorder(@Res() _res: Response) {
    const body = await plainForm((form) => ({ ids: required(list), ...eachOf(form, 'ids', { '': (all) => ({ presence: 'sometimes', checks: [integer, distinct(all)] }) }) }));
    const now = this.scope.now();
    await this.prisma.db.$transaction(Object.values(body.ids as object).map((id, i) => this.prisma.db.lead_statuses.updateMany({ where: { id: BigInt(id as string) }, data: { sort_order: i + 1, updated_at: now } })));
    return this.web.back();
  }

  private name = async () => ({ name: (await plainForm({ name: required(string(100)) }, { name: 'الاسم مطلوب' })).name as string, updated_at: this.scope.now() });

  @Post('system/settings/crm-stages/pipelines')
  async addPipeline(@Res() _res: Response) {
    const data = await this.name();
    await this.prisma.db.lead_pipelines.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.back({ success: 'تم إضافة المسار' });
  }

  @Put('system/settings/crm-stages/pipelines/:id')
  async renamePipeline(@Res() _res: Response, @Param('id') id: string) {
    const pipeline = await this.pipeline(id);
    await context().db.lead_pipelines.update({ where: { id: pipeline.id }, data: await this.name() });
    return this.web.back({ success: 'تم تحديث المسار' });
  }

  @Delete('system/settings/crm-stages/pipelines/:id')
  async removePipeline(@Res() _res: Response, @Param('id') id: string) {
    const pipeline = await this.pipeline(id);
    const { db } = context();
    if (pipeline.is_default || (await db.lead_statuses.count({ where: { pipeline_id: pipeline.id } }))) fail('name', 'لا يمكن حذف المسار الافتراضي أو مسار به مراحل');
    await db.lead_pipelines.delete({ where: { id: pipeline.id } });
    return this.web.back({ success: 'تم حذف المسار' });
  }

  private async pipeline(id: string) {
    const pipeline = await this.prisma.db.lead_pipelines.findFirst({ where: { id: BigInt(id) } });
    if (!pipeline) throw new NotFound();
    return pipeline;
  }

  @Post('system/settings/crm-stages/:id/sub-statuses')
  async addSub(@Res() _res: Response, @Param('id') id: string) {
    const status = await this.status(id);
    const data = await this.name();
    await context().db.lead_sub_statuses.create({ data: { ...data, lead_status_id: status.id, tenant_id: status.tenant_id, created_at: data.updated_at } });
    return this.web.back({ success: 'تم إضافة الحالة الفرعية' });
  }

  @Put('system/settings/crm-stages/sub-statuses/:id')
  async renameSub(@Res() _res: Response, @Param('id') id: string) {
    const sub = await this.sub(id);
    await context().db.lead_sub_statuses.update({ where: { id: sub }, data: await this.name() });
    return this.web.back({ success: 'تم تحديث الحالة الفرعية' });
  }

  @Delete('system/settings/crm-stages/sub-statuses/:id')
  async removeSub(@Res() _res: Response, @Param('id') id: string) {
    const sub = await this.sub(id);
    const { db } = context();
    if (await db.clients.count({ where: { lead_sub_status_id: sub } })) fail('name', 'لا يمكن حذف حالة فرعية مستخدمة في عملاء');
    await db.lead_sub_statuses.delete({ where: { id: sub } });
    return this.web.back({ success: 'تم حذف الحالة الفرعية' });
  }

  private async sub(id: string) {
    const sub = await this.prisma.db.lead_sub_statuses.findFirst({ where: { id: BigInt(id) }, select: { id: true } });
    if (!sub) throw new NotFound();
    return sub.id;
  }
  private async status(id: string): Promise<Status> {
    const status = await this.prisma.db.lead_statuses.findFirst({ where: { id: BigInt(id) } });
    if (!status) throw new NotFound();
    return status;
  }

  // The addresses under /leads also need the clients screen itself.
  private checkClients() { if (!currentUser().canOpenClients) throw new Denied(); }

  @Post('leads/lead-statuses') @RequirePermission(OWN_RULE)
  async store(@Res() _res: Response) {
    this.mayManage();
    const { key, pipeline_id: pipeline, ...data } = await this.form();
    const now = this.scope.now();
    const id = (await this.prisma.db.lead_statuses.create({ data: {
      ...data, key: key ?? `stage_${randomKey(8)}`, pipeline_id: pipeline ?? (await this.statuses.defaultPipeline()).id, created_at: now, updated_at: now,
    }, select: { id: true } })).id;
    await this.oneDefault(id, currentUser().tenantId, data.is_default);
    return this.web.back({ success: 'تم إضافة المرحلة' });
  }

  @Put('leads/lead-statuses/:id') @RequirePermission(OWN_RULE)
  async update(@Res() _res: Response, @Param('id') id: string) {
    this.mayManage();
    const status = await this.status(id);
    const { key: _, pipeline_id: __, ...data } = await this.form(status);
    if (status.is_default && !data.is_default) fail('is_default', 'يجب أن تبقى مرحلة افتراضية واحدة؛ عيّن مرحلة أخرى كافتراضية أولاً');
    await context().db.lead_statuses.update({ where: { id: status.id }, data: { ...data, updated_at: this.scope.now() } });
    await this.oneDefault(status.id, status.tenant_id, data.is_default);
    return this.web.back({ success: 'تم تحديث المرحلة' });
  }

  @Delete('leads/lead-statuses/:id') @RequirePermission(OWN_RULE)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    this.mayManage();
    const status = await this.status(id);
    const { tenantId } = currentUser();
    const { db } = context();
    if (status.is_default) fail('status', 'لا يمكن حذف المرحلة الافتراضية');
    if (await db.clients.count({ where: { lead_status_id: status.id, ...(tenantId === null ? {} : { tenant_id: tenantId }) } })) fail('status', 'لا يمكن حذف مرحلة مستخدمة في عملاء؛ يمكنك تعطيلها بدلاً من ذلك');
    if (['lost', 'done'].includes(status.key)) fail('status', 'مرحلة أساسية يعتمد عليها النظام ولا يمكن حذفها');
    await db.lead_statuses.delete({ where: { id: status.id } });
    return this.web.back({ success: 'تم حذف المرحلة' });
  }

  private mayManage() {
    this.checkClients();
    if (!currentUser().can('clients.manage_lead_statuses')) throw new Denied();
  }

  private oneDefault = (id: bigint, tenantId: bigint | null, isDefault: boolean) => isDefault && context().db.lead_statuses.updateMany({ where: { tenant_id: tenantId, id: { not: id } }, data: { is_default: false, updated_at: this.scope.now() } });

  private async form(status?: Status) {
    const tenant = status ? status.tenant_id : currentUser().tenantId;
    // The key and the pipeline are set once, when the status is made.
    const fixed: Rule = { presence: 'nullable', checks: [(_, label) => `${label} غير مسموح به.`] };
    const free = async (key: unknown) => ((await context().db.lead_statuses.count({ where: { tenant_id: tenant, key: String(key) } })) ? 'المفتاح مستخدم بالفعل' : null);
    const body = await plainForm({
      key: status ? fixed : nullable(string(50), say('المفتاح أحرف إنجليزية صغيرة وأرقام و _ فقط', matches(/^[a-z0-9_]+$/)), free), name: required(string(255)), name_en: required(string(255)),
      color: required(string(), say('اللون بصيغة #RRGGBB', matches(/^(#[0-9a-fA-F]{6}|primary|secondary|success|info|warning|error)$/))),
      sort_order: required(integer, between(0, 2_147_483_647)), is_default: required(flag), is_active: required(flag), probability: required(integer, between(0, 100)), expected_days: required(integer, between(0, 3650)),
      pipeline_id: status ? fixed : nullable(integer, exists('lead_pipelines', { tenant_id: tenant })),
    }, { name: 'اسم المرحلة مطلوب', name_en: 'الاسم بالإنجليزية مطلوب', color: 'اللون مطلوب', probability: 'الاحتمالية مطلوبة', expected_days: 'الأيام المتوقعة مطلوبة' });
    const data = {
      key: (body.key ?? null) as string | null, name: body.name as string, name_en: body.name_en as string, color: body.color as string, sort_order: Number(body.sort_order), is_default: truthy(body.is_default), is_active: truthy(body.is_active),
      probability: Number(body.probability), expected_days: Number(body.expected_days), pipeline_id: body.pipeline_id ? BigInt(body.pipeline_id as string) : null,
    };
    if (data.is_default && ['done', 'lost'].includes(status?.key ?? data.key ?? '')) fail('is_default', 'مرحلة الإغلاق (مكتملة أو خسارة) لا تصلح كمرحلة افتراضية للعملاء الجدد');
    if (data.is_default && !data.is_active) fail('is_active', 'المرحلة الافتراضية يجب أن تكون مفعلة');
    return data;
  }
}
