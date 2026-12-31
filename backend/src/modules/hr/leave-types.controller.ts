import { Controller, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { currentUser } from '../../common/context';
import { between, called, every, flag, integer, plainForm, required, string, text } from '../../common/fields';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { flagged } from '../inventory/lookups';
import { HrService } from './hr.service';

const [VIEW, EDIT] = ['settings.system.view', 'settings.system.edit'];

@Controller('hr/leave-types')
@Screen('signed-in')
@RequirePermission(VIEW)
export class LeaveTypesController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService) {}

  @Get() @OpenedByHrSettings(VIEW, EDIT)
  async index(@Res() _res: Response) {
    return this.web.page('SystemSettings/LeaveTypes', {
      types: await this.prisma.db.leave_types.findMany({ orderBy: { id: 'asc' }, select: { id: true, name: true, name_ar: true, max_days_per_year: true, is_paid: true, requires_attachment: true, is_active: true } }), canEdit: currentUser().can(EDIT),
    });
  }

  private async form() {
    const body = await plainForm({
      name_ar: called('اسم النوع', required(string(100))), max_days_per_year: called('عدد الأيام في السنة', required(every(integer, between(0, 365)))), is_paid: required(flag), requires_attachment: required(flag), is_active: required(flag),
    }, { name_ar: 'اسم النوع مطلوب.', max_days_per_year: 'عدد الأيام في السنة مطلوب.' });
    return { name_ar: text(body.name_ar), max_days_per_year: Number(text(body.max_days_per_year)), is_paid: flagged(body.is_paid), requires_attachment: flagged(body.requires_attachment), is_active: flagged(body.is_active), updated_at: this.hr.now() };
  }

  @Post() @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(VIEW, EDIT)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.prisma.db.leave_types.create({ data: { ...data, name: data.name_ar, created_at: data.updated_at } });
    return this.web.back({ success: 'تمت إضافة نوع الإجازة.' });
  }

  @Put(':id') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const type = await this.prisma.db.leave_types.findFirst({ where: { id: BigInt(id) } });
    if (!type) throw new NotFound();
    const data = await this.form();
    await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'leave_types', type.id);
      const { max_days_per_year: before } = await tx.leave_types.findUniqueOrThrow({ where: { id: type.id } });
      await tx.leave_types.update({ where: { id: type.id }, data });
      // Only the difference: days taken, days carried over and changes made for one person stay as they are.
      const more = { increment: data.max_days_per_year - before };
      if (more.increment) await tx.leave_balances.updateMany({ where: { leave_type_id: type.id, year: { gte: data.updated_at.getUTCFullYear() } }, data: { total_allocated: more, remaining: more, updated_at: data.updated_at } });
    });
    return this.web.back({ success: 'تم حفظ نوع الإجازة.' });
  }
}
