import { randomInt } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { Controller, Get, Logger, Post, Res } from '@nestjs/common';
import { hash } from 'bcrypt';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { Exports } from '../../common/exports.service';
import { amount, between, Check, dayBefore, every, integer, nullable, oneOf, parseDay, required, Rule, string, text, validForm, wrongFields } from '../../common/fields';
import { Cell, dayIn, words, wrong } from '../../common/imports.service';
import { readSheets } from '../../common/sheets';
import { file, kinds, maxKilobytes, Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { EmployeesService } from '../hr/employees.service';
import { PayrollService } from '../hr/payroll.service';
import { designationListChanged } from '../roles/access-cache';
import { countTitle, followRoles, titleChanged, titleCreated, titleRole } from '../roles/job-titles';
import { RolesService } from '../roles/roles.service';
import { EMPLOYEES_HELP } from './help';

type Row = Record<string, string | null>;
/** The columns of the file, by their headers. */
const COLUMNS: Record<string, string> = {
  first_name: 'الاسم الأول *', last_name: 'اسم العائلة *', email: 'البريد الإلكتروني *', phone: 'الهاتف *', employee_code: 'كود الموظف', department: 'القسم', designation: 'المسمى الوظيفي', joining_date: 'تاريخ التعيين (Y-m-d)',
  gender: 'النوع (male/female) *', date_of_birth: 'تاريخ الميلاد (Y-m-d) *', address: 'العنوان', basic_salary: 'الراتب الأساسي', password: 'كلمة المرور', status: 'الحالة (active/inactive/on_leave/terminated)',
  marital_status: 'الحالة الاجتماعية (single/married/divorced/widowed) *', experience_years: 'سنوات الخبرة *',
};
const MOST = 500;
const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
const pick = (from: string) => from[randomInt(from.length)]!;
/** Twelve letters and digits, with both in it. */
const newPassword = () => { const made = [pick(LETTERS), pick('0123456789'), ...Array.from({ length: 10 }, () => pick(`${LETTERS}0123456789`))]; for (let i = made.length - 1; i; i--) { const j = randomInt(i + 1); [made[i], made[j]] = [made[j]!, made[i]!]; } return made.join(''); };
/** 2026-12-31, from any way the file writes it. Anything else is left for the check to refuse. */
function dayText(value: string | null): string | null {
  const [, day, month, year] = /^(\d{1,2})[-/](\d{1,2})[-/](\d{1,4})$/.exec(value ?? '') ?? [];
  const [, y, m, d] = /^(\d{1,4})-(\d{1,2})-(\d{1,2})$/.exec(value ?? '') ?? [];
  const iso = year ? [year.padStart(4, '0'), month!.padStart(2, '0'), day!.padStart(2, '0')].join('-') : y ? [y.padStart(4, '0'), m!.padStart(2, '0'), d!.padStart(2, '0')].join('-') : null;
  return iso ? (parseDay(iso) ? iso : value) : value && words(dayIn(value));
}
const email: Check = (value, label) => (isEmail(value, { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`);
const day: Check = (value, label) => (/^\d{4}-\d{2}-\d{2}$/.test(text(value)) && parseDay(value) ? null : `صيغة ${label} غير صحيحة.`);

/** New employees read from an Excel or CSV file: App\Imports\EmployeesImport. It only adds; an account that is there is never written over. */
@Controller('hr/employees/import')
@Screen('signed-in')
@RequirePermission('hr.employees.view')
export class EmployeesImportController {
  private readonly failures = new Logger('EmployeesImport');
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly prisma: TenantPrisma, private readonly roles: RolesService, private readonly employees: EmployeesService, private readonly payroll: PayrollService) {}

  @Get('template')
  template(@Res() _res: Response) {
    return this.exports.template('employees_import_template', [['نموذج استيراد الموظفين', Object.values(COLUMNS)]], 'تعليمات استيراد الموظفين', EMPLOYEES_HELP, { phones: [3] });
  }

  @Post() @RequirePermission('hr.employees.view', 'hr.employees.create')
  async import(@Res() _res: Response) {
    const { file: sent } = await validForm({ file: required(every(file, kinds('xlsx', 'xls', 'csv'), maxKilobytes(10_240))) });
    const role = await context().db.roles.findFirst({ where: { slug: 'employee', deleted_at: null }, orderBy: { id: 'asc' } });
    if (role) this.roles.assertMayAssign(currentUser(), role);
    let rows: Cell[][] = [];
    try { rows = readSheets(await readFile((sent as Upload).path), (sent as Upload).extension.toLowerCase()).values().next().value ?? []; } catch { wrong('الملف غير صالح أو تالف'); }

    const { added, errors } = await this.read(rows, role?.id ?? null);
    const { tenantId } = currentUser();
    await designationListChanged(tenantId);
    await web().cache.forget(`hr_departments_list_t${tenantId ?? 0}`, 'hr_departments_list');
    const message = `تم استيراد ${added} موظف`;
    return this.web.back(errors.length ? { error: `${message}. لم يتم استيراد ${errors.length}: ${errors.slice(0, 5).join(' | ')}` } : { success: `${message} بنجاح` });
  }

  private async read([head = [], ...rows]: Cell[][], roleId: bigint | null) {
    const keys = head.map((cell) => { const title = words(cell).trim(); return Object.keys(COLUMNS).find((key) => COLUMNS[key] === title) ?? title; });
    if (!['first_name', 'last_name', 'email'].every((key) => keys.includes(key))) return { added: 0, errors: ['أعمدة الملف غير مطابقة، استخدم النموذج المتاح للتحميل'] };
    if (rows.length > MOST) return { added: 0, errors: [`الحد الأقصى ${MOST} موظف في الملف الواحد`] };
    const rules = this.rules();
    const errors: string[] = [];
    let added = 0;
    for (const [i, cells] of rows.entries()) {
      const row: Row = Object.fromEntries(keys.map((key, x) => [key, words(cells[x]).trim() || null]));
      if (Object.values(row).every((value) => value === null || value === '0')) continue;
      for (const field of ['joining_date', 'date_of_birth']) row[field] = dayText(row[field] ?? null);
      const line = `صف ${i + 2}: `;
      const wrongs = Object.values(await wrongFields(row, rules, {}, (field) => COLUMNS[field]!)).flat();
      if (wrongs.length) { errors.push(line + wrongs.join('، ')); continue; }
      // Across companies and deleted accounts, as the database's own rule is.
      if (await context().db.users.count({ where: { OR: [{ email: row.email!.toLowerCase() }, ...(row.employee_code ? [{ employee_code: row.employee_code }] : [])] } })) { errors.push(`${line}البريد أو كود الموظف مسجل بالفعل`); continue; }
      try { await this.add(row, roleId); added++; } catch (error) {
        this.failures.error(error instanceof Error ? error.stack : String(error));
        errors.push(`${line}تعذر الحفظ`);
      }
    }
    return { added, errors };
  }
  private rules = (): Record<string, Rule> => ({
    phone: required(string(20)), date_of_birth: required(every(day, (value, label) => (dayBefore(this.payroll.now())(value, label) ? `يجب أن يكون ${label} قبل التاريخ المرجعي.` : null))), experience_years: required(every(integer, between(0, 60))), marital_status: required(oneOf('single', 'married', 'divorced', 'widowed')), gender: required(oneOf('male', 'female')),
    first_name: required(string(255)), last_name: required(string(255)), email: required(every(email, string(255))), employee_code: nullable(string(50)), department: nullable(string(255)), designation: nullable(string(255)),
    joining_date: nullable(day), basic_salary: nullable(amount()), password: nullable(string(undefined, 8)), status: nullable(oneOf('active', 'inactive', 'on_leave', 'terminated')),
  });

  private async add(row: Row, roleId: bigint | null) {
    const actor = currentUser();
    const now = this.roles.now();
    const password = row.password ?? newPassword();
    // PHP only knows the hash under its own prefix; the two are the same algorithm.
    const secret = { password: (await hash(password, 12)).replace(/^\$2b\$/, '$2y$'), portal_password_recoverable: this.web.encrypter.encrypt(password) };
    const email = row.email!.toLowerCase();
    const id = await context().db.$transaction(async (tx) => {
      const own = this.prisma.within(tx);
      const named = { name: row.designation!, is_active: true, created_at: now, updated_at: now };
      let title = row.designation ? await own.designations.findFirst({ where: { name: row.designation }, orderBy: { id: 'asc' } }) : null;
      if (row.designation && !title) await titleCreated(tx, this.roles, (title = await own.designations.create({ data: named })), now);
      const viaTitle = await titleRole(tx, title?.id ?? null);
      if (viaTitle) this.roles.assertMayAssign(actor, viaTitle);
      const department = row.department ? await own.departments.findFirst({ where: { name: row.department }, orderBy: { id: 'asc' }, select: { id: true } })
        ?? await own.departments.create({ data: { name: row.department, code: `DEP-${Array.from({ length: 6 }, () => pick('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789')).join('')}`, is_active: true, created_at: now, updated_at: now }, select: { id: true } }) : null;
      const user = await tx.users.create({ data: {
        first_name: row.first_name, last_name: row.last_name, name: `${row.first_name} ${row.last_name}`, email, phone: row.phone, department_id: department?.id ?? null, designation_id: title?.id ?? null, branch_id: actor.branchScope, tenant_id: actor.tenantId,
        joining_date: parseDay(row.joining_date), date_of_birth: parseDay(row.date_of_birth), gender: row.gender, marital_status: row.marital_status, experience_years: Number(row.experience_years), address: row.address ?? null,
        salary: (actor.editsSalaries && row.basic_salary) || 0, status: row.status ?? 'active', role: 'employee', ...secret, employee_code: await this.employees.freeCode(tx), created_at: now, updated_at: now,
      }, select: { id: true } });
      await countTitle(tx, title?.id ?? null, actor.tenantId, now);
      if (title) await titleChanged(tx, user.id, null, title.id, actor.id, now);
      if (roleId !== null && !(await tx.user_role.count({ where: { user_id: user.id, role_id: roleId } }))) {
        await tx.user_role.create({ data: { user_id: user.id, role_id: roleId, assigned_at: now, assigned_by: actor.id, created_at: now, updated_at: now } });
        await followRoles(tx, user.id, [roleId], [], now);
      }
      await this.employees.ensureDashboard(tx, user.id);
      return user.id;
    });
    await this.employees.changed(id, email);
  }
}
