import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { amount, between, eachOf, every, flag, integer, list, nullable, oneOf, required, sometimes, string, text, validForm } from '../../common/fields';
import { float, round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { HrLists } from './hr-lists.service';
import { HrService, Tx } from './hr.service';

const PERMISSION = 'hr.salaries.view_all';
const money = amount(0, 99_999.99);

/** Templates that say how a salary is worked out. One of them is the company's default. */
@Controller('hr/payroll-schema')
@Screen('signed-in')
@RequirePermission(PERMISSION)
export class PayrollSchemaController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly lists: HrLists) {}

  @Get() @OpenedByHrSettings(PERMISSION)
  async index(@Res() _res: Response) { return this.web.page('HR/PayrollSchema/Index', { schemas: await this.lists.schemas() }); }

  private async form() {
    const body = await validForm((sent) => ({
      name: required(string(120)), name_ar: required(string(120)), is_default: sometimes(flag), late_deduction_type: required(oneOf('per_occurrence', 'per_minute')), late_deduction_value: required(money), late_grace_minutes: nullable(every(integer, between(0, 240))),
      late_strict_mode: sometimes(flag), transport_allowance_default: nullable(money), misconduct_deduction_default: nullable(money), leave_deduction_daily_ratio: nullable(amount(0, 1)), bonus_default: nullable(money), incentive_items: nullable(list),
      ...eachOf(sent, 'incentive_items', { label: () => nullable(string(255)), amount: () => nullable(money) }),
    }));
    const items = Object.values((body.incentive_items ?? []) as Record<string, { label?: unknown; amount?: unknown }>).map((item) => ({ label: text(item?.label), amount: float(item?.amount ?? 0) }));
    return {
      name: text(body.name), name_ar: text(body.name_ar), is_default: flagged(body.is_default), late_deduction_type: text(body.late_deduction_type), late_deduction_value: text(body.late_deduction_value), late_grace_minutes: Number(text(body.late_grace_minutes)), late_strict_mode: flagged(body.late_strict_mode),
      transport_allowance_default: text(body.transport_allowance_default) || 0, misconduct_deduction_default: text(body.misconduct_deduction_default) || 0, bonus_default: text(body.bonus_default) || 0,
      leave_deduction_daily_ratio: text(body.leave_deduction_daily_ratio) || round(1 / Math.max(1, Math.trunc(Number(await setting('hr.salary_day_divisor')) || 0)), 4), incentive_items: items.filter((item) => item.label && item.amount > 0), updated_at: this.hr.now(),
    };
  }
  private onlyDefault = (tx: Tx, id: bigint) => this.prisma.within(tx).payroll_schema.updateMany({ where: { id: { not: id }, is_default: true }, data: { is_default: false, updated_at: this.hr.now() } });

  @Post() @OpenedByHrSettings(PERMISSION)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.hr.transaction(async (tx) => {
      const { payroll_schema: schemas } = this.prisma.within(tx);
      const first = !(await schemas.count());
      const { id, is_default: chosen } = await schemas.create({ data: { ...data, is_default: data.is_default || first, created_at: data.updated_at } });
      if (chosen) await this.onlyDefault(tx, id);
    });
    return this.web.back({ success: 'تم إنشاء قالب المرتبات بنجاح.' });
  }

  @Put(':id') @OpenedByHrSettings(PERMISSION)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const schema = await this.find(id);
    const data = await this.form();
    await this.hr.transaction(async (tx) => {
      await tx.payroll_schema.update({ where: { id: schema.id }, data });
      if (data.is_default) await this.onlyDefault(tx, schema.id);
    });
    return this.web.back({ success: 'تم تحديث القالب بنجاح.' });
  }

  @Delete(':id') @OpenedByHrSettings(PERMISSION)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const schema = await this.find(id);
    if ((await this.prisma.db.payroll_schema.count()) <= 1) return this.web.back({ error: 'يجب الإبقاء على قالب مرتبات واحد على الأقل.' });
    if (schema.is_default) return this.web.back({ error: 'عيّن قالباً آخر كافتراضي أولاً، ثم احذف هذا القالب.' });
    await this.hr.transaction(async (tx) => {
      await tx.users.updateMany({ where: { payroll_schema_id: schema.id, deleted_at: null }, data: { payroll_schema_id: null, updated_at: this.hr.now() } });
      await tx.payroll_schema.delete({ where: { id: schema.id } });
    });
    return this.web.back({ success: 'تم حذف القالب.' });
  }

  @Post(':id/set-default') @OpenedByHrSettings(PERMISSION)
  async setDefault(@Res() _res: Response, @Param('id') id: string) {
    const schema = await this.find(id);
    await this.hr.transaction(async (tx) => {
      await this.onlyDefault(tx, schema.id);
      await tx.payroll_schema.update({ where: { id: schema.id }, data: { is_default: true, updated_at: this.hr.now() } });
    });
    return this.web.back({ success: 'تم تعيين القالب الافتراضي.' });
  }

  private async find(id: string) {
    const schema = await this.prisma.db.payroll_schema.findFirst({ where: { id: BigInt(id) } });
    if (!schema) throw new NotFound();
    return schema;
  }
}
