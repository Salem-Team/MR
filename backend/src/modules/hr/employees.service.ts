import { Injectable } from '@nestjs/common';
import type { users as Employee } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText, systemDateTime } from '../../common/dates';
import { NotFound, Refused } from '../../web/web-errors';

const PRIVATE = ['salary', 'payroll_custom_json', 'social_insurable_wage'] as const;
const money = (value: { toFixed(digits: number): string } | null) => value && value.toFixed(2);
const day = (value: Date | null) => value && dayText(value);
export const timeText = (value: Date | null) => value && value.toISOString().slice(11, 19);
/** 08:30 ص */
export const clock = (value: Date | null) => value && systemDateTime(value).split(' ').slice(1).join(' ');

@Injectable()
export class EmployeesService {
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
}
