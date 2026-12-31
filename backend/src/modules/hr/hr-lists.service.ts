import { Injectable } from '@nestjs/common';
import { context, currentUser, web } from '../../common/context';
import { float } from '../../common/numbers';
import { pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';

const byName = [{ name: 'asc' as const }, { id: 'asc' as const }];
export const arabicFirst = [{ name_ar: 'asc' as const }, ...byName];

/** Lists that have a screen of their own and a tab in the HR settings. */
@Injectable()
export class HrLists {
  constructor(private readonly prisma: TenantPrisma) {}

  awardTypes = async () => {
    const rows = await this.prisma.db.award_types.findMany({ orderBy: arabicFirst });
    const given = await context().db.appreciations.groupBy({ by: ['award_type_id'], where: { award_type_id: { in: rows.map((row) => row.id) }, deleted_at: null }, _count: true });
    return rows.map((row) => ({ ...row, default_amount: row.default_amount.toFixed(2), appreciations_count: given.find((one) => one.award_type_id === row.id)?._count ?? 0 }));
  };

  schemas = async () => {
    const rows = await this.prisma.db.payroll_schema.findMany({ orderBy: [{ is_default: 'desc' }, ...arabicFirst] });
    const users = await context().db.users.groupBy({ by: ['payroll_schema_id'], where: { payroll_schema_id: { in: rows.map((row) => row.id) }, deleted_at: null }, _count: true });
    return rows.map((row) => ({
      id: row.id, name: row.name, name_ar: row.name_ar, is_default: row.is_default, late_deduction_type: row.late_deduction_type, late_deduction_value: float(row.late_deduction_value), late_grace_minutes: row.late_grace_minutes, late_strict_mode: row.late_strict_mode,
      transport_allowance_default: float(row.transport_allowance_default), misconduct_deduction_default: float(row.misconduct_deduction_default), leave_deduction_daily_ratio: float(row.leave_deduction_daily_ratio), bonus_default: float(row.bonus_default),
      incentive_items: row.incentive_items ?? [], users_count: users.find((one) => one.payroll_schema_id === row.id)?._count ?? 0,
    }));
  };

  medicalPlans = async () => (await this.prisma.db.medical_insurance_plans.findMany({ orderBy: byName })).map((row) => ({ ...row, monthly_cost: float(row.monthly_cost), employee_share: float(row.employee_share) }));

  openings = async () => {
    const { req } = web();
    const perPage = perPageOf(req);
    const select = { id: true, name: true };
    const { job_openings: openings, departments, designations } = this.prisma.db;
    const [total, rows, units, titles] = await Promise.all([
      openings.count(), openings.findMany({ orderBy: { id: 'desc' }, skip: (pageOf(req) - 1) * perPage, take: perPage, include: { _count: { select: { job_applicants: { where: { tenant_id: currentUser().tenantId ?? undefined } } } } } }),
      departments.findMany({ where: { is_active: true }, orderBy: byName, select }), designations.findMany({ where: { is_active: true }, orderBy: byName, select }),
    ]);
    // One that was switched off since still shows on the opening it was chosen for.
    const [unit, title] = await Promise.all([
      departments.findMany({ where: { id: { in: rows.flatMap((row) => row.department_id ?? []) } }, select }), designations.findMany({ where: { id: { in: rows.flatMap((row) => row.designation_id ?? []) } }, select }),
    ]);
    return {
      openings: paginate(req, rows.map(({ _count: count, ...row }) => ({ ...row, applicants_count: count.job_applicants, department: unit.find((one) => one.id === row.department_id) ?? null, designation: title.find((one) => one.id === row.designation_id) ?? null })), total, perPage),
      departments: units, designations: titles, can: { manage: currentUser().can('hr.recruitment.manage') },
    };
  };
}
