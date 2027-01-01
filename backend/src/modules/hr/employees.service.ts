import { randomInt } from 'node:crypto';
import { Injectable } from '@nestjs/common';
import type { users as Employee } from '@prisma/client';
import { UsersService } from '../../auth/users.service';
import { context, currentUser, runInContext } from '../../common/context';
import { dayText, systemDateTime } from '../../common/dates';
import { NotFound, Refused } from '../../web/web-errors';
import { accessChanged, profileChanged, signInChanged } from '../roles/access-cache';
import type { Tx } from '../roles/roles.service';

const PRIVATE = ['salary', 'payroll_custom_json', 'social_insurable_wage'] as const;
const money = (value: { toFixed(digits: number): string } | null) => value && value.toFixed(2);
const day = (value: Date | null) => value && dayText(value);
export const timeText = (value: Date | null) => value && value.toISOString().slice(11, 19);
/** 08:30 ص */
export const clock = (value: Date | null) => value && systemDateTime(value).split(' ').slice(1).join(' ');

@Injectable()
export class EmployeesService {
  constructor(private readonly users: UsersService) {}

  /** Anyone in the company but clients and partners. A deleted employee's file still opens, as links in old notifications need. */
  async find(id: string): Promise<Employee> {
    const { tenantId } = currentUser();
    const employee = await context().db.users.findFirst({ where: { id: BigInt(id), role: { notIn: ['client', 'partner'] }, ...(tenantId === null ? {} : { tenant_id: tenantId }) } });
    if (!employee) throw new NotFound();
    return employee;
  }

  /** A branch manager opens only the people of that branch. */
  async findInBranch(id: string): Promise<Employee> {
    const employee = await this.find(id);
    const scope = currentUser().branchScope;
    if (scope !== null && employee.branch_id !== scope) throw new Refused('لا يمكنك الوصول إلى موظف خارج فرعك.');
    return employee;
  }

  /** The columns a screen asks for, written as Laravel writes them. Pay is left out unless the viewer may see it. */
  fields<K extends keyof Employee>(employee: Employee, names: K[], withPay: boolean) {
    const text: Partial<Record<keyof Employee, unknown>> = {
      salary: money(employee.salary), social_insurable_wage: money(employee.social_insurable_wage),
      social_insurance_start_date: day(employee.social_insurance_start_date), medical_insurance_start_date: day(employee.medical_insurance_start_date),
    };
    return Object.fromEntries(names.filter((name) => withPay || !(PRIVATE as readonly string[]).includes(name)).map((name) => [name, name in text ? text[name] : employee[name]]));
  }

  async freeCode(tx: Tx) {
    for (;;) {
      const code = `EMP${String(randomInt(1, 10_000)).padStart(4, '0')}`;
      if (!(await tx.users.count({ where: { employee_code: code } }))) return code;
    }
  }

  /** Everyone can open the home page, whatever their role lacks. */
  async ensureDashboard(tx: Tx, userId: bigint) {
    const account = await runInContext({ ...context(), db: tx as ReturnType<typeof context>['db'] }, () => this.users.find(userId));
    if (!account || account.user.can('dashboard.view')) return;
    const { permissions } = await tx.users.findUniqueOrThrow({ where: { id: userId }, select: { permissions: true } });
    const direct = (Array.isArray(permissions) ? permissions : []).filter((slug) => slug !== '!dashboard.view') as string[];
    await tx.users.update({ where: { id: userId }, data: { permissions: [...new Set([...direct, 'dashboard.view'])] } });
  }

  /** Laravel caches what a user may do and how they sign in. */
  async changed(id: bigint, ...emails: string[]) {
    await accessChanged([id]);
    await profileChanged(id);
    await signInChanged(...emails);
  }
}
