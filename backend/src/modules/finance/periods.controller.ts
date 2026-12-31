import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { fiscal_periods, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { after, between, Check, date, every, flag, formBody, integer, nullable, parseDay, required, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, flagged } from '../inventory/lookups';
import { LedgerService } from './ledger.service';
import { FinanceLists } from './lists';
import { YearClose } from './year-close.service';

const { sql, raw } = Prisma;
const [DASHBOARD, VIEW, CLOSE, REOPEN] = ['finance.dashboard.view', 'finance.fiscal_periods.view', 'finance.fiscal_periods.close', 'finance.fiscal_periods.post_closed'];
const HOME = '/finance/fiscal-periods';
const wrong = (message: string, field = 'error'): never => { throw new ValidationError({ [field]: [message] }); };

@Controller('finance')
@Screen('signed-in')
export class PeriodsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly ledger: LedgerService, private readonly year: YearClose) {}
  private get scope() { return this.lists.scope; }

  private count = async (table: string, where: Sql = sql`true`) => Number((await context().db.$queryRaw<{ n: bigint }[]>`select count(*) as n from ${raw(table)} t where ${this.scope.rows(table, 't')} and ${where}`)[0]!.n);

  @Get('fiscal-periods') @RequirePermission(DASHBOARD, VIEW)
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const [year, status] = [asked('year'), asked('status')];
    const { rows, total } = await this.lists.page<fiscal_periods>('fiscal_periods', all(this.scope.rows('fiscal_periods', 't'), !year || year === '0' ? sql`true` : sql`t.fiscal_year = ${/^\d{1,9}$/.test(year) ? Number(year) : -1}`, status ? sql`t.status = ${status}` : sql`true`),
      this.lists.sorted(['period_name', 'fiscal_year', 'period_number', 'start_date', 'end_date', 'status'], sql`t.fiscal_year desc, t.period_number desc, t.id`), perPage);
    const closer = await this.lists.people(rows.map((row) => row.closed_by));
    return this.web.page('Finance/FiscalPeriods/Index', {
      periods: paginate(req, rows.map((row) => ({ ...row, closed_by: closer(row.closed_by) })), total, perPage),
      stats: {
        total_periods: await this.count('fiscal_periods'), open_periods: await this.count('fiscal_periods', sql`t.status = 'Open'`), closed_periods: await this.count('fiscal_periods', sql`t.status = 'Closed'`), current_period: await (await this.lists.books(null)).currentPeriod(),
        years: [...new Set((await this.lists.periods()).map((period) => period.fiscal_year))].sort((a, b) => a - b),
      },
      filters: filtersOf(req, ['year', 'status']), can: { ...this.lists.can('fiscal_periods'), close: user.can(CLOSE), undo_close: user.can(REOPEN) },
      // The results of a year are of every branch.
      years: user.can(CLOSE) && this.scope.locked() === null && !user.isMoneyBlind ? await this.year.years() : [],
    });
  }

  @Get('fiscal-periods/create') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.create')
  create(@Res() _res: Response) { return this.web.page('Finance/FiscalPeriods/Create', {}); }

  @Post('fiscal-periods') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const body = await validForm({ fiscal_year: required(integer, between(2020, 2100)), create_all_periods: sometimes(flag) });
    const year = Number(body.fiscal_year);
    if (flagged(body.create_all_periods)) {
      await this.records.transaction((work) => this.ledger.openYear(work, year));
      return this.web.redirect(HOME, { success: `تم إنشاء جميع الفترات للعام ${year}` });
    }
    // Numbered once in the whole database, whatever the company.
    const free: Check = async (value) => ((await context().db.fiscal_periods.count({ where: { fiscal_year: year, period_number: Number(value) } })) ? 'رقم الفترة مستخدم في نفس السنة المالية' : null);
    await validForm({ period_name: required(string(255)), start_date: required(date), end_date: required(every(date, after(body.start_date))), fiscal_year: required(integer), period_number: required(integer, between(1, 12), free) });
    const days = await this.days(null);
    await this.records.transaction((work) => this.ledger.openPeriod(work, { period_name: text(body.period_name), ...days, fiscal_year: year, period_number: Number(body.period_number) }));
    return this.web.redirect(HOME, { success: 'تم إنشاء الفترة بنجاح' });
  }

  /** A day has one period, a closed year takes no new one, and no entry is left outside its period. */
  private async days(period: fiscal_periods | null) {
    const body = formBody();
    const { db } = context();
    const [start_date, end_date] = [parseDay(body.start_date)!, parseDay(body.end_date)!];
    const other = await this.ledger.overlapping(db, start_date, end_date, period?.id);
    if (other) wrong(`التواريخ تتداخل مع الفترة (${other.period_name})`, 'start_date');
    if (dayText(start_date) <= ((await this.year.closedThrough()) ?? '')) wrong('هذه التواريخ داخل سنة مالية مقفلة', 'start_date');
    if (period && (await this.count('journal_entries', sql`t.fiscal_period_id = ${period.id} and (t.entry_date < ${dayText(start_date)}::date or t.entry_date > ${dayText(end_date)}::date)`))) wrong('على الفترة قيود خارج التواريخ الجديدة', 'start_date');
    return { start_date, end_date };
  }

  private shown = (period: fiscal_periods) => ({
    id: period.id, period_name: period.period_name, start_date: dayText(period.start_date), end_date: dayText(period.end_date), fiscal_year: period.fiscal_year, period_number: period.period_number, status: period.status, notes: period.notes,
  });
  private find = (id: string) => this.scope.find<fiscal_periods>('fiscal_periods', id);

  @Get('fiscal-periods/:id') @RequirePermission(DASHBOARD, VIEW)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const period = await this.find(id);
    const user = currentUser();
    const inside = sql`t.fiscal_period_id = ${period.id}`;
    const closer = (await this.lists.people([period.closed_by]))(period.closed_by);
    return this.web.page('Finance/FiscalPeriods/Show', {
      period: { ...this.shown(period), closed_at: period.closed_at && dayText(period.closed_at), closed_by: closer && { name: closer.name } },
      stats: {
        total_entries: await this.count('journal_entries', inside), posted_entries: await this.count('journal_entries', sql`${inside} and t.status = 'posted'`), total_invoices: await this.count('invoices', inside), total_expenses: await this.count('expenses', inside),
        total_payments: await this.count('payments', inside),
      },
      can: { close: user.can(CLOSE), edit: user.can('finance.fiscal_periods.edit'), reopen: user.can(REOPEN) },
    });
  }

  @Get('fiscal-periods/:id/edit') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) { return this.web.page('Finance/FiscalPeriods/Edit', { period: this.shown(await this.find(id)) }); }

  @Put('fiscal-periods/:id') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const period = await this.find(id);
    await this.scope.mayWrite(period);
    if (period.status === 'Closed') wrong('لا يمكن تعديل فترة مغلقة');
    const body = await validForm({ period_name: required(string(255)), start_date: required(date), end_date: required(every(date, after(formBody().start_date))), notes: nullable(string()) });
    const days = await this.days(period);
    await this.records.transaction(async (work) => {
      await work.tx.fiscal_periods.update({ where: { id: period.id }, data: { ...days, period_name: text(body.period_name), ...('notes' in body && { notes: body.notes === null ? null : text(body.notes) }), updated_at: this.records.now() } });
      this.ledger.periodsChanged(work);
    });
    return this.web.redirect(HOME, { success: 'تم تحديث الفترة بنجاح' });
  }
  @Patch('fiscal-periods/:id') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.edit')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete('fiscal-periods/:id') @RequirePermission(DASHBOARD, VIEW, 'finance.fiscal_periods.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const period = await this.find(id);
    await this.scope.mayWrite(period);
    if (period.status === 'Closed') return this.web.redirect(HOME, { error: 'لا يمكن حذف فترة مالية مغلقة' });
    if (await this.count('journal_entries', sql`t.fiscal_period_id = ${period.id}`)) return this.web.redirect(HOME, { error: 'لا يمكن حذف الفترة المالية لوجود قيود مسجلة عليها. يرجى نقل أو حذف القيود أولاً.' });
    await this.records.transaction((work) => this.ledger.removePeriod(work, period));
    return this.web.redirect(HOME, { success: 'تم حذف الفترة المالية بنجاح' });
  }

  @Post('fiscal-periods/:id/close') @RequirePermission(DASHBOARD, CLOSE)
  async close(@Res() _res: Response, @Param('id') id: string) {
    const period = await this.find(id);
    await this.scope.mayWrite(period);
    if (period.status === 'Closed') wrong('الفترة مغلقة بالفعل');
    const { notes } = await validForm({ notes: nullable(string()) });
    const drafts = await this.year.drafts(context().db, dayText(period.end_date), dayText(period.start_date));
    if (drafts) wrong(`لا يمكن إغلاق الفترة: يوجد ${drafts} قيد مسودة داخلها. رحّلها أو احذفها أولاً`);
    const { is_balanced: isBalanced, total_debit: debit, total_credit: credit } = await (await this.lists.books(null)).trialBalance(period, null);
    if (!isBalanced) wrong(`لا يمكن إغلاق الفترة: الميزان المرحلي غير متوازن (إجمالي المدين: ${debit}، إجمالي الدائن: ${credit}). يرجى تصحيح القيود ثم إعادة المحاولة.`);
    await this.records.transaction((work) => this.ledger.closePeriod(work, period, notes ? text(notes) : null));
    return this.web.redirect(HOME, { success: 'تم إغلاق الفترة بنجاح' });
  }

  @Post('fiscal-periods/:id/reopen') @RequirePermission(DASHBOARD, REOPEN)
  async reopen(@Res() _res: Response, @Param('id') id: string) {
    const period = await this.find(id);
    await this.scope.mayWrite(period);
    if (period.status !== 'Closed') wrong('الفترة مفتوحة بالفعل');
    if (dayText(period.start_date) <= ((await this.year.closedThrough()) ?? '')) wrong('سنة هذه الفترة مقفلة. ألغِ إقفال السنة أولاً');
    await this.records.transaction((work) => this.ledger.reopenPeriod(work, period));
    return this.web.redirect(HOME, { success: 'تم إعادة فتح الفترة بنجاح' });
  }

  /** The result of a year is money, whatever else a user kept from money may do. */
  private async whole() {
    if (currentUser().isMoneyBlind) throw new Refused('', true);
    await this.scope.mayWrite();
  }
  @Post('fiscal-years/:year/close') @RequirePermission(DASHBOARD, CLOSE)
  async closeYear(@Res() _res: Response, @Param('year') year: string) {
    await this.whole();
    const entry = await this.records.transaction((work) => this.year.close(work, Number(year)));
    return this.web.back({ success: `تم إقفال السنة المالية ${Number(year)} بالقيد ${entry.entry_number}` });
  }
  @Post('fiscal-years/:year/undo-close') @RequirePermission(DASHBOARD, REOPEN)
  async undoClose(@Res() _res: Response, @Param('year') year: string) {
    await this.whole();
    await this.records.transaction((work) => this.year.undo(work, Number(year)));
    return this.web.back({ success: `تم إلغاء إقفال السنة المالية ${Number(year)}` });
  }
}
