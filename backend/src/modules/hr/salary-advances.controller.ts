import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import type { Prisma, salary_advance_requests as Advance } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { amount, between, date, every, integer, nullable, oneOf, parseDay, plainForm, required, string, text, validForm } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { LedgerService } from '../finance/ledger.service';
import { asked, askedId } from '../inventory/lookups';
import { attachment, Attachments } from './attachments.service';
import { HrService, inRange, Person, refusalIn, refuse } from './hr.service';
import { PayrollService } from './payroll.service';
import { LOCKED, SalaryBooksService } from './salary-books.service';
import { bankRule, method } from './salary-money';

const HOME = '/hr/salary-advance-requests';
const FOLDER = 'salary-advance-attachments';
const APPROVE = 'hr.salary_advance.approve';
const WAITS_HR = 'pending_hr_review';
const WAITS_ADMIN = 'pending_admin_review';
const LATE = 'لا يمكن اعتماد الطلب في هذه المرحلة';
type Level = 'hr' | 'admin';

/** Laravel keeps no company on these rows, so the person's own is asked. */
@Controller('hr/salary-advance-requests')
@Screen('signed-in')
@RequirePermission('hr.salary_advance.view')
export class SalaryAdvancesController {
  constructor(private readonly web: WebService, private readonly hr: HrService, private readonly payroll: PayrollService, private readonly books: SalaryBooksService, private readonly records: ClientRecords, private readonly ledger: LedgerService, private readonly attachments: Attachments) {}

  private approves = () => currentUser().can(APPROVE);
  private seesAll = () => this.approves() || currentUser().can('hr.salary_advance.view_all');
  private own = (): Prisma.salary_advance_requestsWhereInput => ({ deleted_at: null, users_salary_advance_requests_user_idTousers: this.hr.company() });
  private row = ({ deleted_at: _, tenant_id: __, ...row }: Advance, person: (id: bigint | null) => Person | null) => {
    const named = (id: bigint | null) => { const found = person(id); return found && { id: found.id, name: found.name }; };
    return { ...row, amount: row.amount.toFixed(2), monthly_deduction: row.monthly_deduction && row.monthly_deduction.toFixed(2), remaining_balance: row.remaining_balance.toFixed(2), user: person(row.user_id), hr_reviewer: named(row.hr_reviewed_by), admin_reviewer: named(row.admin_reviewed_by) };
  };
  private people = (rows: Advance[]) => this.hr.people(rows.flatMap((row) => [row.user_id, row.hr_reviewed_by, row.admin_reviewed_by]));

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const all = this.seesAll();
    const mine: Prisma.salary_advance_requestsWhereInput = { ...this.own(), ...(all ? {} : { user_id: currentUser().id }) };
    const money = (name: string) => { const value = asked(name); return value !== '' && Number.isFinite(Number(value)) ? Number(value) : null; };
    const [person, from, to] = [askedId('user_id'), money('amount_from'), money('amount_to')];
    const like = { contains: asked('search'), mode: 'insensitive' as const };
    const where: Prisma.salary_advance_requestsWhereInput = {
      ...mine, ...(asked('status') ? { status: asked('status') } : {}), ...(all && person !== null ? { user_id: person } : {}), ...(from !== null || to !== null ? { amount: { ...(from === null ? {} : { gte: from }), ...(to === null ? {} : { lte: to }) } } : {}),
      ...(asked('search') ? { OR: [{ reason: like }, { users_salary_advance_requests_user_idTousers: { name: like, deleted_at: null } }] } : {}),
    };
    const { salary_advance_requests: requests } = context().db;
    const perPage = perPageOf(req);
    const [total, rows, groups, employees] = await Promise.all([
      requests.count({ where }), requests.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage }), requests.groupBy({ by: ['status'], where: mine, _count: true, _sum: { amount: true } }),
      all ? context().db.users.findMany({ where: { ...this.hr.company(), deleted_at: null, status: { in: ['active', 'on_leave'] } }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true } }) : [],
    ]);
    const people = await this.people(rows);
    const stat = (...statuses: string[]) => {
      const found = groups.filter((g) => !statuses.length || statuses.includes(g.status));
      return { count: sum(found.map((g) => g._count)), amount: sum(found.map((g) => g._sum.amount)) };
    };
    // One status alone is a sum the database made, which Laravel sends as text.
    const one = (status: string) => { const found = stat(status); return { ...found, amount: found.count ? found.amount.toFixed(2) : 0 }; };
    return this.web.page('HR/SalaryAdvanceRequests/Index', {
      requests: paginate(req, rows.map((row) => this.row(row, people)), total, perPage), stats: { total: stat(), pending: stat(WAITS_HR, WAITS_ADMIN), approved: one('approved'), disbursed: one('disbursed'), rejected: one('rejected') },
      filters: filtersOf(req, ['status', 'user_id', 'amount_from', 'amount_to', 'search']), canApprove: this.approves(), canViewAll: all, employees,
    });
  }

  @Get('create')
  create(@Res() _res: Response) { return this.web.page('HR/SalaryAdvanceRequests/Create', {}); }

  private async find(id: bigint, db: Pick<ReturnType<typeof context>['db'], 'salary_advance_requests'> = context().db): Promise<Advance> {
    const row = await db.salary_advance_requests.findFirst({ where: { ...this.own(), id } });
    if (!row) throw new NotFound();
    return row;
  }

  private async form() {
    const body = await validForm(async (sent) => {
      const installments = text(sent.repayment_type) === 'installments';
      const [needed, days] = [(is: boolean) => (is ? required : nullable), every(date, (value, label) => (parseDay(value)! > this.hr.today() ? null : `يجب أن يكون ${label} بعد التاريخ المرجعي.`))];
      return {
        amount: required(amount(1, 50_000)), reason: required(string(1000)), payment_method: method, bank_account_id: await bankRule(this.ledger, text(sent.payment_method)), repayment_type: required(oneOf('single', 'installments')),
        installment_months: needed(installments)(every(integer, between(1, 12))), expected_repayment_date: needed(text(sent.repayment_type) === 'single')(days), attachment: attachment(2048, 'pdf', 'jpg', 'jpeg', 'png'),
      };
    }, { installment_months: 'installment months مطلوب في هذه الحالة.', expected_repayment_date: 'expected repayment date مطلوب في هذه الحالة.' });
    const months = Number(text(body.installment_months)) || null;
    return { file: body.attachment, values: {
      amount: text(body.amount), reason: text(body.reason), repayment_type: text(body.repayment_type), ...(body.payment_method !== undefined && { payment_method: text(body.payment_method) || null }), ...(body.bank_account_id !== undefined && { bank_account_id: idOf(body.bank_account_id) }),
      ...(body.installment_months !== undefined && { installment_months: months }), ...(body.expected_repayment_date !== undefined && { expected_repayment_date: parseDay(body.expected_repayment_date) }),
      ...(body.repayment_type === 'installments' && months ? { monthly_deduction: round(Number(body.amount) / months) } : {}), updated_at: this.hr.now(),
    } };
  }

  @Post()
  async store(@Res() _res: Response) {
    const { file, values } = await this.form();
    await this.attachments.with(file, FOLDER, (path) => context().db.salary_advance_requests.create({ data: { ...values, attachment: path ?? null, user_id: currentUser().id, tenant_id: currentUser().tenantId, created_at: values.updated_at } }));
    return this.web.redirect(HOME, { success: 'تم إرسال طلب السلفة لمراجعة الموارد البشرية' });
  }

  /** The caller's own, while nobody has answered it. */
  private async open(id: string): Promise<Advance> {
    const row = await this.find(BigInt(id));
    if (row.user_id !== currentUser().id || row.status !== WAITS_HR) throw new Refused();
    return row;
  }

  @Get(':id/edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const { user: _, hr_reviewer: __, admin_reviewer: ___, ...request } = this.row(await this.open(id), () => null);
    return this.web.page('HR/SalaryAdvanceRequests/Edit', { request });
  }

  @Put(':id')
  update(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }
  @Patch(':id')
  patch(@Res() _res: Response, @Param('id') id: string) { return this.save(id); }

  private async save(id: string) {
    const row = await this.open(id);
    const { file, values } = await this.form();
    await this.attachments.with(file, FOLDER, async (path) => {
      const { count } = await context().db.salary_advance_requests.updateMany({ where: { id: row.id, status: WAITS_HR }, data: { ...values, ...(path && { attachment: path }) } });
      if (!count) throw new Refused();
    }, row.attachment);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'Salary advance request updated successfully.' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.open(id);
    const booked = await context().db.journal_entries.count({ where: { reference_id: row.id, reference_type: { in: ['salary_advance_request', 'salary_advance_repayment'] }, status: 'posted' } });
    if (booked) return this.web.redirect(HOME, { error: 'لا يمكن حذف الطلب لأنه مرتبط بقيد يومية مرحّل. حفاظاً على سلامة الدفاتر يرجى عدم الحذف.' });
    const { count } = await context().db.salary_advance_requests.updateMany({ where: { id: row.id, status: WAITS_HR }, data: { deleted_at: this.hr.now(), updated_at: this.hr.now() } });
    if (!count) throw new Refused();
    await this.attachments.remove(row.attachment);
    return this.web.redirect(HOME, { success: 'تم حذف طلب السلفة' });
  }

  private async waiting(where: Prisma.salary_advance_requestsWhereInput, orderBy: Prisma.salary_advance_requestsOrderByWithRelationInput) {
    const rows = await context().db.salary_advance_requests.findMany({ where: { ...this.own(), ...where }, orderBy: [orderBy, { id: 'asc' }] });
    const people = await this.people(rows);
    return this.web.json(rows.map((row) => this.row(row, people)));
  }
  @Get('pending/hr-review') @RequirePermission(APPROVE)
  waitingForHr(@Res() _res: Response) { return this.waiting({ status: WAITS_HR }, { created_at: 'asc' }); }
  @Get('pending/admin-review') @RequirePermission(APPROVE)
  waitingForAdmin(@Res() _res: Response) { return this.waiting({ status: WAITS_ADMIN }, { created_at: 'asc' }); }
  @Get('disbursed/tracking') @RequirePermission(APPROVE)
  owed(@Res() _res: Response) { return this.waiting({ status: 'disbursed', remaining_balance: { gt: 0 } }, { disbursement_date: 'asc' }); }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    const mine = row.user_id === currentUser().id;
    if (!this.seesAll() && !mine) throw new Refused();
    return this.web.page('HR/SalaryAdvanceRequests/Show', {
      request: this.row(row, await this.people([row])), canApprove: this.approves(), schedule: await this.books.schedule(context().db, row), canPostpone: this.approves() && !mine && ['approved', 'disbursed'].includes(row.status),
    });
  }

  /** Does the work, then opens the request, with the reason if it was refused. */
  private async openAfter(id: string, success: string, work: () => Promise<void>) {
    try { await work(); } catch (error) {
      const refusal = refusalIn(error);
      if (refusal === null) throw error;
      web().session.flashErrors({ error: [refusal] });
      return this.web.redirect(`${HOME}/${id}`);
    }
    return this.web.redirect(`${HOME}/${id}`, { success });
  }
  private notMine(row: Advance, message = 'لا يمكنك اعتماد سلفتك') { if (row.user_id === currentUser().id) throw new Refused(message); }
  private async held(work: Pick<Work, 'tx'>, id: bigint) { await this.hr.hold(work.tx, 'salary_advance_requests', id); return this.find(id, work.tx); }

  private async answer(row: Advance, level: Level, action: 'approved' | 'rejected') {
    const waiting = level === 'hr' ? WAITS_HR : WAITS_ADMIN;
    const late = action === 'approved' ? LATE : 'لا يمكن رفض الطلب في هذه المرحلة';
    if (action === 'approved') this.notMine(row);
    if (row.status !== waiting) refuse(late);
    const noted = level === 'admin' ? 'admin_notes' : action === 'approved' ? 'notes' : 'hr_notes';
    const body = await validForm({ ...(action === 'rejected' ? { rejection_reason: nullable(string(1000)) } : {}), [noted]: nullable(string(1000)) });
    const [now, by, notes, reason] = [this.hr.now(), currentUser().id, text(body[noted]) || null, action === 'rejected' ? text(body.rejection_reason) : null];
    await this.records.transaction(async ({ tx }) => {
      const { count } = await tx.salary_advance_requests.updateMany({ where: { id: row.id, status: waiting }, data: {
        status: action === 'rejected' ? action : level === 'hr' ? WAITS_ADMIN : 'approved', ...(level === 'hr' ? { hr_reviewed_by: by, hr_reviewed_at: now, hr_notes: notes } : { admin_reviewed_by: by, admin_reviewed_at: now, admin_notes: notes }),
        ...(reason === null ? {} : { rejection_reason: reason }), ...(level === 'admin' && action === 'approved' ? { remaining_balance: row.amount } : {}), updated_at: now,
      } });
      if (!count) refuse(late);
      await tx.request_approvals.create({ data: { approvable_type: 'App\\Models\\SalaryAdvanceRequest', approvable_id: row.id, approval_level: level, action, approved_by: by, notes, rejection_reason: reason, approved_at: now, created_at: now, updated_at: now } });
    });
  }
  private answered = (id: string, level: Level, action: 'approved' | 'rejected', success: string) => this.openAfter(id, success, async () => this.answer(await this.find(BigInt(id)), level, action));

  @Post('bulk-approve') @RequirePermission('hr.salary_advance.view', APPROVE)
  approveMany(@Res() _res: Response) {
    return this.hr.approveEach((id) => context().db.salary_advance_requests.findFirst({ where: { ...this.own(), id } }), (row) => this.answer(row, row.status === WAITS_HR ? 'hr' : 'admin', 'approved'));
  }

  @Post(':id/approve-hr') @RequirePermission(APPROVE)
  approveHr(@Res() _res: Response, @Param('id') id: string) { return this.answered(id, 'hr', 'approved', 'تم اعتماد الموارد البشرية وأُرسل الطلب للإدارة'); }
  @Post(':id/reject-hr') @RequirePermission(APPROVE)
  rejectHr(@Res() _res: Response, @Param('id') id: string) { return this.answered(id, 'hr', 'rejected', 'تم رفض الطلب من الموارد البشرية'); }
  @Post(':id/approve-admin') @RequirePermission(APPROVE)
  approveAdmin(@Res() _res: Response, @Param('id') id: string) { return this.answered(id, 'admin', 'approved', 'تم اعتماد الإدارة والطلب جاهز للصرف'); }
  @Post(':id/reject-admin') @RequirePermission(APPROVE)
  rejectAdmin(@Res() _res: Response, @Param('id') id: string) { return this.answered(id, 'admin', 'rejected', 'تم رفض الطلب من الإدارة'); }

  /** Hands the money over and books it, both or neither. */
  @Post(':id/disburse') @RequirePermission(APPROVE)
  disburse(@Res() _res: Response, @Param('id') id: string) {
    return this.openAfter(id, 'تم صرف السلفة', async () => {
      const row = await this.find(BigInt(id));
      this.notMine(row);
      const NOT_APPROVED = 'لا يُصرف إلا الطلب المعتمد';
      if (row.status !== 'approved') refuse(NOT_APPROVED);
      const bank = idOf((await validForm({ bank_account_id: await bankRule(this.ledger) })).bank_account_id);
      const name = (await this.hr.people([row.user_id]))(row.user_id)?.name ?? 'موظف';
      await this.records.transaction(async (work) => {
        if ((await this.held(work, row.id)).status !== 'approved') refuse(NOT_APPROVED);
        const paid = await work.tx.salary_advance_requests.update({ where: { id: row.id }, data: { status: 'disbursed', disbursement_date: this.hr.today(), ...(bank === null ? {} : { bank_account_id: bank }), updated_at: this.hr.now() } });
        await this.books.disbursed(work, paid, name);
      });
    });
  }

  /** Takes back part of it by hand, off what is owed and into the books, both or neither. */
  @Post(':id/repayment') @RequirePermission(APPROVE)
  async repay(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(BigInt(id));
    const name = (await this.hr.people([row.user_id]))(row.user_id)?.name ?? 'موظف';
    const saved = await this.records.transaction(async (work) => {
      const advance = await this.held(work, row.id);
      if (advance.status !== 'disbursed') return null;
      const value = round(Number(text((await validForm({ amount: required(amount(0.01, Number(advance.remaining_balance))) })).amount)));
      const left = round(Number(advance.remaining_balance) - value);
      const kept = await work.tx.salary_advance_requests.update({ where: { id: row.id }, data: { remaining_balance: left, status: left <= 0 ? 'repaid' : 'disbursed', updated_at: this.hr.now() } });
      await this.books.returned(work, kept, value, name);
      return kept;
    });
    return saved ? this.web.json({ message: 'Repayment processed successfully.', remaining_balance: saved.remaining_balance.toFixed(2), status: saved.status }) : this.web.json({ error: 'Only disbursed requests can have repayments processed.' }, 400);
  }

  /** Leaves a month's instalment out, so that repaying takes a month longer, or puts it back. */
  @Post(':id/postpone') @RequirePermission(APPROVE)
  postpone(@Res() _res: Response, @Param('id') id: string) { return this.move(BigInt(id), true); }
  @Delete(':id/postpone') @RequirePermission(APPROVE)
  putBack(@Res() _res: Response, @Param('id') id: string) { return this.move(BigInt(id), false); }

  private async move(id: bigint, postpone: boolean) {
    this.notMine(await this.find(id), 'لا يمكنك ترحيل أقساط سلفتك');
    const body = await plainForm({ month: required(inRange(1, 12)), year: required(inRange(2020, 2100)) });
    const [month, year] = [Number(text(body.month)), Number(text(body.year))];
    return this.hr.told(() => this.hr.transaction(async (tx) => {
      const advance = await this.held({ tx }, id);
      if (!['approved', 'disbursed'].includes(advance.status)) refuse('لا توجد أقساط قابلة للترحيل');
      const salary = await this.payroll.locked(tx, advance.user_id, year, month);
      if (salary && LOCKED.includes(salary.status)) refuse('راتب هذا الشهر معتمد بالفعل');
      const row = (await this.books.schedule(tx, advance)).find((r) => r.month === month && r.year === year);
      if (row?.status !== (postpone ? 'due' : 'postponed')) refuse(postpone ? 'هذا الشهر ليس عليه قسط مستحق' : 'هذا الشهر غير مرحّل');
      const now = this.hr.now();
      if (postpone) await tx.salary_advance_postponements.create({ data: { salary_advance_request_id: id, month, year, created_by: currentUser().id, created_at: now, updated_at: now } });
      else await tx.salary_advance_postponements.deleteMany({ where: { salary_advance_request_id: id, month, year } });
      await this.payroll.refresh(tx, salary, `${postpone ? 'ترحيل' : 'إلغاء ترحيل'} قسط السلفة رقم ${id}`);
      return postpone ? `تم ترحيل قسط ${month}/${year}` : `تم إلغاء ترحيل ${month}/${year}`;
    }));
  }
}
