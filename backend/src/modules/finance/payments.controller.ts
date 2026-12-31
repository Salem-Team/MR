import { randomUUID } from 'node:crypto';
import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { bank_accounts, payments, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ValidationError } from '../../common/errors';
import { date, every, flag, formBody, inPlainWords, nullable, oneOf, required, Rule, sometimes, string, text, wrongFields } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { round } from '../../common/numbers';
import { filtersOf, paginate, perPageOf } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, askedNumber, contains, flagged, minutes } from '../inventory/lookups';
import { inList } from './finance-scope';
import { LedgerService, NON_CASH } from './ledger.service';
import { FinanceLists } from './lists';
import { CURRENCIES, dayMonthYear, exchangeRate, EXCHANGE_RATE, idIn, METHOD_LABELS, mustBeAllowed, paid, PAY_METHODS, readForm, UNKNOWN, upTo, wholeId } from './paper-form';
import { COLLECTING, money, PapersService } from './papers.service';

const { sql } = Prisma;
const [VIEW, CREATE, EDIT] = ['finance.payments.view', 'finance.payments.create', 'finance.payments.edit'];
const HOME = '/finance/payments';
const STATUSES: Record<string, string> = { pending: 'قيد الانتظار', processing: 'قيد المعالجة', completed: 'مكتمل', failed: 'فشل', cancelled: 'ملغي', refunded: 'مسترد' };
const SORTS = ['id', 'payment_number', 'client_name', 'invoice_number', 'amount', 'payment_method', 'status', 'payment_date', 'created_at', 'updated_at'];
const RECENT_INVOICES = 100;
const NEEDED = {
  client_name: 'اسم العميل مطلوب', bank_account_id: 'اختر الحساب البنكي', custody_id: 'custody id مطلوب في هذه الحالة.', amount: 'المبلغ مطلوب', payment_method: 'طريقة الدفع مطلوبة', payment_date: 'تاريخ الدفع مطلوب', currency: 'العملة مطلوبة', exchange_rate: EXCHANGE_RATE,
};
interface Choice { id: bigint; invoice_number: string; client_id: bigint | null; client_name: string; total: Prisma.Decimal; currency: string; exchange_rate: Prisma.Decimal; collected: Prisma.Decimal | null; credited: Prisma.Decimal | null }

/** Money collected from clients. The list as a sheet stays in Laravel. */
@Controller('finance/payments')
@Screen('signed-in')
@RequirePermission(VIEW)
export class PaymentsController {
  constructor(
    private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly papers: PapersService, private readonly ledger: LedgerService, private readonly notifications: NotificationsService,
  ) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<payments>('payments', id);

  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const [perPage, search, status] = [perPageOf(req, 15), asked('search'), asked('status')];
    const of = (key: string, column: Sql) => (asked(key) ? sql`${column} = ${askedNumber(key) ?? 0n}` : sql`true`);
    const { rows, total } = await this.lists.page<payments>('payments', all(
      this.scope.rows('payments', 't'), search ? contains(search, 't.payment_number', 't.reference_number', 't.client_name', 't.invoice_number') : sql`true`, status ? sql`t.status = ${status}` : sql`true`, of('client_id', sql`t.client_id`), of('invoice_id', sql`t.invoice_id`),
    ), this.lists.newest(SORTS), perPage);
    const bank = await this.lists.named<Pick<bank_accounts, 'id' | 'account_name'>>('bank_accounts', 'id, account_name', rows.map((row) => row.bank_account_id));
    return this.web.page('Finance/Payments/Index', {
      payments: paginate(req, rows.map((row) => ({
        id: row.id, payment_number: row.payment_number, client_id: row.client_id, client_name: row.client_name, invoice_id: row.invoice_id, invoice_number: row.invoice_number, amount: Number(row.amount), currency: row.currency, exchange_rate: Number(row.exchange_rate), payment_method: row.payment_method,
        payment_method_label: METHOD_LABELS[row.payment_method] ?? UNKNOWN, bank_account_id: row.bank_account_id, bank_account_name: bank(row.bank_account_id)?.account_name ?? null, status: row.status, payment_date: dayText(row.payment_date), reference_number: row.reference_number,
        created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at),
      })), total, perPage),
      stats: await this.lists.states('payments', ...Object.keys(STATUSES)), clients: await this.lists.register('id, name, email, sort_order'),
      invoices: await context().db.$queryRaw<object[]>`select t.id, t.invoice_number, t.client_name from invoices t where ${this.scope.rows('invoices', 't')} order by t.created_at desc nulls last, t.id desc limit ${RECENT_INVOICES}`,
      filters: filtersOf(req, ['search', 'status', 'client_id', 'invoice_id']), can: this.lists.can('payments'),
    });
  }

  private recent = async (where: Sql) => context().db.$queryRaw<Choice[]>`select t.id, t.invoice_number, t.client_id, t.client_name, t.total, t.currency, t.exchange_rate,
    (select sum(p.amount) from payments p where p.invoice_id = t.id and p.status = 'completed' and ${this.scope.rows('payments', 'p')}) as collected, (select sum(n.amount) from credit_notes n where n.invoice_id = t.id and n.status = 'applied' and ${this.scope.rows('credit_notes', 'n')}) as credited
    from invoices t where ${this.scope.rows('invoices', 't')} and ${where} order by t.created_at desc nulls last, t.id desc limit ${RECENT_INVOICES}`;
  private choice = ({ id, invoice_number, client_id, client_name, total, currency, exchange_rate }: Choice) => ({ id, invoice_number, client_id, client_name, total: total.toFixed(2), currency, exchange_rate: exchange_rate.toFixed(6) });
  /** Custodies that are open. A branch manager reaches those of the branch's own people. */
  private openCustodies(): Sql {
    const { isBranchManager, facts } = currentUser();
    return isBranchManager && facts.branchId !== null ? sql`t.status = 'approved' and t.employee_id in (select id from users where branch_id = ${facts.branchId})` : sql`t.status = 'approved'`;
  }
  private async custodies() {
    const rows = await context().db.$queryRaw<{ id: bigint; code: string; employee_id: bigint }[]>`select t.id, t.code, t.employee_id from custodies t where ${this.scope.rows('custodies', 't')} and ${this.openCustodies()} order by t.code, t.id`;
    const people = await this.lists.people(rows.map((row) => row.employee_id));
    return rows.map((row) => ({ value: row.id, title: `${row.code} — ${people(row.employee_id)?.name ?? '—'}` }));
  }
  /** What a payment may be for, other than an invoice: any account but those of the money itself. */
  private accounts = async () => (await this.lists.accounts(sql`${this.lists.taking} and t.id not in (select b.account_id from bank_accounts b where b.account_id is not null and ${this.scope.rows('bank_accounts', 'b')})`)).map(({ id, account_code, account_name }) => ({ id, account_code, account_name }));

  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) {
    return this.web.page('Finance/Payments/Create', {
      clients: await this.lists.register('id, name, email, phone, sort_order'),
      invoices: (await this.recent(sql`t.status <> 'paid'`)).map((row) => ({ ...this.choice(row), collected: row.collected?.toFixed(2) ?? null, credited: row.credited?.toFixed(2) ?? null, remaining: round(Math.max(0, Number(row.total) - Number(row.collected ?? 0) - Number(row.credited ?? 0))) })),
      bankAccounts: (await this.lists.banks()).map((bank) => ({ ...bank, balance: bank.balance.toFixed(2) })), collectableCustodies: await this.custodies(), idempotencyKey: randomUUID(), costCenters: await this.lists.costCenters(), accounts: await this.accounts(),
    });
  }
  private shown = (row: payments) => ({
    id: row.id, payment_number: row.payment_number, invoice_id: row.invoice_id, client_id: row.client_id, client_name: row.client_name, invoice_number: row.invoice_number, amount: Number(row.amount), currency: row.currency, exchange_rate: Number(row.exchange_rate), payment_method: row.payment_method,
    custody_id: row.custody_id, status: row.status, payment_date: dayText(row.payment_date), reference_number: row.reference_number, transaction_id: row.transaction_id, is_advance: row.is_advance, cost_center_id: row.cost_center_id, description: row.description, notes: row.notes,
  });
  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    return this.web.page('Finance/Payments/Edit', {
      payment: { ...this.shown(row), counter_account_id: row.counter_account_id, bank_account_id: row.bank_account_id }, clients: await this.lists.register('id, name, email, phone, sort_order'), invoices: (await this.recent(sql`true`)).map(this.choice),
      bankAccounts: (await this.lists.banks()).map(({ id: bank, account_name, bank_name, currency }) => ({ id: bank, account_name, bank_name, currency })), collectableCustodies: await this.custodies(), costCenters: await this.lists.costCenters([row.cost_center_id]), accounts: await this.accounts(),
    });
  }
  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    const custody = (await this.lists.named<{ id: bigint; code: string }>('custodies', 'id, code', [row.custody_id]))(row.custody_id);
    const account = (await this.lists.named<{ id: bigint; account_code: string; account_name: string }>('chart_of_accounts', 'id, account_code, account_name', [row.counter_account_id]))(row.counter_account_id);
    return this.web.page('Finance/Payments/Show', { payment: {
      ...this.shown(row), payment_method_label: METHOD_LABELS[row.payment_method] ?? UNKNOWN, custody_code: custody?.code ?? null, status_label: STATUSES[row.status] ?? UNKNOWN, account_name: account && `${account.account_code} - ${account.account_name}`, processed_at: minutes(row.processed_at),
      created_at: row.created_at && dayText(row.created_at), created_at_formatted: dayMonthYear(row.created_at),
    } });
  }

  private async rules(body: Record<string, unknown>, isNew: boolean): Promise<Record<string, Rule>> {
    const method = text(body.payment_method);
    const nonCash = NON_CASH.includes(method);
    const active = this.scope.chosen('bank_accounts', sql`t.status = 'active'`);
    const banks = nonCash ? (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id)) : [];
    return {
      is_advance: sometimes(flag), counter_account_id: idIn(this.scope, 'chart_of_accounts', this.lists.taking), cost_center_id: idIn(this.scope, 'cost_centers'), invoice_id: idIn(this.scope, 'invoices'), client_id: idIn(this.scope, 'clients'), client_name: required(string(255)), amount: paid,
      currency: required(every(string(), oneOf(...CURRENCIES))), ...exchangeRate(body), payment_method: required(oneOf(...PAY_METHODS, 'custody', 'other')), custody_id: (method === 'custody' ? required : nullable)(wholeId(this.scope.chosen('custodies', this.openCustodies()))), payment_date: required(date),
      status: required(oneOf(...Object.keys(STATUSES))), reference_number: upTo(255), transaction_id: upTo(255), description: upTo(5000), notes: upTo(5000),
      bank_account_id: nonCash ? required(every(wholeId(active), (value) => (banks.includes(text(value)) ? null : 'اختر حساباً بنكياً مربوطاً بدليل الحسابات'))) : nullable(wholeId(active)), fiscal_period_id: idIn(this.scope, 'fiscal_periods'), ...(isNew && { idempotency_key: upTo(128) }),
    };
  }
  /** Checks that look at the client and the invoice together, told along with the wrong fields. */
  private async mistakes(body: Record<string, unknown>, isNew: boolean): Promise<[field: string, message: string][]> {
    const { db } = context();
    const id = (key: string) => (/^\d{1,18}$/.test(text(body[key])) && text(body[key]) !== '0' ? idOf(body[key]) : null);
    const [invoiceId, clientId, advance, collecting] = [id('invoice_id'), id('client_id'), flagged(body.is_advance), COLLECTING.includes(text(body.status))];
    const own = currentUser().tenantId === null ? {} : { tenant_id: currentUser().tenantId };
    const invoice = invoiceId && (await db.invoices.findFirst({ where: { ...own, id: invoiceId, deleted_at: null } }));
    const client = (invoice || null)?.client_id ?? clientId;
    const found: [string, string][] = [];
    if (!advance && !id('cost_center_id') && collecting && client && !(invoice && (await this.ledger.centerOf(db, invoice))) && (await db.projects.count({ where: { ...own, client_id: client, deleted_at: null } })) > 1) found.push(['cost_center_id', 'للعميل أكثر من مشروع؛ اختر المشروع (مركز التكلفة).']);
    if (invoice && invoice.client_id && clientId && invoice.client_id !== clientId) found.push(['invoice_id', 'الفاتورة المختارة تخص عميلاً آخر.']);
    if (isNew && !invoiceId && !advance && !id('counter_account_id') && clientId && collecting && (await db.invoices.count({ where: { ...own, client_id: clientId, deleted_at: null, status: { in: ['sent', 'partially_paid', 'overdue'] } } }))) {
      found.push(['invoice_id', 'على هذا العميل فواتير غير مسددة، اختر الفاتورة التي تخصها الدفعة، أو علّمها «دفعة مقدمة»، أو حدد الحساب المقابل.']);
    }
    return found;
  }
  private async form(row: payments | null) {
    const body = formBody();
    const errors = inPlainWords(await wrongFields(body, await this.rules(body, row === null), NEEDED));
    for (const [field, message] of await this.mistakes(body, row === null)) errors[field] = [...(errors[field] ?? []), message];
    if (Object.keys(errors).length) throw new ValidationError(errors);
    mustBeAllowed(row ? EDIT : CREATE);
    const data = readForm<payments>(body, {
      is_advance: 'flag', counter_account_id: 'id', cost_center_id: 'id', invoice_id: 'id', client_id: 'id', client_name: 'text', amount: 'number', currency: 'text', exchange_rate: 'number', payment_method: 'text', custody_id: 'id', payment_date: 'day', status: 'text', reference_number: 'text',
      transaction_id: 'text', description: 'text', notes: 'text', bank_account_id: 'id', fiscal_period_id: 'id',
    });
    Object.assign(data, data.payment_method === 'custody' ? { bank_account_id: null } : { custody_id: null });
    if (data.status === 'completed' && row?.status !== 'completed') data.processed_at = this.records.now();
    const { db } = context();
    const invoice = data.invoice_id ? await db.invoices.findUnique({ where: { id: data.invoice_id as bigint } }) : null;
    const client = !invoice && data.client_id ? await db.clients.findUnique({ where: { id: data.client_id as bigint }, select: { name: true } }) : null;
    return { ...data, ...(invoice && { client_id: invoice.client_id, client_name: invoice.client_name, invoice_number: invoice.invoice_number }), ...(client && { client_name: client.name }) };
  }
  private save = (row: payments | null, data: Awaited<ReturnType<PaymentsController['form']>>) => this.records.transaction(async (work) => {
    const period = await this.ledger.periodForPosting(work, (data.payment_date ?? row!.payment_date) as Date);
    return this.papers.savePayment(work, row, { ...data, ...(period && { fiscal_period_id: period.id }) });
  });
  private sent = async (key: string) => { const { tenantId } = currentUser(); return context().db.payments.findFirst({ where: { ...(tenantId === null ? {} : { tenant_id: tenantId }), idempotency_key: key, deleted_at: null } }); };

  @Post()
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const data = await this.form(null);
    // The same form sent twice is one payment.
    const key = text(formBody().idempotency_key) || null;
    const again = key && (await this.sent(key));
    if (again) return this.web.redirect(`${HOME}/${again.id}`, { info: 'تم تسجيل هذه الدفعة مسبقاً (نفس مفتاح منع التكرار).' });
    let row: payments;
    try { row = await this.save(null, { ...data, idempotency_key: key }); } catch (error) {
      const first = key && error instanceof Prisma.PrismaClientKnownRequestError && error.code === 'P2002' ? await this.sent(key) : null;
      if (!first) throw error;
      return this.web.redirect(`${HOME}/${first.id}`, { info: 'تم تسجيل هذه الدفعة مسبقاً.' });
    }
    await this.notifications.sendToHolders(VIEW, { type: 'success', title: 'تم تسجيل دفعة جديدة', message: `دفعة رقم ${row.payment_number} – المبلغ: ${money(Number(row.amount))} ${row.currency}`, path: `${HOME}/${row.id}`, label: 'عرض الدفعة' }, true);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم إنشاء الدفعة بنجاح' });
  }

  /** Money in a custody that was settled or closed stays as it is. */
  private async isSettled(ids: (bigint | null)[]) {
    const wanted = ids.filter((id) => id !== null);
    return wanted.length > 0 && (await context().db.$queryRaw<unknown[]>`select 1 from custodies t where ${this.scope.rows('custodies', 't')} and ${inList(sql`t.id`, wanted)} and t.status <> 'approved'`).length > 0;
  }
  private refused(message: string) { web().session.flashErrors({ error: [message] }); return this.web.back(); }

  @Put(':id')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    const data = await this.form(row);
    if (await this.isSettled([row.custody_id, (data.custody_id ?? null) as bigint | null])) return this.refused('لا يمكن تعديل تحصيل مرتبط بعهدة غير مفتوحة (مسواة أو مغلقة).');
    await this.save(row, data);
    return this.web.redirect(`${HOME}/${row.id}`, { success: 'تم تحديث الدفعة بنجاح' });
  }
  @Patch(':id')
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  @Delete(':id') @RequirePermission(VIEW, 'finance.payments.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const row = await this.find(id);
    await this.scope.mayWrite(row);
    if (await this.isSettled([row.custody_id])) return this.refused('لا يمكن حذف تحصيل مرتبط بعهدة غير مفتوحة (مسواة أو مغلقة).');
    await this.records.transaction((work) => this.papers.removePayment(work, row));
    return this.web.redirect(HOME, { success: 'تم حذف الدفعة وعكس قيدها إن وُجد' });
  }
}
