import { Controller, Delete, Get, Param, Post, Put, Res } from '@nestjs/common';
import { liabilities, liability_payments, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { amount, Check, date, every, flag, formBody, inPlainWords, nullable, oneOf, parseDay, positive, required, sometimes, string, text, validForm, wrongFields } from '../../common/fields';
import { round, sum } from '../../common/numbers';
import { filtersOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { Exports } from '../../common/exports.service';
import { all } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, contains, flagged, onField } from '../inventory/lookups';
import { monthsLater } from './bank-papers.service';
import { inList } from './finance-scope';
import { LedgerService } from './ledger.service';
import { FinanceLists, Option } from './lists';
import { askedFilters, fromOn, instalments, LARGEST, readForm, upTo } from './paper-form';
import { SUPPLIER_METHODS, SupplierPapers } from './supplier-papers.service';

const { sql } = Prisma;
const TYPES: Record<string, string> = { rent: 'إيجار', tax: 'ضرائب', insurance: 'تأمينات', loan: 'قرض', utilities: 'مرافق', other: 'أخرى' };
const STATUSES: Record<string, string> = { open: 'قائم', overdue: 'متأخر', upcoming: 'لم يحل موعده', paid: 'مسدد' };
const DONE = 'finance.liabilities';

/** What the company has to pay other than to suppliers: rent, tax, loans. */
@Controller('finance/liabilities')
@Screen('signed-in')
export class LiabilitiesController {
  constructor(private readonly web: WebService, private readonly exports: Exports, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly suppliers: SupplierPapers, private readonly ledger: LedgerService) {}
  private get scope() { return this.lists.scope; }
  private takes = sql`t.account_type in ('liabilities', 'expenses', 'assets')`;

  /** The whole list at once, as whether one is late or paid is counted from its payments. */
  private async rows() {
    const day = nullable(date);
    await askedFilters({ type: nullable(oneOf(...Object.keys(TYPES))), party: upTo(255), status: nullable(oneOf(...Object.keys(STATUSES))), from: day, to: day });
    const { db } = context();
    const [from, to] = [parseDay(asked('from')), parseDay(asked('to'))];
    const rows = await db.$queryRaw<liabilities[]>`select t.* from liabilities t where ${all(
      this.scope.rows('liabilities', 't'), asked('type') ? sql`t.type = ${asked('type')}` : sql`true`, asked('party') ? contains(asked('party'), 't.party') : sql`true`, from ? sql`t.due_date >= ${dayText(from)}::date` : sql`true`, to ? sql`t.due_date <= ${dayText(to)}::date` : sql`true`,
    )} order by t.due_date, t.id`;
    const payments = await db.$queryRaw<liability_payments[]>`select t.* from liability_payments t where ${this.scope.rows('liability_payments', 't')} and ${inList(sql`t.liability_id`, rows.map((row) => row.id))} order by t.id`;
    const [project, center, bank] = [
      await this.lists.named<Option>('projects', 'id, name', rows.map((row) => row.project_id), true), await this.lists.named<Option>('cost_centers', 'id, name', rows.map((row) => row.cost_center_id)),
      await this.lists.named<{ id: bigint; account_name: string }>('bank_accounts', 'id, account_name', payments.map((row) => row.bank_account_id)),
    ];
    const of = Map.groupBy(payments, (row) => row.liability_id);
    const today = this.lists.today();
    const status = asked('status');
    return rows.map((row) => {
      const own = of.get(row.id) ?? [];
      const [total, paid] = [Number(row.amount), round(sum(own.map((one) => one.amount)))];
      const remaining = round(total - paid);
      const state = remaining <= 0 ? 'paid' : dayText(row.due_date) < today ? 'overdue' : 'upcoming';
      return {
        id: row.id, type: row.type, party: row.party, description: row.description, amount: total, account_id: row.account_id, offset_account_id: row.offset_account_id, project_id: row.project_id, cost_center_id: row.cost_center_id, notes: row.notes, issue_date: dayText(row.issue_date), due_date: dayText(row.due_date),
        type_label: TYPES[row.type], project: project(row.project_id)?.name ?? null, cost_center: center(row.cost_center_id)?.name ?? null, paid, remaining, status: state, status_label: STATUSES[state],
        payments: own.map((one) => ({ id: one.id, amount: Number(one.amount), payment_method: one.payment_method, date: dayText(one.payment_date), account: bank(one.bank_account_id)?.account_name ?? null })),
      };
    }).filter((row) => !status || (status === 'open' ? row.remaining > 0 : row.status === status));
  }

  @Get() @RequirePermission(`${DONE}.view`)
  async index(@Res() _res: Response) {
    const rows = await this.rows();
    const total = (which: typeof rows, key: 'amount' | 'remaining') => round(sum(which.map((row) => row[key])));
    return this.web.page('Finance/Liabilities/Index', {
      rows, totals: { amount: total(rows, 'amount'), remaining: total(rows, 'remaining'), overdue: total(rows.filter((row) => row.status === 'overdue'), 'remaining') }, filters: filtersOf(web().req, ['type', 'party', 'status', 'from', 'to']), types: TYPES, statuses: STATUSES,
      accounts: (await this.lists.accounts(sql`${this.lists.taking} and ${this.takes}`)).map(({ analysis_type: _a, ...account }) => account), projects: await this.lists.projectNames(),
      costCenters: await context().db.$queryRaw<object[]>`select t.id, t.code, t.name from cost_centers t where ${this.scope.rows('cost_centers', 't')} and t.is_active and t.project_id is null order by t.code, t.id`, moneyAccounts: await this.lists.moneyChoices(), methods: SUPPLIER_METHODS,
    });
  }

  @Get('export') @RequirePermission(`${DONE}.view`)
  async export(@Res() _res: Response) {
    return this.exports.table('الالتزامات المالية', 'liabilities', ['النوع', 'الجهة', 'البيان', 'المشروع / المركز', 'تاريخ الالتزام', 'الاستحقاق', 'المبلغ', 'المسدد', 'المتبقي', 'الحالة'],
      (await this.rows()).map((row) => [row.type_label, row.party, row.description, row.project ?? row.cost_center, row.issue_date, row.due_date, row.amount, row.paid, row.remaining, row.status_label]));
  }

  private async form(): Promise<Partial<Record<keyof liabilities, unknown>>> {
    const sent = formBody();
    const accounts = await this.lists.accounts(sql`${this.lists.taking} and ${this.takes}`);
    const { db } = context();
    // What is owed is closed by paying it, so it is never a treasury's or a bank's own account.
    const money = new Set((await db.$queryRaw<{ account_id: bigint | null }[]>`select t.account_id from bank_accounts t where ${this.scope.rows('bank_accounts', 't')}`).map((row) => String(row.account_id)));
    for (const account of accounts) if (account.account_type === 'assets' && /^1[01]00/.test(account.account_code)) money.add(String(account.id));
    const chosen: Check = (value, label) => (accounts.some((account) => String(account.id) === text(value)) ? null : `قيمة ${label} غير مدعومة.`);
    // Paying a debt that was never booked would leave its account in the wrong side.
    const unbooked = !flagged(sent.already_booked) && accounts.find((account) => String(account.id) === text(sent.account_id))?.account_type === 'liabilities';
    const body = await validForm({
      type: required(oneOf(...Object.keys(TYPES))), party: required(string(255)), description: required(string(200)), amount: required(every(amount(-Infinity, LARGEST), positive)), account_id: required(every(chosen, (value) => (money.has(text(value)) ? 'حساب الالتزام لا يكون خزينة ولا بنكاً' : null))),
      offset_account_id: (unbooked ? required : nullable)(every((value) => (text(value) === text(sent.account_id) ? 'الحساب المقابل لازم يختلف عن حساب الالتزام' : null), chosen)), already_booked: sometimes(flag), issue_date: required(date), due_date: required(every(date, fromOn(sent, 'due_date', 'issue_date'))),
      project_id: nullable(this.scope.among('projects')), cost_center_id: nullable(every(() => (text(sent.project_id) ? 'المشروع له مركز تكلفة خاص به: اختر المشروع أو المركز، لا الاثنين' : null), this.scope.among('cost_centers', sql`t.is_active`))), notes: upTo(1000),
    }, { offset_account_id: 'اختر الحساب المقابل لإثبات الالتزام، أو علّم أنه مسجل بالدفاتر من قبل' });
    return readForm<liabilities>(body, { type: 'text', party: 'text', description: 'text', amount: 'number', account_id: 'id', offset_account_id: 'id', issue_date: 'day', due_date: 'day', project_id: 'id', cost_center_id: 'id', notes: 'text' });
  }
  @Post() @RequirePermission(`${DONE}.create`)
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form();
    const { installments } = formBody();
    const errors = await wrongFields(formBody(), { installments: nullable(instalments) });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));
    const count = Number(text(installments)) || 1;
    // Monthly instalments of the same amount, each with its own due date.
    await onField('error', () => this.records.transaction(async (work) => {
      for (let index = 0; index < count; index++) {
        await this.suppliers.saveLiability(work, null, { ...data, due_date: monthsLater(data.due_date as Date, index), description: `${data.description as string}${count > 1 ? ` - قسط ${index + 1} من ${count}` : ''}` });
      }
    }));
    return this.web.back({ success: 'تم تسجيل الالتزام' });
  }
  private async found<T extends object>(table: string, id: string): Promise<T> {
    const row = await this.scope.find<T>(table, id);
    await this.scope.mayWrite(row);
    return row;
  }
  @Put(':id') @RequirePermission(`${DONE}.edit`)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.found<liabilities>('liabilities', id);
    const data = await this.form();
    await onField('error', () => this.records.transaction((work) => this.suppliers.saveLiability(work, row, data)));
    return this.web.back({ success: 'تم تحديث الالتزام' });
  }
  @Delete(':id') @RequirePermission(`${DONE}.delete`)
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.found<liabilities>('liabilities', id);
    await onField('error', () => this.records.transaction((work) => this.suppliers.removeLiability(work, row)));
    return this.web.back({ success: 'تم حذف الالتزام' });
  }
  @Post(':id/pay') @RequirePermission(`${DONE}.pay`)
  async pay(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.found<liabilities>('liabilities', id);
    const cash = formBody().payment_method === 'cash';
    const banks = (await this.ledger.linked(context().db, currentUser().tenantId, cash ? 'cash' : 'bank')).map((bank) => String(bank.id));
    const body = await validForm({
      amount: required(every(amount(-Infinity, Infinity), positive)), payment_date: required(date), payment_method: required(oneOf(...SUPPLIER_METHODS)), bank_account_id: (cash ? nullable : required)((value, label) => (banks.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`)),
    });
    await onField('error', () => this.records.transaction((work) => this.suppliers.payLiability(work, row, readForm<liability_payments>(body, { amount: 'number', payment_date: 'day', payment_method: 'text', bank_account_id: 'id' }))));
    return this.web.back({ success: 'تم تسجيل السداد' });
  }
  @Delete('payments/:id') @RequirePermission(`${DONE}.delete`)
  async unpay(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.found<liability_payments>('liability_payments', id);
    await onField('error', () => this.records.transaction((work) => this.suppliers.removeLiabilityPayment(work, row)));
    return this.web.back({ success: 'تم حذف السداد وعكس قيده' });
  }
}
