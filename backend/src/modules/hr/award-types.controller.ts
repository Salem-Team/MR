import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { amount, Check, every, flag, nullable, oneOf, required, string, text, validForm } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { HrLists } from './hr-lists.service';
import { HrService } from './hr.service';
import { stay } from './stay';

const HOME = '/hr/award-types';
const [VIEW, CREATE, EDIT] = ['hr.appreciations.view', 'hr.appreciations.create', 'hr.appreciations.edit'];
const OPENED = [VIEW, CREATE, EDIT];
/** Every kind has its own look, so nobody picks an icon by hand. */
const LOOKS: Record<string, [icon: string, color: string]> = {
  recognition: ['tabler-heart-handshake', '#1C75BC'], monetary: ['tabler-currency-dollar', '#22C55E'], gift: ['tabler-gift', '#F59E0B'], certificate: ['tabler-certificate', '#F97316'], trophy: ['tabler-trophy', '#EAB308'],
  achievement: ['tabler-rosette-discount-check', '#7367F0'], performance: ['tabler-chart-line', '#0EA5E9'], incentive: ['tabler-target-arrow', '#10B981'], bonus: ['tabler-cash', '#16A34A'],
};

@Controller('hr/award-types')
@Screen('signed-in')
@RequirePermission(VIEW)
export class AwardTypesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly lists: HrLists) {}

  @Get() @OpenedByHrSettings(...OPENED)
  async index(@Res() _res: Response) {
    const user = currentUser();
    return this.web.page('HR/AwardTypes/Index', { awardTypes: await this.lists.awardTypes(), can: { create: user.can(CREATE), edit: user.can(EDIT) } });
  }

  private async form(id?: bigint) {
    const free = (column: 'name' | 'name_ar', message: string): Check => async (value) =>
      ((await context().db.award_types.count({ where: { [column]: text(value), tenant_id: currentUser().tenantId, ...(id && { id: { not: id } }) } })) ? message : null);
    const body = await validForm({
      name: required(every(string(255), free('name', 'هذا الاسم موجود بالفعل داخل نفس الشركة.'))), name_ar: nullable(every(string(255), free('name_ar', 'الاسم العربي موجود بالفعل داخل نفس الشركة.'))), description: nullable(string(2000)),
      type: required(every(string(), oneOf(...Object.keys(LOOKS)))), default_amount: nullable(amount(0, 999_999.99)), is_active: nullable(flag),
    }, { name: 'الاسم بالإنجليزية (أو المعرف) مطلوب.', type: 'تصنيف النوع مطلوب.' });
    const [icon, color] = LOOKS[text(body.type)]!;
    return { name: text(body.name), name_ar: text(body.name_ar) || null, ...(body.description !== undefined && { description: text(body.description) || null }), type: text(body.type), default_amount: text(body.default_amount) || 0, is_active: flagged(body.is_active, true), icon, color, updated_at: this.hr.now() };
  }

  @Post() @RequirePermission(CREATE) @OpenedByHrSettings(...OPENED)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.prisma.db.award_types.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.redirect(stay(HOME), { success: 'تمت إضافة نوع التقدير.' });
  }

  @Put(':id') @RequirePermission(EDIT) @OpenedByHrSettings(...OPENED)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const type = await this.find(id);
    await this.prisma.db.award_types.update({ where: { id: type.id }, data: await this.form(type.id) });
    return this.web.redirect(stay(HOME), { success: 'تم تحديث نوع التقدير.' });
  }

  @Delete(':id') @RequirePermission(EDIT) @OpenedByHrSettings(...OPENED)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const type = await this.find(id);
    // The table would take the deleted awards of this type with it, so those hold it too.
    if (await context().db.appreciations.count({ where: { award_type_id: type.id } })) return this.web.redirect(stay(HOME), { error: 'لا يمكن حذف النوع لأنه مرتبط بتقديرات مسجّلة.' });
    await this.prisma.db.award_types.delete({ where: { id: type.id } });
    return this.web.redirect(stay(HOME), { success: 'تم حذف نوع التقدير.' });
  }

  private async find(id: string) {
    const type = await this.prisma.db.award_types.findFirst({ where: { id: BigInt(id) } });
    if (!type) throw new NotFound();
    return type;
  }
}
