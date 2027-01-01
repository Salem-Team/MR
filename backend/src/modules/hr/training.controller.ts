import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { budgets as Budget, Prisma, training_courses as Course, training_nominations as Nomination } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { amount, date, eachOf, every, integer, list, nullable, oneOf, parseDay, required, say, sometimes, string, text, validForm } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { float, round } from '../../common/numbers';
import { pageOf, paginate, perPageOf } from '../../common/paginate';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientRecords, Work } from '../clients/records.service';
import { STATUSES } from '../finance/expenses.controller';
import { LedgerService, Rejected } from '../finance/ledger.service';
import { FinanceLists } from '../finance/lists';
import { budgetSpan } from '../finance/money-reports';
import { fromOn, UNKNOWN } from '../finance/paper-form';
import { SPENT } from '../finance/paper-postings.service';
import { PapersService } from '../finance/papers.service';
import { HrService, PENDING, refuse, REJECTED, Tx } from './hr.service';

const HOME = '/hr/training';
const MANAGE = 'hr.training.manage';
const DECIDED = 'تم البت في الترشيح';

/** Courses, and the employees their managers nominate. Approving one asks the accounts to pay, within the training budget. */
@Controller('hr/training')
@Screen('signed-in')
@RequirePermission(MANAGE)
export class TrainingController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly hr: HrService, private readonly notifications: NotificationsService,
    private readonly records: ClientRecords, private readonly ledger: LedgerService, private readonly papers: PapersService, private readonly lists: FinanceLists,
  ) {}

  /** Whoever has a team may nominate from it without any permission. */
  private async mustView() {
    const user = currentUser();
    if (!user.can('hr.training.view') && !user.can(MANAGE) && !(await context().db.users.count({ where: { manager_id: user.id, deleted_at: null } }))) throw new Refused();
  }
  private row = ({ cost_per_person: cost, ...course }: Course) => ({ ...course, starts_on: dayText(course.starts_on), ends_on: course.ends_on && dayText(course.ends_on), ...(!currentUser().isMoneyBlind && { cost_per_person: float(cost) }) });
  private can = () => ({ manage: currentUser().can(MANAGE), see_cost: !currentUser().isMoneyBlind });

  @Get() @RequirePermission(OWN_RULE)
  async index(@Res() _res: Response) {
    await this.mustView();
    const { req } = web();
    const perPage = perPageOf(req);
    const can = this.can();
    const where = can.manage ? {} : { status: 'open' };
    const { training_courses: courses, training_nominations: nominations } = this.prisma.db;
    const [total, rows] = await Promise.all([courses.count({ where }), courses.findMany({ where, orderBy: [{ starts_on: 'desc' }, { id: 'desc' }], skip: (pageOf(req) - 1) * perPage, take: perPage })]);
    const counts = await nominations.groupBy({ by: ['training_course_id', 'status'], where: { training_course_id: { in: rows.map((row) => row.id) } }, _count: true });
    const count = (id: bigint, status: string) => counts.find((one) => one.training_course_id === id && one.status === status)?._count ?? 0;
    return this.web.page('HR/Training/Index', {
      courses: paginate(req, rows.map((row) => ({ ...this.row(row), pending_count: count(row.id, PENDING), approved_count: count(row.id, 'approved') })), total, perPage), budgets: can.manage && can.see_cost ? await this.budgets() : [], can,
    });
  }

  private async budgets() {
    const rows = await this.prisma.db.budgets.findMany({ where: { type: 'training', year: { gte: this.hr.today().getUTCFullYear() }, status: 'approved' }, orderBy: [{ year: 'asc' }, { quarter: 'asc' }, { id: 'asc' }] });
    const answer = [];
    for (const row of rows) answer.push({ id: row.id, label: `${row.quarter ? `الربع ${row.quarter}` : 'السنة'} ${row.year}`, amount: float(row.amount), remaining: await this.remaining(context().db, row) });
    return answer;
  }

  /** The budget without what was spent and what approved nominations will cost once the accounts approve them. */
  private async remaining(tx: Tx, budget: Budget) {
    const { tenantId } = currentUser();
    const { start, end } = budgetSpan(budget);
    const [held] = await tx.$queryRaw<{ sum: Prisma.Decimal | null }[]>`
      select sum(e.amount * e.exchange_rate) as sum from expenses e where e.deleted_at is null and (${tenantId}::bigint is null or e.tenant_id = ${tenantId}::bigint) and e.status in ('draft', 'pending')
        and e.id in (select n.expense_id from training_nominations n where n.expense_id is not null) and e.expense_date::date between ${start}::date and ${end}::date`;
    return round(float(budget.amount) - (await this.lists.money(await this.lists.books(null)).budgetActual(budget)) - float(held!.sum));
  }

  private async find(id: string): Promise<Course> {
    const course = await this.prisma.db.training_courses.findFirst({ where: { id: BigInt(id) } });
    if (!course) throw new NotFound();
    return course;
  }
  /** A manager's own team, or everyone for whoever runs the training. */
  private targets = (except: bigint[] = []) => {
    const user = currentUser();
    return context().db.users.findMany({ where: { tenant_id: user.tenantId, deleted_at: null, status: 'active', role: { not: 'client' }, id: { notIn: except }, ...(user.can(MANAGE) ? {} : { manager_id: user.id }) }, orderBy: [{ name: 'asc' }, { id: 'asc' }], select: { id: true, name: true, employee_code: true } });
  };

  @Get(':id') @RequirePermission(OWN_RULE)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const course = await this.find(id);
    await this.mustView();
    const user = currentUser();
    const can = this.can();
    if (!can.manage && course.status !== 'open') throw new NotFound(NOT_FOUND_MESSAGE);
    const { training_nominations: nominations, expenses, departments } = this.prisma.db;
    const everyone = await nominations.findMany({ where: { training_course_id: course.id }, orderBy: { id: 'desc' } });
    const people = await context().db.users.findMany({ where: { id: { in: everyone.flatMap((row) => [row.user_id, ...(row.nominated_by === null ? [] : [row.nominated_by])]) }, ...this.hr.company() }, select: { id: true, name: true, email: true, phone: true, employee_code: true, manager_id: true, department_id: true } });
    const person = (one: bigint | null) => people.find((row) => row.id === one);
    const rows = everyone.filter((row) => can.manage || row.user_id === user.id || row.nominated_by === user.id || person(row.user_id)?.manager_id === user.id);
    const [bills, units] = await Promise.all([
      expenses.findMany({ where: { id: { in: rows.flatMap((row) => row.expense_id ?? []) } }, select: { id: true, status: true } }), departments.findMany({ where: { id: { in: people.flatMap((row) => row.department_id ?? []) } }, select: { id: true, name: true } }),
    ]);
    return this.web.page('HR/Training/Show', {
      course: this.row(course), nominations: rows.map((row) => {
        const employee = person(row.user_id);
        const bill = bills.find((one) => one.id === row.expense_id);
        return {
          id: row.id, employee: employee?.name ?? null, employee_code: employee?.employee_code ?? null, email: employee?.email ?? null, phone: employee?.phone ?? null, department: units.find((unit) => unit.id === employee?.department_id)?.name ?? null, nominated_by: person(row.nominated_by)?.name ?? null, status: row.status,
          rejection_reason: row.rejection_reason, expense_status: bill ? STATUSES[bill.status] ?? UNKNOWN : null, can_decide: can.manage && !user.isBarredFrom(row.user_id), can_withdraw: row.status === PENDING && row.nominated_by === user.id,
        };
      }),
      employees: course.status === 'open' ? await this.targets(everyone.filter((row) => [PENDING, 'approved'].includes(row.status)).map((row) => row.user_id)) : [], can,
    });
  }

  private async form() {
    const body = await validForm((sent) => ({
      title: required(string(255)), provider: nullable(string(255)), description: nullable(string(5000)), starts_on: required(date), ends_on: nullable(date, fromOn(sent, 'ends_on', 'starts_on')), cost_per_person: required(amount(0, 9_999_999)), status: required(oneOf('open', 'closed')),
    }));
    return {
      title: text(body.title), ...(body.provider !== undefined && { provider: text(body.provider) || null }), ...(body.description !== undefined && { description: text(body.description) || null }), starts_on: parseDay(body.starts_on)!,
      ...(body.ends_on !== undefined && { ends_on: parseDay(body.ends_on) }), cost_per_person: text(body.cost_per_person), status: text(body.status), updated_at: this.hr.now(),
    };
  }

  private tell = (to: bigint[], title: string, message: string, course: Course | null) =>
    this.notifications.send(to, { type: 'info', title, message, path: course && `${HOME}/${course.id}`, label: course && 'عرض', literal: true });

  @Post()
  async store(@Res() _res: Response) {
    const data = await this.form();
    const course = await this.prisma.db.training_courses.create({ data: { ...data, created_at: data.updated_at } });
    if (course.status === 'open') {
      const { users } = context().db;
      const managers = (await users.findMany({ where: { manager_id: { not: null }, deleted_at: null }, distinct: ['manager_id'], select: { manager_id: true } })).map((row) => row.manager_id!);
      await this.tell((await users.findMany({ where: { tenant_id: currentUser().tenantId, deleted_at: null, status: 'active', id: { in: managers } }, select: { id: true } })).map((row) => row.id), 'دورة تدريبية جديدة', `رشّح من فريقك لدورة «${course.title}»`, course);
    }
    return this.web.back({ success: 'تم إضافة الدورة' });
  }

  @Put(':id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const course = await this.find(id);
    await this.prisma.db.training_courses.update({ where: { id: course.id }, data: await this.form() });
    return this.web.back({ success: 'تم تحديث الدورة' });
  }

  @Delete(':id')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const course = await this.find(id);
    if (await this.prisma.db.training_nominations.count({ where: { training_course_id: course.id, status: 'approved' } })) return this.web.back({ error: 'على الدورة ترشيحات معتمدة. ألغِها أولاً أو أغلق الدورة' });
    const now = this.hr.now();
    await this.prisma.db.training_courses.update({ where: { id: course.id }, data: { deleted_at: now, updated_at: now } });
    return this.web.redirect(HOME, { success: 'تم حذف الدورة' });
  }

  @Post(':id/nominations') @RequirePermission(OWN_RULE)
  async nominate(@Res() _res: Response, @Param('id') id: string) {
    const course = await this.find(id);
    await this.mustView();
    if (course.status !== 'open') return this.web.back({ error: 'الدورة مغلقة' });
    const team = oneOf(...(await this.targets()).map((one) => String(one.id)));
    const body = await validForm((sent) => ({ user_ids: required(list), ...eachOf(sent, 'user_ids', { '': () => sometimes(every(integer, say('يمكنك ترشيح فريقك فقط', team))) }) }), { user_ids: 'اختر موظفاً واحداً على الأقل' });
    const user = currentUser();
    const now = this.hr.now();
    await this.hr.transaction(async (tx) => {
      await this.hr.hold(tx, 'training_courses', course.id);
      const { training_nominations: nominations } = this.prisma.within(tx);
      for (const person of new Set(Object.values(body.user_ids as object).map((one) => BigInt(text(one))))) {
        const before = await nominations.findFirst({ where: { training_course_id: course.id, user_id: person } });
        // Only one that was rejected may be sent again.
        if (before && before.status !== 'rejected') continue;
        const data = { nominated_by: user.id, status: PENDING, decided_by: null, decided_at: null, rejection_reason: null, updated_at: now };
        await (before ? tx.training_nominations.update({ where: { id: before.id }, data }) : nominations.create({ data: { ...data, training_course_id: course.id, user_id: person, created_at: now } }));
      }
    });
    if (!user.can(MANAGE)) await this.notifications.sendToHolders(MANAGE, { type: 'info', title: 'ترشيح لدورة تدريبية', message: `${(await this.hr.people([user.id]))(user.id)?.name} رشّح من فريقه لدورة «${course.title}»`, path: `${HOME}/${course.id}`, label: 'عرض', literal: true });
    return this.web.back({ success: 'تم إرسال الترشيح' });
  }

  private async findNomination(id: string): Promise<Nomination> {
    const row = await this.prisma.db.training_nominations.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound();
    return row;
  }

  @Delete('nominations/:id') @RequirePermission(OWN_RULE)
  async withdraw(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.findNomination(id);
    // Taken back only while nobody has answered it.
    if (row.nominated_by !== currentUser().id || !(await context().db.training_nominations.deleteMany({ where: { id: row.id, status: PENDING } })).count) throw new Refused();
    return this.web.back({ success: 'تم سحب الترشيح' });
  }

  @Post('nominations/bulk-approve')
  approveMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.training_nominations.findFirst({ where: { id } }), (row) => this.decide(row, this.approve, 'تم اعتماد الترشيح'));
  }

  @Post('nominations/bulk-reject')
  rejectMany(@Res() _res: Response) {
    return this.hr.answerEach((id) => this.prisma.db.training_nominations.findFirst({ where: { id } }), (row) => this.refuse(row), REJECTED);
  }

  @Post('nominations/:id/approve')
  async approveOne(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.findNomination(id);
    return this.hr.told(() => this.decide(row, this.approve, 'تم اعتماد الترشيح'));
  }

  @Post('nominations/:id/reject')
  async rejectOne(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.findNomination(id);
    return this.hr.told(() => this.refuse(row));
  }
  private async refuse(row: Nomination) {
    const { rejection_reason: reason } = await validForm({ rejection_reason: required(string(500)) });
    return this.decide(row, (work, held) => this.reject(work, held, text(reason)), 'تم رفض الترشيح');
  }

  private async decide(row: Nomination, answer: (work: Work, row: Nomination) => Promise<Partial<Nomination>>, done: string) {
    const user = currentUser();
    if (user.isBarredFrom(row.user_id)) throw new Refused('لا يمكنك البت في ترشيحك');
    await this.records.transaction(async (work) => {
      await this.hr.hold(work.tx, 'training_nominations', row.id);
      const held = await work.tx.training_nominations.findUnique({ where: { id: row.id } });
      if (!held) throw new NotFound();
      const now = this.hr.now();
      await work.tx.training_nominations.update({ where: { id: row.id }, data: { ...(await answer(work, held)), decided_by: user.id, decided_at: now, updated_at: now } });
    });
    const [course, person] = [await this.prisma.db.training_courses.findFirst({ where: { id: row.training_course_id } }), await this.hr.people([row.user_id, row.nominated_by], true)];
    for (const id of new Set([row.user_id, row.nominated_by])) {
      if (id !== null && id !== user.id && person(id)) await this.tell([id], done, `دورة «${course?.title ?? ''}» - ${person(row.user_id)?.name ?? ''}`, id === row.nominated_by ? course : null);
    }
    return done;
  }

  private approve = async (work: Work, row: Nomination) => {
    const { tx } = work;
    const { tenantId } = currentUser();
    const { training_courses: courses, budgets } = this.prisma.within(tx);
    const course = await courses.findFirst({ where: { id: row.training_course_id } });
    if (row.status !== PENDING || !course) return refuse(DECIDED);
    if (float(course.cost_per_person) <= 0) return { status: 'approved', rejection_reason: null, expense_id: null };
    const day = course.starts_on;
    // Holding the budgets keeps two approvals at one time from spending the same money.
    await tx.$queryRaw`select id from budgets where type = 'training' and year = ${day.getUTCFullYear()} and (${tenantId}::bigint is null or tenant_id = ${tenantId}::bigint) order by id for update`;
    const plans = await budgets.findMany({ where: { type: 'training', status: 'approved', year: day.getUTCFullYear(), OR: [{ quarter: null }, { quarter: Math.floor(day.getUTCMonth() / 3) + 1 }] }, orderBy: { id: 'asc' } });
    if (!plans.length) refuse('لا توجد موازنة تدريب معتمدة من الحسابات لتاريخ الدورة');
    for (const plan of plans) if (float(course.cost_per_person) > (await this.remaining(tx, plan))) refuse(`تكلفة الترشيح أكبر من المتبقي في موازنة التدريب ${plan.quarter ? `للربع ${plan.quarter}` : 'السنوية'}`);
    const person = await tx.users.findUnique({ where: { id: row.user_id }, select: { name: true, default_cost_center_id: true, department_id: true } });
    let account;
    try { account = await this.ledger.accountOrCreate(work, tenantId, 'expenses', '5900', 'مصروف التدريب'); } catch (error) {
      if (error instanceof Rejected) refuse(error.message);
      throw error;
    }
    const { id } = await this.papers.saveExpense(work, null, {
      category: 'تدريب', description: `دورة «${course.title}» - ${person?.name ?? ''}`, amount: course.cost_per_person, status: PENDING, expense_date: day, fiscal_period_id: (await this.ledger.periodOf(tx, day))?.id ?? null, account_id: account.id,
      cost_center_id: person?.default_cost_center_id ?? null, department_id: person?.department_id ?? null,
    });
    return { status: 'approved', rejection_reason: null, expense_id: id };
  };

  /** Rejects one that waits, or cancels an approved one until the accounts approve its expense. */
  private async reject(work: Work, row: Nomination, reason: string) {
    if (row.status === 'rejected') refuse(DECIDED);
    if (row.expense_id !== null) {
      await this.hr.hold(work.tx, 'expenses', row.expense_id);
      const expense = await this.prisma.within(work.tx).expenses.findFirst({ where: { id: row.expense_id } });
      if (expense && SPENT.includes(expense.status)) refuse('الحسابات اعتمدت مصروف هذا الترشيح، فلا يُلغى إلا بعد إلغاء المصروف');
      if (expense) await this.papers.removeExpense(work, expense);
    }
    return { status: 'rejected', rejection_reason: reason, expense_id: null };
  }
}
