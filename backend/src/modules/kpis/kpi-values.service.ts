import { Injectable } from '@nestjs/common';
import { kpi_periods, kpis, Prisma } from '@prisma/client';
import { context } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round, truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { all, any, Sql } from '../clients/client-scope';
import { Projects } from '../work/projects.service';

const { sql, join, raw } = Prisma;
/** Both ends as days, or neither. */
export type Span = [from: string, to: string] | null;
export type Kpi = Pick<kpis, 'id' | 'department_id' | 'calculation_type' | 'calculation_rule' | 'target_value'>;
type Rule = Record<string, unknown>;
export const STATUSES = ['on_track', 'at_risk', 'off_track'] as const;
/** Without a period these are counted over this month. */
const MONTHLY = ['hr_attendance_rate', 'hr_employee_performance_avg', 'finance_invoice_total', 'finance_expense_total', 'finance_net_profit', 'project_avg_progress', 'project_completion_rate', 'project_delayed_count'];

export const ruleOf = ({ calculation_rule: rule }: Pick<kpis, 'calculation_rule'>) => (rule !== null && typeof rule === 'object' ? rule : {}) as Rule;
const words = (value: unknown) => (value !== null && typeof value === 'object' ? Object.values(value).map(String) : []);
const idIn = (rule: Rule) => (truthy(rule.project_id) ? BigInt(Math.trunc(float(rule.project_id))) : null);
export const statusOf = (percent: number) => (percent >= 100 ? 'on_track' : percent >= 80 ? 'at_risk' : 'off_track');
/** How much of the target is reached, to two places. For what should be low, less is more, up to 300%. */
export function reached(kpi: Kpi, value: number, target = kpi.target_value.toNumber()) {
  if (target <= 0) return 0;
  return round(ruleOf(kpi).performance_direction === 'lower_is_better' ? Math.min(300, (target / Math.max(value, 0.0001)) * 100) : (value / target) * 100);
}

/** What an indicator is worth now or in a period: App\Services\Kpi\KpiCalculationService. */
@Injectable()
export class KpiValues {
  constructor(private readonly prisma: TenantPrisma, private readonly projects: Projects) {}

  thisMonth(): [string, string] {
    const now = this.projects.now();
    return [`${dayText(now).slice(0, 8)}01`, dayText(new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 0)))];
  }
  /** The value shown for an indicator. A span is the one chosen on the list; `typed` keeps to what was written down for one period. */
  async current(kpi: Kpi, span: Span = null, period: kpi_periods | null = null): Promise<number> {
    if (kpi.calculation_type === 'dynamic') {
      const during: Span = period ? [dayText(period.start_date), dayText(period.end_date)] : span;
      return this.calculate(kpi, during ?? (MONTHLY.includes(ruleOf(kpi).type as string) ? this.thisMonth() : null));
    }
    const last = await this.latest({ kpi_id: kpi.id, ...(period && { kpi_period_id: period.id }), ...(span && { measured_at: { gte: new Date(span[0]), lte: new Date(span[1]) } }) });
    return last ?? 0;
  }
  private latest = async (where: Prisma.kpi_measurementsWhereInput) => (await this.prisma.db.kpi_measurements.findFirst({ where, orderBy: [{ measured_at: 'desc' }, { id: 'desc' }], select: { measured_value: true } }))?.measured_value.toNumber();

  /** A period shows what was measured in it, and is calculated only while nothing was. */
  async ofPeriod(kpi: Kpi, period: kpi_periods) {
    const value = (await this.latest({ kpi_period_id: period.id })) ?? (kpi.calculation_type === 'dynamic' ? await this.calculate(kpi, [dayText(period.start_date), dayText(period.end_date)]) : 0);
    const percent = reached(kpi, value, period.target_value.toNumber());
    return { value, percent, status: statusOf(percent) };
  }

  private async number(select: Sql, from: Sql, where: Sql): Promise<number> {
    const [row] = await context().db.$queryRaw<{ value: unknown }[]>`select ${select} as value from ${from} where ${where}`;
    return round(float(row?.value));
  }
  private table = (name: string, where: Sql[]) => [raw(name), all(this.projects.own(name), ...where)] as const;
  private share = (part: Sql) => sql`100.0 * count(*) filter (where ${part}) / nullif(count(*), 0)`;
  /** Only the people of the indicator's department, where it has one. */
  private inDepartment = ({ department_id: id }: Kpi, column: string) => (id === null ? [] : [sql`exists (select 1 from users u where u.id = ${raw(column)} and u.deleted_at is null and ${this.projects.own('u')} and u.department_id = ${id})`]);

  private async calculate(kpi: Kpi, span: Span): Promise<number> {
    const rule = ruleOf(kpi);
    const project = idIn(rule);
    const [from, to] = span ?? ['', ''];
    const onProject = (column: string) => (project === null ? [] : [sql`${raw(column)} = ${project}`]);
    const during = (column: string) => sql`${raw(column)} between ${from}::date and ${to}::date`;

    switch (rule.type) {
      case 'task_completion_percentage': case 'task_count': {
        const statuses = words(rule.status_filter);
        const tasks = this.table('tasks', [
          sql`tasks.deleted_at is null`, ...(span ? [sql`coalesce(tasks.start_date::date, tasks.created_at::date) <= ${to}::date`, sql`coalesce(tasks.due_date::date, tasks.completed_at::date, ${to}::date) >= ${from}::date`] : []),
          ...this.inDepartment(kpi, 'tasks.assigned_to'), ...onProject('tasks.project_id'), ...(statuses.length ? [sql`tasks.status in (${join(statuses)})`] : []),
        ]);
        return this.number(rule.type === 'task_count' ? sql`count(*)` : this.share(sql`tasks.status = 'completed'`), ...tasks);
      }
      case 'hr_attendance_rate': {
        const here = truthy(rule.count_incomplete_as_present ?? true) ? ['present', 'incomplete'] : ['present'];
        return span ? this.number(this.share(sql`attendances.status in (${join(here)})`), ...this.table('attendances', [sql`attendances.deleted_at is null`, during('attendances.date'), sql`attendances.status in (${join([...here, 'absent'])})`, ...this.inDepartment(kpi, 'attendances.user_id')])) : 0;
      }
      case 'hr_employee_performance_avg': {
        const month = (day: string) => Number(day.slice(0, 7).replace('-', ''));
        return span ? this.number(sql`avg(${raw(rule.metric === 'attendance_percentage' ? 'attendance_percentage' : 'performance_score')})`, ...this.table('employee_performance', [sql`year * 100 + month between ${month(from)} and ${month(to)}`, ...this.inDepartment(kpi, 'employee_performance.user_id')])) : 0;
      }
      case 'finance_invoice_total': return span ? this.invoiced(rule, during, onProject) : 0;
      case 'finance_expense_total': return span ? this.spent(kpi, rule, during, onProject) : 0;
      case 'finance_net_profit': return span ? round((await this.invoiced(rule, during, onProject)) - (await this.spent(kpi, rule, during, onProject))) : 0;
      case 'project_avg_progress': case 'project_completion_rate': {
        const open = span ? [any(during('projects.start_date'), during('projects.end_date'), sql`projects.start_date <= ${from}::date and (projects.end_date is null or projects.end_date >= ${to}::date)`)] : [];
        return this.number(rule.type === 'project_avg_progress' ? sql`avg(projects.progress)` : this.share(sql`projects.status = 'completed'`), ...this.table('projects', [sql`projects.deleted_at is null and projects.status <> 'cancelled'`, ...open, ...onProject('projects.id')]));
      }
      case 'project_delayed_count': return this.number(sql`count(*)`, ...this.table('projects', [
        sql`projects.deleted_at is null and projects.status not in ('completed', 'cancelled')`, sql`projects.end_date::date < ${span ? to : this.projects.today()}::date`, ...(span ? [sql`projects.end_date::date >= ${from}::date`] : []), ...onProject('projects.id'),
      ]));
      default: return 0;
    }
  }
  private invoiced(rule: Rule, during: (column: string) => Sql, onProject: (column: string) => Sql[]) {
    const statuses = words(rule.invoice_statuses);
    return this.number(sql`sum(total * exchange_rate)`, ...this.table('invoices', [sql`invoices.deleted_at is null and invoices.status not in ('draft', 'cancelled')`, during('invoices.invoice_date'), ...(statuses.length ? [sql`invoices.status in (${join(statuses)})`] : []), ...onProject('invoices.project_id')]));
  }
  private spent(kpi: Kpi, rule: Rule, during: (column: string) => Sql, onProject: (column: string) => Sql[]) {
    const statuses = rule.expense_statuses === undefined || rule.expense_statuses === null ? ['approved', 'paid'] : words(rule.expense_statuses);
    return this.number(sql`sum(amount * exchange_rate)`, ...this.table('expenses', [
      sql`expenses.deleted_at is null`, during('expenses.expense_date'), statuses.length ? sql`expenses.status in (${join(statuses)})` : sql`false`, ...(kpi.department_id === null ? [] : [sql`expenses.department_id = ${kpi.department_id}`]), ...onProject('expenses.project_id'),
    ]));
  }
}
