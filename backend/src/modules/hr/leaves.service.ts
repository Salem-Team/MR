import { Inject, Injectable } from '@nestjs/common';
import type { leaves as Leave, leave_types as LeaveType } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { dayText, iso8601 } from '../../common/dates';
import { setting } from '../../common/settings';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { awaitsManager, HrService, hrMayAct, managerMayAct, OWN_REQUEST, PENDING, refuse, Tx, WAITS_FOR_MANAGER } from './hr.service';
import { PayrollService } from './payroll.service';
import { NotFound, Refused } from '../../web/web-errors';

const DAY = 86_400_000;
const NO_BALANCE = 'You do not have sufficient leave balance for this request';
const LABELS: Record<string, string> = { pending: 'قيد الانتظار', approved: 'موافق عليه', rejected: 'مرفوض', cancelled: 'ملغي' };
export const daysBetween = (start: Date, end: Date) => Math.round((end.getTime() - start.getTime()) / DAY) + 1;

/** A leave, or one that is only being asked for. */
export type Asked = Pick<Leave, 'user_id' | 'leave_type_id' | 'start_date' | 'end_date' | 'total_days' | 'replaces_leave_id'> & { id?: bigint };

@Injectable()
export class LeavesService {
  constructor(private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly payroll: PayrollService, @Inject(ENV) private readonly env: Env) {}

  isAhead = (leave: Pick<Leave, 'start_date'>) => leave.start_date > this.hr.now();
  mayChange = (leave: Leave) => leave.status === PENDING || (leave.status === 'approved' && this.isAhead(leave));

  async find(id: string | bigint, tx: Tx = context().db): Promise<Leave> {
    const leave = await this.prisma.within(tx).leaves.findFirst({ where: { id: BigInt(id) } });
    if (!leave) throw new NotFound();
    return leave;
  }

  type = async (id: bigint): Promise<LeaveType> => (await this.prisma.db.leave_types.findFirst({ where: { id } })) ?? (() => { throw new NotFound(); })();

  /** The request that asks to change this approved leave, if one is waiting. */
  pendingChange = (leave: Pick<Leave, 'id'>, tx: Tx = context().db) => this.prisma.within(tx).leaves.findFirst({ where: { replaces_leave_id: leave.id, status: PENDING }, orderBy: { id: 'asc' } });

  /** As the leave screens read it. Deleted people too: their leaves are still shown. */
  async rows(leaves: Leave[]) {
    const user = currentUser();
    const [owner, approver, types, changes] = await Promise.all([
      this.hr.owners(leaves.map((l) => l.user_id), true), this.hr.people(leaves.map((l) => l.approved_by), true),
      this.prisma.db.leave_types.findMany({ where: { id: { in: leaves.map((l) => l.leave_type_id) } } }),
      this.prisma.db.leaves.findMany({ where: { replaces_leave_id: { in: leaves.map((l) => l.id) }, status: PENDING }, select: { id: true, replaces_leave_id: true }, orderBy: { id: 'asc' } }),
    ]);
    const time = (at: Date | null) => at && iso8601(this.env.timezone, at);
    return leaves.map((leave) => {
      const who = owner(leave.user_id);
      const type = types.find((t) => t.id === leave.leave_type_id);
      const by = approver(leave.approved_by);
      return {
        id: leave.id, user_id: leave.user_id, leave_type_id: leave.leave_type_id, start_date: dayText(leave.start_date), end_date: dayText(leave.end_date), total_days: leave.total_days, reason: leave.reason, attachment: leave.attachment,
        status: leave.status, status_label: LABELS[leave.status] ?? leave.status, is_paid: leave.is_paid, rejected_reason: leave.rejection_reason, rejection_reason: leave.rejection_reason, admin_notes: leave.admin_notes,
        awaits_manager: awaitsManager(leave, who), can_manager_approve: managerMayAct(leave, who), can_hr_approve: user.can('hr.leaves.approve') && hrMayAct(leave, who), replaces_leave_id: leave.replaces_leave_id,
        pending_change_id: changes.find((c) => c.replaces_leave_id === leave.id)?.id ?? null, approved_at: time(leave.approved_at), created_at: time(leave.created_at),
        user: who && { id: who.id, name: who.name, email: who.email, phone: who.phone, employee_code: who.employee_code, profile_picture: who.profile_picture },
        leaveType: type ? { id: type.id, name: type.name, name_ar: type.name_ar, color: type.color } : null, approver: by && { id: by.id, name: by.name },
      };
    });
  }

  // ---- The rules of a request ----

  private overlaps = (tx: Tx, leave: Asked) => this.prisma.within(tx).leaves.count({ where: {
    user_id: leave.user_id, status: 'approved', start_date: { lte: new Date(Math.max(+leave.start_date, +leave.end_date)) }, end_date: { gte: new Date(Math.min(+leave.start_date, +leave.end_date)) }, id: { notIn: [leave.id, leave.replaces_leave_id].filter((id) => id !== undefined && id !== null) },
  } });

  async dateProblems(leave: Asked, tx: Tx = context().db): Promise<string[]> {
    const past = Math.trunc(Number(await setting('hr.leave_past_days')));
    return [
      leave.start_date > leave.end_date ? 'Start date must be before or equal to end date' : null,
      leave.start_date.getTime() < this.hr.now().getTime() - past * DAY ? `Cannot request leave for dates more than ${past} days in the past` : null,
      (await this.overlaps(tx, leave)) ? 'Leave dates overlap with existing approved leave' : null,
    ].filter((problem) => problem !== null);
  }

  typeProblems = (type: LeaveType, days: number): string[] => [
    type.is_active ? null : 'This leave type is not currently active', type.max_days_per_year && days > type.max_days_per_year ? `Maximum ${type.max_days_per_year} days allowed per year for this leave type` : null,
  ].filter((problem) => problem !== null);

  /** The first request of a new employee, or of a new year, opens the year's balance. */
  async balance(tx: Tx, { user_id, leave_type_id, year }: { user_id: bigint; leave_type_id: bigint; year: number }, tenantId = currentUser().tenantId) {
    const where = { user_id, leave_type_id, year };
    const found = await tx.leave_balances.findFirst({ where });
    if (found) return found;
    const { max_days_per_year: days } = await tx.leave_types.findUniqueOrThrow({ where: { id: leave_type_id } });
    const now = this.hr.now();
    await tx.leave_balances.createMany({ data: [{ ...where, tenant_id: tenantId, total_allocated: days, used: 0, remaining: days, carried_forward: 0, created_at: now, updated_at: now }], skipDuplicates: true });
    return tx.leave_balances.findFirstOrThrow({ where });
  }

  /** What is left of a year is added to the next one. As in Laravel, asking twice adds it twice. */
  async carryForward(tx: Tx, userId: bigint, year: number): Promise<number> {
    await this.hr.hold(tx, 'users', userId);
    const rows = await tx.leave_balances.findMany({ where: { user_id: userId, year, remaining: { gt: 0 }, leave_types: { is_carry_forward: true } }, include: { leave_types: true }, orderBy: { id: 'asc' } });
    for (const { leave_type_id, remaining: left, leave_types: type } of rows) {
      const next = await this.balance(tx, { user_id: userId, leave_type_id, year: year + 1 });
      await tx.leave_balances.update({ where: { id: next.id }, data: { carried_forward: left, total_allocated: type.max_days_per_year + left, remaining: { increment: left }, updated_at: this.hr.now() } });
    }
    return rows.length;
  }

  async hasBalance(leave: Asked, tx: Tx = context().db): Promise<boolean> {
    if (!leave.total_days) return false;
    const { remaining } = await this.balance(tx, { ...leave, year: leave.start_date.getUTCFullYear() });
    const original = leave.replaces_leave_id === null ? null : await this.prisma.within(tx).leaves.findFirst({ where: { id: leave.replaces_leave_id } });
    // The original's days come back when the change is approved.
    const back = original?.status === 'approved' && original.leave_type_id === leave.leave_type_id && original.start_date.getUTCFullYear() === leave.start_date.getUTCFullYear() ? original.total_days : 0;
    return remaining + back >= leave.total_days;
  }

  /** Everything wrong with a change, by the rules of a new request. */
  async changeProblems(leave: Asked, type: LeaveType, tx: Tx = context().db): Promise<string[]> {
    return [...(await this.dateProblems(leave, tx)), ...this.typeProblems(type, leave.total_days), ...((await this.hasBalance(leave, tx)) ? [] : [NO_BALANCE])];
  }
  static readonly NO_BALANCE = NO_BALANCE;

  // ---- Answers ----

  private move = (tx: Tx, leave: Asked, days: number) => tx.leave_balances.updateMany({
    where: { user_id: leave.user_id, leave_type_id: leave.leave_type_id, year: leave.start_date.getUTCFullYear() }, data: { used: { increment: days }, remaining: { decrement: days }, updated_at: this.hr.now() },
  });
  giveBack = (tx: Tx, leave: Leave) => this.move(tx, leave, -leave.total_days);
  dropChange = (tx: Tx, leave: Leave) => this.prisma.within(tx).leaves.updateMany({ where: { replaces_leave_id: leave.id, status: PENDING }, data: { status: 'cancelled', updated_at: this.hr.now() } });

  async cancel(tx: Tx, leave: Leave) {
    await tx.leaves.update({ where: { id: leave.id }, data: { status: 'cancelled', updated_at: this.hr.now() } });
    if (leave.status === 'approved') await this.giveBack(tx, leave);
    await this.dropChange(tx, leave);
  }

  /** The leave, held for this transaction and still waiting for HR. */
  async held(tx: Tx, id: bigint, notWaiting: string): Promise<Leave> {
    await this.hr.hold(tx, 'leaves', id);
    const leave = await this.find(id, tx);
    if (leave.status !== PENDING) refuse(notWaiting);
    if (awaitsManager(leave, await this.hr.owner(leave.user_id))) refuse(WAITS_FOR_MANAGER);
    return leave;
  }

  async approve(id: bigint, notes: string | null): Promise<Leave> {
    if (currentUser().isBarredFrom((await this.find(id)).user_id)) throw new Refused(OWN_REQUEST);
    return this.hr.transaction(async (tx) => {
      const leave = await this.held(tx, id, 'Only pending leaves can be approved');
      let original: Leave | null = null;
      if (leave.replaces_leave_id !== null) {
        await this.hr.hold(tx, 'leaves', leave.replaces_leave_id);
        original = await this.prisma.within(tx).leaves.findFirst({ where: { id: leave.replaces_leave_id } });
        if (original?.status !== 'approved') return refuse('الإجازة الأصلية لم تعد معتمدة');
        if (!this.isAhead(original)) refuse('الإجازة الأصلية بدأت بالفعل ولا يمكن اعتماد تعديلها');
      }
      // Two leaves of one person approved at the same moment would both find the days free.
      await this.hr.hold(tx, 'users', leave.user_id);
      if (await this.overlaps(tx, leave)) refuse('المواعيد تتداخل مع إجازة معتمدة أخرى');
      if (!(await this.hasBalance(leave, tx))) refuse('Insufficient leave balance');
      const now = this.hr.now();
      const saved = await tx.leaves.update({ where: { id }, data: { status: 'approved', approved_by: currentUser().id, approved_at: now, admin_notes: notes, updated_at: now } });
      if (original) await this.cancel(tx, original);
      await this.move(tx, leave, leave.total_days);
      await this.countInPayroll(tx, saved);
      return saved;
    });
  }

  /** Missed days inside the leave become leave days, and the waiting salaries of its months are worked out again. */
  private async countInPayroll(tx: Tx, { user_id: userId, start_date: start, end_date: end }: Leave) {
    await this.prisma.within(tx).attendances.updateMany({ where: { user_id: userId, date: { gte: start, lte: end }, status: 'absent', check_in: null }, data: { status: 'on_leave', updated_at: this.hr.now() } });
    for (let month = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth(), 1)); month <= end; month = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 1))) {
      await this.payroll.refresh(tx, await this.payroll.locked(tx, userId, month.getUTCFullYear(), month.getUTCMonth() + 1));
    }
  }
}
