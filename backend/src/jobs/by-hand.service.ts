import { Injectable } from '@nestjs/common';
import { context } from '../common/context';
import { money } from '../modules/finance/papers.service';
import { HrService } from '../modules/hr/hr.service';
import { LeavesService } from '../modules/hr/leaves.service';
import { PayrollService } from '../modules/hr/payroll.service';

export type Options = Partial<Record<'year' | 'month' | 'user' | 'force' | 'dry-run', string>>;
const whole = (text: string | undefined, otherwise: number, [least, most]: [number, number], name: string) => {
  const value = text === undefined ? otherwise : Number(text);
  if (!Number.isInteger(value) || value < least || value > most) throw new Error(`--${name} must be a whole number between ${least} and ${most}`);
  return value;
};
const say = (line: string) => { process.stdout.write(`${line}\n`); };

/** Work that no clock starts. App\Console\Commands\GenerateMonthlySalariesCommand and InitializeLeaveBalances. */
@Injectable()
export class ByHand {
  constructor(private readonly hr: HrService, private readonly payroll: PayrollService, private readonly leaves: LeavesService) {}

  /** A month's waiting salaries for everyone at work, last month's unless told otherwise. --force works out again those still waiting: Laravel also turns paid ones back to waiting. */
  async salaries(options: Options) {
    const now = this.hr.now();
    const last = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - 1, 1));
    const [year, month] = [whole(options.year, last.getUTCFullYear(), [2000, 2100], 'year'), whole(options.month, last.getUTCMonth() + 1, [1, 12], 'month')];
    const dry = options['dry-run'] !== undefined;
    const people = await context().db.users.findMany({ where: { deleted_at: null, status: { in: ['active', 'on_leave'] }, OR: [{ salary: { gt: 0 } }, { payroll_schema_id: { not: null } }, { payroll_mode: 'custom' }] }, orderBy: { id: 'asc' } });
    const done = { created: 0, updated: 0, skipped: 0 };
    for (const employee of people) {
      try {
        await this.hr.transaction(async (tx) => {
          await tx.$queryRaw`select pg_advisory_xact_lock(hashtext(${`salaries:${employee.tenant_id ?? 0}:${year}-${month}`}))::text`;
          const row = await this.payroll.locked(tx, employee.id, year, month);
          if (row && (options.force === undefined || row.status !== 'pending')) { done.skipped++; return; }
          const data = { ...this.payroll.columns(await this.payroll.calculate(employee, year, month, {}, tx)), processed_by: null, updated_at: now };
          if (dry) say(`[dry-run] ${employee.name} (#${employee.id}): صافي ${money(data.net_salary)} ج.م`);
          else if (row) await tx.salaries.update({ where: { id: row.id }, data });
          else await tx.salaries.create({ data: { ...data, tenant_id: employee.tenant_id, user_id: employee.id, year, month, status: 'pending', notes: 'توليد تلقائي — hr:generate-monthly-salaries', created_at: now } });
          done[row ? 'updated' : 'created']++;
        });
      } catch (error) { done.skipped++; say(`تخطّي ${employee.name} (${employee.id}): ${error instanceof Error ? error.message : String(error)}`); }
    }
    say(`الفترة: ${year}-${String(month).padStart(2, '0')}`);
    say(dry ? `[dry-run] معروض لإنشاء/تحديث: ${done.created + done.updated} | تُخطّى: ${done.skipped}` : `أُنشئ: ${done.created} | حُدّث (--force): ${done.updated} | تُخطّى: ${done.skipped}`);
  }

  /** Opens the balances of a year for one person or for everyone at work, each with the leave types of their own company. Those there already stay as they are. */
  async leaveBalances(options: Options) {
    const year = whole(options.year, this.hr.now().getUTCFullYear(), [2000, 2100], 'year');
    const { db } = context();
    const [people, types] = await Promise.all([
      db.users.findMany({ where: { deleted_at: null, ...(options.user === undefined ? { status: 'active' } : { id: BigInt(whole(options.user, 0, [1, Number.MAX_SAFE_INTEGER], 'user')) }) }, select: { id: true, tenant_id: true }, orderBy: { id: 'asc' } }), db.leave_types.findMany({ where: { is_active: true }, orderBy: { id: 'asc' } }),
    ]);
    if (!people.length) throw new Error('No users found!');
    if (!types.length) throw new Error('No active leave types found!');
    const before = await db.leave_balances.count({ where: { year } });
    for (const person of people) await this.hr.transaction(async (tx) => { for (const type of types) if (type.tenant_id === null || type.tenant_id === person.tenant_id) await this.leaves.balance(tx, { user_id: person.id, leave_type_id: type.id, year }, person.tenant_id); });
    say(`Initialized ${(await db.leave_balances.count({ where: { year } })) - before} leave balances for ${year}`);
  }
}
