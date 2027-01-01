import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { Response } from 'express';
import { OpenedByHrSettings, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser } from '../../common/context';
import { amount, called, every, required, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { HrLists } from './hr-lists.service';
import { HrService, ROSTER } from './hr.service';
import { PayrollService } from './payroll.service';

const [VIEW, EDIT] = ['settings.system.view', 'settings.system.edit'];
const SHARES = ['social_employee', 'social_employer', 'medical_employee', 'medical_employer', 'employee', 'employer'] as const;

@Controller('hr')
@Screen('signed-in')
@RequirePermission(VIEW)
export class InsuranceController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly lists: HrLists, private readonly payroll: PayrollService) {}

  /** shortcut: everyone on one page because the totals cover everyone, split it into pages when a company has thousands. */
  @Get('insurance') @RequirePermission('hr.employees.view')
  async index(@Res() _res: Response) {
    const user = currentUser();
    const now = this.hr.now();
    const monthEnd = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 0));
    const [plans, people] = await Promise.all([
      this.prisma.db.medical_insurance_plans.findMany({ select: { id: true, name: true } }),
      this.prisma.db.users.findMany({ where: { ...ROSTER, status: { not: 'terminated' }, ...(user.branchScope === null ? {} : { branch_id: user.branchScope }) }, orderBy: [{ name: 'asc' }, { id: 'asc' }] }),
    ]);
    const rows = await Promise.all(people.map(async (one) => {
      const money = user.seesSalaryOf(one.id);
      return {
        id: one.id, name: one.name, employee_code: one.employee_code, email: one.email, phone: one.phone, social_insured: one.social_insured, social_insurance_number: one.social_insurance_number, wage: money && one.social_insured ? float(one.social_insurable_wage) : null,
        medical_insured: one.medical_insured, plan: (one.medical_insured && plans.find((plan) => plan.id === one.medical_plan_id)?.name) || null, shares: money ? await this.payroll.insuranceShares(one, monthEnd) : null,
      };
    }));
    return this.web.page('HR/Insurance/Index', {
      rows, totals: user.seesAllSalaries ? Object.fromEntries(SHARES.map((key) => [key, round(sum(rows.map((row) => row.shares![key])))])) : null,
      counts: { social: rows.filter((row) => row.social_insured).length, medical: rows.filter((row) => row.medical_insured).length },
    });
  }

  @Get('insurance-plans') @OpenedByHrSettings(VIEW, EDIT)
  async plans(@Res() _res: Response) { return this.web.page('SystemSettings/InsurancePlans', { plans: await this.lists.medicalPlans() }); }

  private async form() {
    const body = await validForm((sent) => ({
      name: called('اسم الفئة', required(string(100))), monthly_cost: called('التكلفة الشهرية', required(amount(0, 1_000_000))),
      employee_share: called('حصة الموظف', required(every(amount(0, Infinity), (value, label) => (float(value) <= float(sent.monthly_cost) ? null : `يجب أن تكون قيمة ${label} أقل من أو تساوي ${text(sent.monthly_cost)}.`)))),
    }), { name: 'اسم الفئة مطلوب.', monthly_cost: 'التكلفة الشهرية مطلوب.', employee_share: 'حصة الموظف مطلوب.' });
    return { name: text(body.name), monthly_cost: text(body.monthly_cost), employee_share: text(body.employee_share), updated_at: this.hr.now() };
  }

  @Post('insurance-plans') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(VIEW, EDIT)
  async store(@Res() _res: Response) {
    const data = await this.form();
    await this.prisma.db.medical_insurance_plans.create({ data: { ...data, created_at: data.updated_at } });
    return this.web.back({ success: 'تمت إضافة فئة التأمين الطبي' });
  }

  @Put('insurance-plans/:id') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const plan = await this.find(id);
    await this.prisma.db.medical_insurance_plans.update({ where: { id: plan.id }, data: await this.form() });
    return this.web.back({ success: 'تم تحديث فئة التأمين الطبي' });
  }

  @Delete('insurance-plans/:id') @RequirePermission(VIEW, EDIT) @OpenedByHrSettings(VIEW, EDIT)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const plan = await this.find(id);
    if (await context().db.users.count({ where: { medical_plan_id: plan.id, deleted_at: null } })) return this.web.back({ error: 'لا يمكن حذف فئة مسجل عليها موظفون' });
    await this.prisma.db.medical_insurance_plans.delete({ where: { id: plan.id } });
    return this.web.back({ success: 'تم حذف فئة التأمين الطبي' });
  }

  private async find(id: string) {
    const plan = await this.prisma.db.medical_insurance_plans.findFirst({ where: { id: BigInt(id) } });
    if (!plan) throw new NotFound();
    return plan;
  }
}
