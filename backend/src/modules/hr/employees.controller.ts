import { randomInt } from 'node:crypto';
import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Prisma, users as Employee } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { UsersService } from '../../auth/users.service';
import { context, currentUser, runInContext, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NotificationsService } from '../../common/notifications.service';
import { round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { rowId } from '../../common/validation';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { accessChanged, profileChanged, signInChanged } from '../roles/access-cache';
import { countTitle, isJobRole, syncRoles, titleChanged, titleRole } from '../roles/job-titles';
import { brief, RolesService, Tx } from '../roles/roles.service';
import { EmployeeForm, EmployeeFormReader } from './employee-form';
import { clock, EmployeesService, timeText } from './employees.service';
import { PayrollService } from './payroll.service';
import { monthPerformance } from './performance';
import { stay } from './stay';

const PROTECTED_EMAIL = 'superadmin@admin.com';
const DOCUMENT_TYPES: Record<string, string> = { id_card: 'صورة البطاقة', passport: 'جواز السفر', contract: 'عقد العمل', certificate: 'شهادة', cv: 'السيرة الذاتية', other: 'أخرى' };
const NOTHING = { base_salary: 0, bonuses: 0, transport_allowance: 0, overtime: 0, deduction_late: 0, deduction_advance: 0, deduction_leave: 0, deduction_misconduct: 0, deduction_absence: 0, deduction_other: 0, deduction_insurance: 0, adjustment_addition: 0, deduction_adjustment: 0, total_income: 0, total_deductions: 0, net_salary: 0 };
const DAY = 86_400_000;
const idAndName = { id: true, name: true } as const;
const byName = { name: 'asc' } as const;
const NAMED = { id: true, name: true, name_ar: true } as const;

const fileSize = (bytes: number) => {
  let unit = 0;
  for (; bytes > 1024 && unit < 3; unit++) bytes /= 1024;
  return `${round(bytes)} ${['B', 'KB', 'MB', 'GB'][unit]}`;
};

@Controller('hr/employees')
@Screen('signed-in')
@RequirePermission('hr.employees.view')
export class EmployeesController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly users: UsersService, private readonly roles: RolesService,
    private readonly employees: EmployeesService, private readonly payroll: PayrollService, private readonly form: EmployeeFormReader, private readonly notifications: NotificationsService,
  ) {}

  @Get()
  index(@Res() _res: Response) {
    const user = currentUser();
    const { db } = this.prisma;
    const filters = filtersOf(web().req, ['search', 'status', 'department_id', 'branch_id']);
    return this.web.page('HR/Employees/Index', {
      employees: () => this.list(filters),
      departments: () => db.departments.findMany({ select: idAndName, orderBy: byName }),
      branches: () => db.branches.findMany({ where: { is_active: true, ...(user.branchScope === null ? {} : { id: user.branchScope }) }, select: idAndName, orderBy: byName }),
      filters,
      can: { create: user.can('hr.employees.create'), edit: user.can('hr.employees.edit'), delete: user.can('hr.employees.delete') },
    });
  }

  /** Only what the table shows: Laravel sends every column of each person, address and insurance number included. */
  private async list(filters: { search?: string | null; status?: string | null; department_id?: string | null; branch_id?: string | null }) {
    const { req } = web();
    const { db } = this.prisma;
    const perPage = perPageOf(req);
    const like = { contains: filters.search ?? '', mode: 'insensitive' as const };
    const branch = currentUser().branchScope ?? (filters.branch_id ? rowId(filters.branch_id) ?? -1n : null);
    const where: Prisma.usersWhereInput = {
      role: { notIn: ['client', 'partner'] },
      ...(branch === null ? {} : { branch_id: branch }),
      ...(filters.search ? { OR: [{ name: like }, { email: like }, { employee_code: like }] } : {}),
      ...(filters.status ? { status: filters.status } : {}),
      ...(filters.department_id ? { department_id: rowId(filters.department_id) ?? -1n } : {}),
    };
    const [total, rows] = await Promise.all([
      db.users.count({ where }),
      db.users.findMany({
        where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage,
        select: { id: true, name: true, email: true, employee_code: true, status: true, department_id: true, designation_id: true, branch_id: true },
      }),
    ]);
    const ids = (values: (bigint | null)[]) => ({ id: { in: values.filter((id) => id !== null) } });
    // A title made for a role belongs to no company, so what an employee already has is read without that filter.
    const held = context().db;
    const [departments, titles, branches] = await Promise.all([
      held.departments.findMany({ where: { ...ids(rows.map((r) => r.department_id)), deleted_at: null }, select: idAndName }),
      held.designations.findMany({ where: { ...ids(rows.map((r) => r.designation_id)), deleted_at: null }, select: NAMED }),
      db.branches.findMany({ where: ids(rows.map((r) => r.branch_id)), select: idAndName }),
    ]);
    const pick = <T extends { id: bigint }>(list: T[], id: bigint | null) => list.find((row) => row.id === id) ?? null;
    return paginate(req, rows.map((row) => ({ ...row, department: pick(departments, row.department_id), designation: pick(titles, row.designation_id), branch: pick(branches, row.branch_id) })), total, perPage);
  }

  /** The choices both forms offer. */
  private options(employee: Employee | null) {
    const { db } = this.prisma;
    const user = currentUser();
    const tenant = employee?.tenant_id ?? user.tenantId;
    return {
      departments: () => db.departments.findMany({ select: idAndName, orderBy: byName }),
      designations: () => db.designations.findMany({ select: NAMED, orderBy: byName }),
      branches: () => db.branches.findMany({ where: { is_active: true }, select: { ...idAndName, code: true }, orderBy: byName }),
      roles: () => context().db.roles.findMany({ where: { is_active: true, deleted_at: null }, select: { ...NAMED, slug: true }, orderBy: byName }),
      permissions: async () => (await this.roles.permissions('name')).map(brief),
      payrollSchemas: () => db.payroll_schema.findMany({ select: { ...NAMED, is_default: true }, orderBy: [{ is_default: 'desc' }, { name_ar: 'asc' }, byName] }),
      shifts: async () => (await db.shifts.findMany({ where: { is_active: true }, orderBy: [{ name_ar: 'asc' }, byName] })).map((s) => ({
        id: s.id, name: s.name, name_ar: s.name_ar, start_time: timeText(s.start_time), end_time: timeText(s.end_time), shift_type: s.shift_type, working_days: s.working_days,
      })),
      canEditSalary: user.editsSalaries,
      managers: () => context().db.users.findMany({ where: { tenant_id: tenant, status: 'active', deleted_at: null, ...(employee ? { id: { not: employee.id } } : {}) }, select: { ...idAndName, employee_code: true }, orderBy: byName }),
      costCenters: () => db.cost_centers.findMany({ where: { OR: [{ is_active: true }, { id: employee?.default_cost_center_id ?? -1n }] }, select: { ...idAndName, code: true, project_id: true }, orderBy: byName }),
      workSites: () => db.work_sites.findMany({ select: idAndName, orderBy: byName }),
      medicalPlans: () => db.medical_insurance_plans.findMany({ select: idAndName, orderBy: byName }),
    };
  }

  @Get('create') @RequirePermission('hr.employees.create')
  create(@Res() _res: Response) {
    return this.web.page('HR/Employees/Create', { prefill: () => this.applicant(), ...this.options(null) });
  }

  /** Hiring an applicant: the link carries only their number. */
  private async applicant() {
    const id = rowId(web().req.query.applicant);
    if (!id || !currentUser().can('hr.recruitment.view')) return null;
    const row = await this.prisma.db.job_applicants.findFirst({ where: { id }, select: { name: true, phone: true, email: true, experience_years: true, marital_status: true, gender: true, date_of_birth: true } });
    return row && { ...row, date_of_birth: row.date_of_birth && dayText(row.date_of_birth) };
  }

  @Post() @RequirePermission('hr.employees.create')
  async store(@Res() _res: Response) {
    const form = await this.form.read(null);
    const actor = currentUser();
    const role = await this.assertMayGive(form);
    const now = this.roles.now();
    const id = await context().db.$transaction(async (tx) => {
      const { columns } = form;
      const { id } = await tx.users.create({ data: {
        ...(columns as Prisma.usersUncheckedCreateInput), employee_code: await this.freeCode(tx), tenant_id: actor.tenantId, created_at: now, updated_at: now,
      }, select: { id: true } });
      const title = (columns.designation_id as bigint | null | undefined) ?? null;
      await countTitle(tx, title, actor.tenantId, now);
      if (title) await titleChanged(tx, id, null, title, actor.id, now);
      await this.saveSites(tx, id, form);
      await this.saveRole(tx, id, role, title !== null);
      if (form.permissions) await tx.users.update({ where: { id }, data: { permissions: form.permissions } });
      if (['employee', 'client'].includes(role.slug)) await this.ensureDashboard(tx, id);
      await this.saveShift(tx, id, form);
      return id;
    });
    await this.changed(id, form.columns.email);

    await this.notifications.send([id], { type: 'info', title: 'تم إنشاء حسابك', message: 'تم إنشاء حسابك في النظام. يمكنك تسجيل الدخول باستخدام البريد الإلكتروني وكلمة المرور.', path: '/dashboard', label: 'لوحة التحكم' });
    await this.notifications.sendToHolders('hr.employees.view', { type: 'activity', title: 'موظف جديد', message: `${form.columns.name} – تمت إضافته إلى الموظفين`, path: `/hr/employees/${id}`, label: 'عرض الملف' });
    return this.web.redirect(stay('/hr/employees'), { success: 'تم إنشاء الموظف بنجاح' });
  }

  /** Nobody gives a role, a job title that carries one, or a permission above their own. */
  private async assertMayGive({ columns, permissions }: EmployeeForm) {
    const actor = currentUser();
    const { db } = context();
    const role = await db.roles.findFirstOrThrow({ where: { slug: columns.role, deleted_at: null } });
    const viaTitle = await titleRole(db, (columns.designation_id as bigint | null | undefined) ?? null);
    for (const given of [role, viaTitle]) if (given) this.roles.assertMayAssign(actor, given);
    await this.roles.assertMayGrant(actor, permissions ?? []);
    return role;
  }

  private async freeCode(tx: Tx) {
    for (;;) {
      const code = `EMP${String(randomInt(1, 10_000)).padStart(4, '0')}`;
      if (!(await tx.users.count({ where: { employee_code: code } }))) return code;
    }
  }

  /** The main site is not repeated among the extra ones. */
  private async saveSites(tx: Tx, userId: bigint, { extraSites }: EmployeeForm) {
    if (!extraSites) return;
    const { work_site_id: main } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { work_site_id: true } });
    await tx.user_work_site.deleteMany({ where: { user_id: userId } });
    await tx.user_work_site.createMany({ data: extraSites.filter((site) => site !== main).map((site) => ({ user_id: userId, work_site_id: site })) });
  }

  /** A changed job title wins over the role field; otherwise a chosen job role moves the title. */
  private async saveRole(tx: Tx, userId: bigint, chosen: { id: bigint; slug: string; is_system: boolean }, titleWasChanged: boolean) {
    const actorId = currentUser().id;
    const now = this.roles.now();
    const job = isJobRole(chosen);
    if (job && !titleWasChanged) return syncRoles(tx, userId, [chosen.id], actorId, now);
    const { designation_id: title } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { designation_id: true } });
    const viaTitle = await titleRole(tx, title);
    const keep = viaTitle && (await tx.user_role.count({ where: { user_id: userId, role_id: viaTitle.id } })) ? [viaTitle.id] : [];
    await syncRoles(tx, userId, job ? keep : [...new Set([chosen.id, ...keep])], actorId, now);
    if (job) await tx.users.update({ where: { id: userId }, data: { role: viaTitle?.slug ?? 'employee' } });
  }

  /** Everyone can open the home page, whatever their role lacks. */
  private async ensureDashboard(tx: Tx, userId: bigint) {
    const account = await runInContext({ ...context(), db: tx as ReturnType<typeof context>['db'] }, () => this.users.find(userId));
    if (!account || account.user.can('dashboard.view')) return;
    const { permissions } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { permissions: true } });
    const direct = (Array.isArray(permissions) ? permissions : []).filter((slug) => slug !== '!dashboard.view') as string[];
    await tx.users.update({ where: { id: userId }, data: { permissions: [...new Set([...direct, 'dashboard.view'])] } });
  }

  /** Starts the shift on its day and ends the one running then on the day before. */
  private async saveShift(tx: Tx, userId: bigint, { shift }: EmployeeForm) {
    if (!shift) return;
    const now = this.roles.now();
    const { joining_date: joined } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { joining_date: true } });
    const from = shift.from ?? joined ?? new Date(dayText(now));
    const mine = { user_id: userId };
    if (await tx.employee_shifts.count({ where: { ...mine, shift_id: shift.id, effective_from: from, is_active: true } })) return;
    await tx.employee_shifts.deleteMany({ where: { ...mine, effective_from: from } });
    await tx.employee_shifts.updateMany({
      where: { ...mine, is_active: true, effective_from: { lt: from }, OR: [{ effective_to: null }, { effective_to: { gte: from } }] }, data: { effective_to: new Date(from.getTime() - DAY), updated_at: now },
    });
    await tx.employee_shifts.create({ data: { ...mine, shift_id: shift.id, effective_from: from, is_active: true, created_at: now, updated_at: now } });
  }

  /** Laravel caches what a user may do and how they sign in. */
  private async changed(id: bigint, ...emails: string[]) {
    await accessChanged([id]);
    await profileChanged(id);
    await signInChanged(...emails);
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const employee = await this.employees.findInBranch(id);
    const viewer = currentUser();
    const { db } = this.prisma;
    const seesPay = viewer.seesSalaryOf(employee.id);
    const now = this.payroll.now();
    const [year, month] = [now.getUTCFullYear(), now.getUTCMonth() + 1];
    // The month before: this one is not over, so its attendance would mislead.
    const past = new Date(Date.UTC(year, month - 2, 1));
    const mine = { user_id: employee.id };
    const range = { gte: new Date(Date.UTC(year, month - 1, 1)), lt: new Date(Date.UTC(year, month, 1)) };
    const [department, title, leaves, attendances, salaries, roles, plan, config, lateRows, account, performance] = await Promise.all([
      employee.department_id ? context().db.departments.findFirst({ where: { id: employee.department_id, deleted_at: null }, select: idAndName }) : null,
      employee.designation_id ? context().db.designations.findFirst({ where: { id: employee.designation_id, deleted_at: null }, select: NAMED }) : null,
      db.leaves.findMany({ where: mine, select: { id: true } }), db.attendances.findMany({ where: mine, select: { id: true } }), seesPay ? db.salaries.findMany({ where: mine, select: { id: true } }) : null,
      context().db.$queryRaw<object[]>`select r.id, r.name, r.name_ar, r.slug from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = ${employee.id} order by ur.id`,
      employee.medical_plan_id ? db.medical_insurance_plans.findFirst({ where: { id: employee.medical_plan_id } }) : null,
      this.payroll.configFor(employee),
      db.attendances.findMany({ where: { ...mine, date: range, is_late: true }, orderBy: { date: 'desc' }, take: 12, select: { id: true, date: true, check_in: true, late_minutes: true } }),
      this.users.find(employee.id, true),
      monthPerformance(this.prisma, employee, past.getUTCFullYear(), past.getUTCMonth() + 1, now),
    ]);
    const pay = !seesPay ? null : employee.deleted_at ? NOTHING : await this.payroll.preview(employee, year, month);
    const { late_deduction_value: lateValue, ...lateRules } = this.payroll.lateRules(config);
    const late = lateRows.map((row) => {
      const { late: minutes, effective, amount } = this.payroll.late(config, row.late_minutes);
      return { id: row.id, date: dayText(row.date), check_in: clock(row.check_in), late_minutes: minutes, effective_late_minutes: effective, grace_applied_minutes: minutes - effective, deduction_amount: seesPay ? amount : null };
    });
    const mayCopy = viewer.can('hr.employees.copy_credentials') && employee.portal_password_recoverable !== null;
    const password = mayCopy ? this.web.encrypter.decrypt(employee.portal_password_recoverable!) : null;

    return this.web.page('HR/Employees/Show', {
      employee: {
        ...this.employees.fields(employee, [
          'id', 'name', 'email', 'phone', 'address', 'status', 'role', 'employee_code', 'employment_type', 'joining_date', 'date_of_birth', 'created_at', 'updated_at', 'gender', 'marital_status', 'experience_years', 'profile_picture',
          'pay_type', 'salary', 'social_insured', 'social_insurance_number', 'social_insurable_wage', 'social_insurance_start_date', 'medical_insured', 'medical_card_number', 'medical_insurance_start_date',
        ], seesPay),
        // The screen only counts these three.
        department, designation: title, roles, leaves, attendances, ...(salaries ? { salaries } : {}),
      },
      insurance: async () => {
        const { social_employee, social_employer, medical_employee, medical_employer, employee: own, employer } = await this.payroll.insuranceShares(employee, new Date(range.lt.getTime() - 1));
        return { plan: plan?.name ?? null, shares: seesPay ? { social_employee, social_employer, medical_employee, medical_employer, employee: own, employer } : null };
      },
      documents: () => this.documents(employee.id),
      documentTypes: DOCUMENT_TYPES,
      canManageDocuments: viewer.can('hr.employees.edit'),
      penalties: () => this.penalties(employee),
      canManagePenalties: viewer.can('hr.penalties.manage') && viewer.id !== employee.id,
      performance,
      employee_credentials_view: password?.trim() ? { email: employee.email, password } : null,
      attendanceLateSummary: {
        year, month, ...lateRules, late_deduction_value: seesPay ? lateValue : null, late_movements: late,
        total_late_minutes: sum(late.map((row) => row.late_minutes)), total_effective_late_minutes: sum(late.map((row) => row.effective_late_minutes)), total_late_deduction: pay && pay.deduction_late,
      },
      payrollPreview: pay && { ...pay, year, month },
      canViewSalary: seesPay,
      effective_permissions: () => (account ? this.users.permissionSlugs(account.user) : []),
      canManageAccess: viewer.can('settings.roles.view'),
      canEditAccess: viewer.can('settings.roles.edit'),
    });
  }

  private async documents(userId: bigint) {
    const rows = await this.prisma.db.employee_documents.findMany({ where: { user_id: userId }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }] });
    const people = await context().db.users.findMany({ where: { id: { in: rows.map((d) => d.uploaded_by) }, deleted_at: null }, select: idAndName });
    return rows.map((d) => ({
      id: d.id, document_type: d.document_type, type_label: DOCUMENT_TYPES[d.document_type] ?? DOCUMENT_TYPES.other, name: d.name, original_filename: d.original_filename, formatted_file_size: fileSize(Number(d.file_size)),
      mime_type: d.mime_type, is_image: d.mime_type.startsWith('image/'), is_pdf: d.mime_type === 'application/pdf', notes: d.notes, uploader_name: people.find((p) => p.id === d.uploaded_by)?.name ?? null, created_at: d.created_at,
    }));
  }

  private async penalties(employee: Employee) {
    const viewer = currentUser();
    const { db } = this.prisma;
    const rows = await db.penalties.findMany({ where: { user_id: employee.id }, orderBy: [{ penalty_date: 'desc' }, { id: 'desc' }] });
    const [types, adjustments, people] = await Promise.all([
      db.penalty_types.findMany({ where: { id: { in: rows.map((p) => p.penalty_type_id) } } }),
      db.salary_adjustment_requests.findMany({ where: { id: { in: rows.map((p) => p.salary_adjustment_request_id).filter((a) => a !== null) } } }),
      context().db.users.findMany({ where: { id: { in: rows.map((p) => p.created_by).filter((u) => u !== null) } }, select: idAndName }),
    ]);
    const seesAmount = viewer.seesSalaryOf(employee.id) || employee.manager_id === viewer.id;
    return rows.map((p) => {
      const adjustment = adjustments.find((a) => a.id === p.salary_adjustment_request_id);
      return {
        id: p.id, user: { id: employee.id, name: employee.name, employee_code: employee.employee_code }, type: types.find((t) => t.id === p.penalty_type_id)?.name ?? null, date: dayText(p.penalty_date), reason: p.reason,
        created_by: people.find((u) => u.id === p.created_by)?.name ?? null, deduction: seesAmount && adjustment ? Number(adjustment.amount) : null, deduction_status: adjustment?.status ?? null,
        deduction_month: adjustment ? `${adjustment.month}/${adjustment.year}` : null,
      };
    });
  }

  @Get(':id/edit') @RequirePermission('hr.employees.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const employee = await this.employees.findInBranch(id);
    const { db } = context();
    const [active, held, sites, current] = await Promise.all([
      db.roles.findMany({ where: { is_active: true, deleted_at: null }, select: { id: true, slug: true }, orderBy: { id: 'asc' } }),
      db.user_role.findMany({ where: { user_id: employee.id }, orderBy: { id: 'asc' } }),
      db.user_work_site.findMany({ where: { user_id: employee.id, work_sites: this.prisma.owned() }, select: { work_site_id: true } }),
      db.employee_shifts.findFirst({ where: { user_id: employee.id, is_active: true, shifts: this.prisma.owned() }, orderBy: [{ effective_from: 'desc' }, { id: 'desc' }] }),
    ]);
    const slugs = active.map((r) => r.slug);
    const role = slugs.includes(employee.role) ? employee.role : active.find((r) => held.some((h) => h.role_id === r.id))?.slug ?? slugs[0] ?? 'employee';
    return this.web.page('HR/Employees/Edit', {
      employee: {
        ...this.employees.fields(employee, [
          'id', 'name', 'email', 'phone', 'address', 'status', 'department_id', 'designation_id', 'branch_id', 'manager_id', 'default_cost_center_id', 'work_site_id', 'project_cost_basis', 'employment_type', 'employee_code',
          'pay_type', 'salary', 'payroll_mode', 'payroll_schema_id', 'payroll_custom_json', 'gender', 'marital_status', 'experience_years', 'social_insured', 'social_insurance_number', 'social_insurable_wage', 'social_insurance_start_date',
          'medical_insured', 'medical_card_number', 'medical_plan_id', 'medical_insurance_start_date',
        ], currentUser().seesSalaryOf(employee.id)),
        date_of_birth: employee.date_of_birth && dayText(employee.date_of_birth), role,
        // Laravel sends this one for display (2024/2/1 12:00 ص), then refuses that text when the form is saved unchanged.
        joining_date: employee.joining_date && dayText(employee.joining_date),
        permissions: (Array.isArray(employee.permissions) ? employee.permissions : []).filter((slug) => typeof slug === 'string' && slug !== '' && !slug.startsWith('!')),
        extra_work_site_ids: sites.map((s) => s.work_site_id), shift_id: current?.shift_id ?? null, shift_effective_from: current && dayText(current.effective_from),
      },
      ...this.options(employee),
    });
  }

  @Put(':id') @RequirePermission('hr.employees.edit')
  update(@Res() _res: Response, @Param('id') id: string) {
    return this.save(id);
  }

  @Patch(':id') @RequirePermission('hr.employees.edit')
  patch(@Res() _res: Response, @Param('id') id: string) {
    return this.save(id);
  }

  private async save(id: string) {
    const employee = await this.employees.findInBranch(id);
    const form = await this.form.read(employee);
    const role = await this.assertMayGive(form);
    const actor = currentUser();
    const now = this.roles.now();
    const { columns } = form;
    const title = columns.designation_id === undefined ? employee.designation_id : (columns.designation_id as bigint | null);
    await context().db.$transaction(async (tx) => {
      await tx.users.update({ where: { id: employee.id }, data: { ...columns, updated_at: now } });
      if (title !== employee.designation_id) {
        await countTitle(tx, employee.designation_id, actor.tenantId, now);
        await countTitle(tx, title, actor.tenantId, now);
        await titleChanged(tx, employee.id, employee.designation_id, title, actor.id, now);
      }
      await this.saveSites(tx, employee.id, form);
      await this.saveRole(tx, employee.id, role, title !== employee.designation_id);
      if (form.permissions) await tx.users.update({ where: { id: employee.id }, data: { permissions: form.permissions } });
      await this.saveShift(tx, employee.id, form);
    });
    await this.changed(employee.id, employee.email, columns.email);

    const saved = await context().db.users.findUniqueOrThrow({ where: { id: employee.id }, select: { name: true, role: true, status: true } });
    if (saved.role !== employee.role || saved.status !== employee.status) {
      await this.notifications.important('تحديث حساب موظف', `${saved.name} — دور: ${employee.role} → ${saved.role} | الحالة: ${employee.status} → ${saved.status}`, `/hr/employees/${id}`, 'عرض الموظف');
    }
    return this.web.redirect(stay(`/hr/employees/${id}`), { success: 'تم تحديث الموظف بنجاح' });
  }

  @Delete(':id') @RequirePermission('hr.employees.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const employee = await this.employees.findInBranch(id);
    if (employee.email.trim().toLowerCase() === PROTECTED_EMAIL) return this.web.back({ error: 'لا يمكن حذف حساب المدير الأساسي للنظام (superadmin@admin.com).' });
    const now = this.roles.now();
    await context().db.$transaction(async (tx) => {
      await tx.users.update({ where: { id: employee.id }, data: { deleted_at: now, updated_at: now } });
      await countTitle(tx, employee.designation_id, currentUser().tenantId, now);
    });
    await this.changed(employee.id, employee.email);
    await this.notifications.important('حذف موظف', `تم حذف الحساب: ${employee.name} (${employee.email})`, '/hr/employees', 'قائمة الموظفين');

    // Back to the same page and filters of the list.
    const success = { success: 'تم حذف الموظف بنجاح' };
    const { req, origin } = web();
    const from = req.get('referer');
    const list = from && URL.canParse(from) && new URL(from).origin === origin && new URL(from).pathname === '/hr/employees' ? from : '/hr/employees';
    return this.web.redirect(stay(list), success);
  }

  @Post(':id/terminate') @RequirePermission('hr.employees.edit')
  terminate(@Res() _res: Response, @Param('id') id: string) {
    return this.setWorking(id, false);
  }

  @Post(':id/reactivate') @RequirePermission('hr.employees.edit')
  reactivate(@Res() _res: Response, @Param('id') id: string) {
    return this.setWorking(id, true);
  }

  private async setWorking(id: string, working: boolean) {
    const user = currentUser();
    if (!working && !user.can('hr.employees.delete')) throw new Denied();
    // Laravel forgets the branch check here, though the same person cannot even open the employee's file.
    const employee = await this.employees.findInBranch(id);
    const now = this.roles.now();
    await context().db.users.update({ where: { id: employee.id }, data: { status: working ? 'active' : 'inactive', termination_date: working ? null : new Date(dayText(now)), updated_at: now } });
    await this.changed(employee.id, employee.email);
    return this.web.redirect(stay(`/hr/employees/${id}`), { success: working ? 'تم إعادة تفعيل الموظف بنجاح' : 'تم إنهاء خدمة الموظف بنجاح' });
  }
}
