import { Injectable } from '@nestjs/common';
import { Prisma } from '@prisma/client';
import type { users as Employee } from '@prisma/client';
import { hash } from 'bcrypt';
import { context, currentUser, web } from '../../common/context';
import { ValidationError } from '../../common/errors';
import { amount, between, date, dayBefore, exists, filled, flag, integer, list, nullable, oneOf, parseDay, positive, required, Rule, sometimes, string, wrongFields } from '../../common/fields';
import { float } from '../../common/numbers';
import { clean, labelOf } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { WebService } from '../../web/web.service';
import { optionNames } from '../crm/people';
import { customPayroll, PayrollService } from './payroll.service';

type Body = Record<string, unknown>;
const isOn = (value: unknown) => value === true || ['1', 'true', 'on', 'yes'].includes(`${value as string}`.toLowerCase());
const id = (value: unknown) => (value === null || value === undefined ? null : BigInt(value as string | number));
const PAY = ['salary', 'pay_type', 'payroll_mode', 'payroll_schema_id', 'payroll_custom_json', 'social_insured', 'social_insurance_number', 'social_insurable_wage', 'social_insurance_start_date', 'medical_insured', 'medical_card_number', 'medical_plan_id', 'medical_insurance_start_date'];
/** How a checked field is stored. The rest is stored as sent. */
const AS: Record<string, (value: unknown) => unknown> = {
  ...Object.fromEntries(['department_id', 'manager_id', 'designation_id', 'branch_id', 'default_cost_center_id', 'work_site_id', 'payroll_schema_id', 'medical_plan_id'].map((name) => [name, id])),
  ...Object.fromEntries(['date_of_birth', 'joining_date', 'social_insurance_start_date', 'medical_insurance_start_date'].map((name) => [name, (value: unknown) => value && parseDay(value)])),
  ...Object.fromEntries(['salary', 'social_insurable_wage'].map((name) => [name, (value: unknown) => value === null ? null : `${value as string}`])),
  ...Object.fromEntries(['social_insured', 'medical_insured'].map((name) => [name, isOn])),
  experience_years: Number, email: (value) => String(value).toLowerCase(),
};
/** Fields that are not columns of the employee's row, or need work of their own. */
const APART = ['password', 'permissions', 'shift_id', 'shift_effective_from', 'extra_work_site_ids', 'payroll_mode', 'payroll_custom_json'];

/** The form never shows what is blocked (`!slug`), so a save keeps it. Only newly picking a permission lifts its block. */
export function keepBlocked(before: unknown, chosen: string[]): string[] {
  const had = (Array.isArray(before) ? before : []).filter((slug): slug is string => typeof slug === 'string');
  return [...chosen, ...had.filter((slug) => slug.startsWith('!') && (had.includes(slug.slice(1)) || !chosen.includes(slug.slice(1))))];
}

export interface EmployeeForm {
  columns: Prisma.usersUncheckedUpdateInput & { name: string; email: string; role: string; status: string };
  /** undefined when the form did not send them: they stay as they are. */
  permissions?: string[];
  extraSites?: bigint[];
  shift: { id: bigint; from: Date | null } | null;
}

/** Reads and checks the form for a new employee, or for `employee`. */
@Injectable()
export class EmployeeFormReader {
  constructor(private readonly payroll: PayrollService, private readonly prisma: TenantPrisma, private readonly web: WebService) {}

  async read(employee: Employee | null): Promise<EmployeeForm> {
    const body = clean(web().req.body ?? {}) as Body;
    const user = currentUser();
    const rules = await this.rules(body, employee);
    const errors = await wrongFields(body, rules);
    Object.assign(errors, await this.wrongItems(body, employee, errors));
    if (Object.keys(errors).length) throw new ValidationError(errors);
    if (employee?.id === user.id && !user.isSuperAdmin && body.manager_id !== undefined && id(body.manager_id) !== employee.manager_id) {
      throw new ValidationError({ manager_id: ['لا يمكنك تغيير مديرك المباشر'] });
    }

    const names = Object.keys(rules).filter((name) => body[name] !== undefined && !APART.includes(name) && (user.editsSalaries || !PAY.includes(name)));
    const columns = Object.fromEntries(names.map((name) => [name, name in AS ? AS[name]!(body[name]) : body[name]])) as EmployeeForm['columns'];
    // Inspection areas belong to a site engineer only.
    if (body.role !== 'site_engineer') columns.areas = [];
    if (user.editsSalaries) {
      columns.payroll_mode = body.payroll_mode === 'custom' ? 'custom' : 'schema';
      if (columns.payroll_mode === 'custom') columns.payroll_schema_id = null;
      columns.payroll_custom_json = (customPayroll(body.payroll_custom_json) as Prisma.InputJsonValue | null) ?? Prisma.DbNull;
    }
    if (user.branchScope !== null) columns.branch_id = user.branchScope;
    if (typeof body.password === 'string') {
      // PHP only knows the hash under its own prefix; the two are the same algorithm.
      columns.password = (await hash(body.password, 12)).replace(/^\$2b\$/, '$2y$');
      columns.portal_password_recoverable = this.web.encrypter.encrypt(body.password);
    }
    const sites = body.extra_work_site_ids === undefined ? undefined : Object.values(body.extra_work_site_ids as object).map((site) => BigInt(site as string));
    return {
      columns,
      ...(body.permissions ? { permissions: Object.values(body.permissions) as string[] } : {}),
      ...(sites ? { extraSites: sites } : {}),
      shift: body.shift_id == null ? null : { id: id(body.shift_id)!, from: parseDay(body.shift_effective_from) },
    };
  }

  /** In Laravel's order, which decides the first message people see. */
  private async rules(body: Body, employee: Employee | null): Promise<Record<string, Rule>> {
    const user = currentUser();
    const company = user.tenantId === null ? {} : { tenant_id: user.tenantId };
    const byAttendance = ['daily', 'hourly'].includes(body.pay_type as string);
    const hasShifts = (await this.prisma.db.shifts.count({ where: { is_active: true } })) > 0;
    return {
      phone: required(string(20)), date_of_birth: required(dayBefore(this.payroll.now())), experience_years: required(integer, between(0, 60)),
      marital_status: required(oneOf('single', 'married', 'divorced', 'widowed')), gender: required(oneOf('male', 'female')),
      ...(user.editsSalaries ? await this.insuranceRules(body, company) : {}),
      name: required(string(255)), email: required(this.freeEmail(employee), string(255)), password: employee ? nullable(string(0, 8)) : required(string(0, 8)),
      role: required(exists('roles', { deleted_at: null }, 'slug')),
      department_id: nullable(exists('departments', company)), manager_id: nullable(integer, this.manager(employee)),
      default_cost_center_id: nullable(exists('cost_centers', { ...company, deleted_at: null })), project_cost_basis: filled(oneOf('hours', 'days')),
      work_site_id: nullable(exists('work_sites', company)), extra_work_site_ids: sometimes(list),
      // A title made for a role belongs to no company.
      designation_id: nullable(exists('designations', user.tenantId === null ? {} : { OR: [company, { tenant_id: null }] })), branch_id: nullable(exists('branches', company)),
      joining_date: nullable(date), employment_type: nullable(oneOf('full-time', 'part-time', 'contract')), pay_type: filled(oneOf('monthly', 'daily', 'hourly')),
      // By the day or the hour, no rate would mean no pay.
      salary: byAttendance && user.editsSalaries ? required(amount(-Infinity), positive) : nullable(amount()),
      status: required(oneOf('active', 'inactive', 'suspended', 'on_leave', 'terminated')), address: nullable(string()),
      emergency_contact_name: nullable(string(255)), emergency_contact_phone: nullable(string(20)), permissions: nullable(list),
      payroll_mode: nullable(oneOf('schema', 'custom')), payroll_schema_id: nullable(exists('payroll_schema', company)), payroll_custom_json: nullable(list),
      areas: sometimes(list),
      shift_id: hasShifts ? required(exists('shifts', company)) : nullable(exists('shifts', company)),
      shift_effective_from: { presence: 'nullable', checks: [date] },
    };
  }

  private async insuranceRules(body: Body, company: object): Promise<Record<string, Rule>> {
    const setting = await this.payroll.settings();
    const wage = amount(float(setting('hr.insurance_min_wage')), float(setting('hr.insurance_max_wage')));
    const plan = exists('medical_insurance_plans', company);
    return {
      social_insured: sometimes(flag), social_insurance_number: nullable(string(50)), social_insurable_wage: isOn(body.social_insured) ? required(wage) : nullable(amount()), social_insurance_start_date: nullable(date),
      medical_insured: sometimes(flag), medical_card_number: nullable(string(50)), medical_plan_id: isOn(body.medical_insured) ? required(plan) : nullable(plan), medical_insurance_start_date: nullable(date),
    };
  }

  private async wrongItems(body: Body, employee: Employee | null, errors: Record<string, string[]>) {
    const found: Record<string, string[]> = {};
    if (body.shift_id != null && body.shift_effective_from == null && !errors.shift_effective_from) {
      found.shift_effective_from = [`${labelOf('shift_effective_from')} مطلوب عند تعبئة ${labelOf('shift_id')}.`];
    }
    const { tenantId } = currentUser();
    const each = async (field: string, check: Rule['checks'][number]) => {
      const values = errors[field] || !body[field] ? [] : Object.entries(body[field]);
      for (const [index, value] of values) {
        const label = `${field}.${index}`;
        const repeated = field === 'extra_work_site_ids' && values.filter(([, other]) => String(other) === String(value)).length > 1;
        const message = repeated ? `قيم مكررة في ${label}.` : await check(value, label);
        if (message) found[`${field}.${index}`] = [message].flat();
      }
    };
    await each('extra_work_site_ids', exists('work_sites', tenantId === null ? {} : { tenant_id: tenantId }));
    await each('permissions', exists('permissions', {}, 'slug'));
    await this.wrongAreas(body, employee, errors, found);
    return found;
  }

  /** From the settings' list; what the employee already has stays accepted. */
  private async wrongAreas(body: Body, employee: Employee | null, errors: Record<string, string[]>, found: Record<string, string[]>) {
    if (errors.areas || body.role !== 'site_engineer' || !body.areas) return;
    const areas = Object.values(body.areas);
    const kept = Array.isArray(employee?.areas) ? employee.areas : [];
    const allowed = new Set<unknown>([...(await optionNames(this.prisma, 'area')), ...kept]);
    if (areas.some((area) => !allowed.has(area)) || new Set(areas).size !== areas.length) found.areas = ['المنطقة المختارة غير موجودة في قائمة المناطق'];
  }

  private freeEmail = (employee: Employee | null) => async (value: unknown, label: string) => {
    if (typeof value !== 'string' || !/^[^\s@]+@[^\s@]+$/.test(value)) return `صيغة ${label} غير صحيحة.`;
    // Across companies and deleted accounts, as the database's own rule is.
    const taken = await context().db.users.count({ where: { email: value.toLowerCase(), ...(employee ? { id: { not: employee.id } } : {}) } });
    return taken ? `قيمة ${label} مستخدمة من قبل.` : null;
  };

  /** Someone in the same company, but neither the employee nor anyone below them. */
  private manager = (employee: Employee | null) => async (value: unknown) => {
    const { users } = context().db;
    const tenant = employee?.tenant_id ?? currentUser().tenantId;
    const seen = new Set<bigint>();
    let node = await users.findFirst({ where: { id: BigInt(value as string), tenant_id: tenant, deleted_at: null }, select: { id: true, manager_id: true } });
    if (!node) return 'المدير المختار غير موجود';
    while (employee && node && !seen.has(node.id)) {
      if (node.id === employee.id) return 'لا يمكن أن يكون الموظف مديراً لنفسه أو أحد مرؤوسيه مديراً له';
      seen.add(node.id);
      node = node.manager_id ? await users.findFirst({ where: { id: node.manager_id, deleted_at: null }, select: { id: true, manager_id: true } }) : null;
    }
    return null;
  };
}
