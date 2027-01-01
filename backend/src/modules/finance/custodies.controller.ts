import { Controller, Delete, Get, HttpCode, Param, Post, Put, Res } from '@nestjs/common';
import { custodies, custody_expenses, custody_renewals, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, atLeast, both, Check, date, eachOf, every, flag, formBody, integer, list, nullable, oneOf, parseTime, required, Rule, say, string, text, validForm } from '../../common/fields';
import { float, round, sum } from '../../common/numbers';
import { filtersOf, paginate } from '../../common/paginate';
import { PublicFiles } from '../../common/public-files';
import { file, maxKilobytes, namedByKind, Upload } from '../../common/uploads';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { all, any, Sql } from '../clients/client-scope';
import { idOf } from '../clients/checks';
import { fileUrl } from '../clients/documents';
import { ClientRecords, Work } from '../clients/records.service';
import { asked, askedId, contains, minutes } from '../inventory/lookups';
import { accessChanged } from '../roles/access-cache';
import { CustodiesService, CUSTODY, pounds } from './custodies.service';
import { LedgerService, NON_CASH, Rejected } from './ledger.service';
import { FinanceLists } from './lists';
import { idIn, PAY_METHODS, upTo, wholeId } from './paper-form';
import { PapersService } from './papers.service';

const { sql, join } = Prisma;
const HOME = '/custodies';
const [VIEW, CREATE, EDIT, DELETE, APPROVE] = ['finance.custodies.view', 'finance.custodies.create', 'finance.custodies.edit', 'finance.custodies.delete', 'finance.custodies.approve'] as const;
export const CUSTODY_STATUSES: Record<string, string> = { pending_accountant_approval: 'في انتظار موافقة المحاسب', pending_admin_approval: 'في انتظار موافقة الأدمن', approved: 'معتمدة', closed: 'مغلقة', settled: 'مسواة', rejected: 'مرفوضة' };
const COUNTED = { pending_accountant: 'pending_accountant_approval', pending_admin: 'pending_admin_approval', approved: 'approved', closed: 'closed', settled: 'settled' };
const DONE = ['closed', 'settled'];
const TYPES: Record<string, string> = { fees: 'رسوم', expenses: 'أتعاب / مصروفات' };
const KINDS: Record<string, string> = { fees: 'رسوم', transportation: 'مواصلات', other: 'أخرى' };
const MONEY = ['amount', 'total_expenses', 'remaining_amount', 'collected_amount', 'company_percentage', 'total_projects_amount', 'total_deducted_amount', 'client_debt_amount', 'amount_added'];
const PERSON = 'id, name, email';
type Person = { id: bigint; name: string; email: string };
type Named = { id: bigint; name: string };
/** As Laravel's config/uploads.php. */
const MOST_KILOBYTES = Number(process.env.MAX_UPLOAD_FILE_KB) || 61_440;
const ANY = 9_999_999_999_999.99;
/** Amounts as the models send them, to two places. */
const fixed = <T extends object>(row: T) => Object.fromEntries(Object.entries(row).map(([key, value]) => [key, MONEY.includes(key) && value !== null ? Number(value).toFixed(2) : value])) as T;
const messageOf = (error: ValidationError) => (error.getResponse() as { message: string }).message;

/** Money given to employees. */
@Controller('custodies')
@Screen('signed-in')
export class CustodiesController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly custodies: CustodiesService, private readonly ledger: LedgerService, private readonly papers: PapersService, private readonly disk: PublicFiles) {}
  private get scope() { return this.lists.scope; }
  private refused = (message: string, field = 'error') => this.web.backWithErrors({ [field]: [message] });

  // Who may see what

  /** A branch manager keeps to the custodies of the branch's people. */
  private get branch() { const { isBranchManager, facts } = currentUser(); return isBranchManager ? facts.branchId : null; }
  private visible(): Sql {
    const { id, isAdmin } = currentUser();
    const own = this.scope.rows('custodies', 't');
    if (this.branch !== null) return all(own, sql`exists (select 1 from users u where u.id = t.employee_id and u.deleted_at is null and u.branch_id = ${this.branch})`);
    return isAdmin || currentUser().can(APPROVE) ? own : all(own, sql`(t.employee_id = ${id} or t.created_by = ${id})`);
  }
  private branchOf = async (id: bigint) => (await context().db.users.findFirst({ where: { id, deleted_at: null }, select: { branch_id: true } }))?.branch_id ?? null;
  private async find(id: string): Promise<custodies> {
    const custody = (await this.lists.named<custodies>('custodies', 't.*', [BigInt(id)]))(BigInt(id));
    if (!custody) throw new NotFound();
    return custody;
  }
  private async mayOpen(custody: custodies) {
    const user = currentUser();
    if (this.branch !== null && (await this.branchOf(custody.employee_id)) !== this.branch) throw new Refused('ليس لديك صلاحية الوصول لعهدة خارج فرعك.');
    if (!user.isAdmin && !user.can(APPROVE) && custody.employee_id !== user.id && custody.created_by !== user.id) throw new Refused('ليس لديك صلاحية عرض أو إدارة هذه العهدة.');
  }
  private async open(id: string) { const custody = await this.find(id); await this.mayOpen(custody); return custody; }
  private async toDecide(id: string, message = 'ليس لديك صلاحية اعتماد العهد أو إتمام إجراءات الإدارة عليها.') {
    const custody = await this.find(id);
    if (!currentUser().can(APPROVE) && !currentUser().isAdmin) throw new Refused(message);
    await this.mayOpen(custody);
    return custody;
  }

  private roster = (): Sql => all(this.scope.rows('users', 't'), sql`t.status = 'active' and (t.role is null or t.role not in ('client', 'partner'))`, this.branch === null ? sql`true` : sql`t.branch_id = ${this.branch}`);
  private employees = () => context().db.$queryRaw<Person[]>`select t.id, t.name, t.email from users t where ${this.roster()} order by t.name, t.id`;
  /** The first page is asked for by its number: the list's own table would ask again. */
  private numbered(path: string) {
    const { req, session } = web();
    if (asked('page')) return null;
    session.reflash();
    const { page: _page, ...kept } = req.query as Record<string, string>;
    return this.web.redirect(`${path}?${new URLSearchParams({ ...kept, page: '1', ...(!asked('per_page') && { per_page: '15' }) }).toString()}`);
  }

  // Screens

  private async shown(rows: custodies[]) {
    const spent = rows.length ? await context().db.$queryRaw<{ id: bigint; fees: unknown; expenses: unknown }[]>`select custody_id as id, sum(amount) filter (where type = 'fees') as fees, sum(amount) filter (where type = 'expenses') as expenses from custody_expenses where status = 'approved' and deleted_at is null and custody_id in (${join(rows.map((row) => row.id))}) group by 1` : [];
    return rows.map((row) => {
      const own = spent.find(({ id }) => id === row.id);
      return { ...fixed(row), ...(row.status === 'settled' && { remaining_amount: '0.00' }), total_fees: float(own?.fees), total_expenses_operating: float(own?.expenses), status_label: CUSTODY_STATUSES[row.status] ?? 'غير محدد' };
    });
  }

  @Get() @RequirePermission(VIEW)
  async index(@Res() _res: Response) {
    const moved = this.numbered(HOME);
    if (moved) return moved;
    const { req } = web();
    const user = currentUser();
    const [status, employee, branch, search] = [asked('status'), askedId('employee_id'), askedId('branch_id'), asked('search')];
    const size = Number(asked('per_page') || 15);
    const perPage = [10, 15, 25, 50].includes(size) ? size : 15;
    const visible = this.visible();
    const where = all(
      visible, status ? sql`t.status = ${status}` : sql`true`, employee === null ? sql`true` : sql`t.employee_id = ${employee}`, branch === null ? sql`true` : sql`t.branch_id = ${branch}`,
      search ? any(contains(search, 't.code', 't.purpose'), sql`exists (select 1 from users u where u.id = t.employee_id and u.deleted_at is null and ${contains(search, 'u.name')})`) : sql`true`,
    );
    const [{ rows, total }, [stats], employees, branches] = await Promise.all([
      this.lists.page<custodies>('custodies', where, sql`t.created_at desc, t.id desc`, perPage), context().db.$queryRaw<object[]>`select count(*) as total, ${join(Object.entries(COUNTED).map(([name, state]) => sql`count(*) filter (where t.status = ${state}) as ${Prisma.raw(name)}`))} from custodies t where ${visible}`,
      this.employees(), context().db.$queryRaw<Named[]>`select t.id, t.name from branches t where ${this.scope.rows('branches', 't')} and t.is_active and ${this.branch === null ? sql`true` : sql`t.id = ${this.branch}`} order by t.name, t.id`,
    ]);
    const person = await this.lists.named<Person>('users', PERSON, rows.map((row) => row.employee_id));
    const place = await this.lists.named<Named>('branches', 'id, name', rows.map((row) => row.branch_id));
    const shown = (await this.shown(rows)).map((row) => ({ ...row, employee: person(row.employee_id), branch: place(row.branch_id) }));
    return this.web.page('Custodies/Index', {
      custodies: paginate(req, shown, total, perPage), stats, employees: employees.map(({ id, name }) => ({ id, name })), branches, filters: filtersOf(req, ['status', 'employee_id', 'branch_id', 'search']), can: { create: user.can(CREATE), edit: user.can(EDIT), delete: user.can(DELETE) },
    });
  }

  /** An employee's own custodies, for which no permission is needed. */
  @Get('mine') @RequirePermission(OWN_RULE)
  async mine(@Res() _res: Response) {
    const moved = this.numbered(`${HOME}/mine`);
    if (moved) return moved;
    const perPage = Math.min(50, Math.max(5, parseInt(asked('per_page') || '15', 10) || 0));
    const { rows, total } = await this.lists.page<custodies>('custodies', all(this.scope.rows('custodies', 't'), sql`t.employee_id = ${currentUser().id} and t.status <> 'rejected'`), sql`t.id desc`, perPage);
    return this.web.page('Custodies/Mine', { custodies: paginate(web().req, await this.shown(rows), total, perPage) });
  }

  private async choices(chosen: custodies | null) {
    const files = await context().db.$queryRaw<{ id: bigint; file_number: string | null; client_id: bigint | null; activity: string | null; funder_name: string | null }[]>`select t.id, t.file_number, t.client_id, t.activity, t.funder_name from client_files t where ${this.scope.rows('client_files', 't')} order by t.id desc`;
    const clients = await this.lists.register('clients.id, clients.name, clients.company, clients.phone, clients.sort_order') as { id: bigint; name: string; company: string | null; phone: string | null; sort_order: number }[];
    const owner = new Map(clients.map((client) => [client.id, client]));
    return {
      employees: await this.employees(), costCenters: await this.lists.costCenters([chosen?.cost_center_id ?? null]),
      clientFiles: files.map(({ funder_name: funder, ...file }) => {
        const client = owner.get(file.client_id!);
        const name = client?.name ?? funder ?? '—';
        return { ...file, client_name: name, client_company: client?.company ?? '', activity: file.activity ?? '', label: `${file.file_number ?? `#${file.id}`} — ${name}` };
      }),
      clients: chosen ? clients : (await this.lists.clients()).map(({ id }) => { const { sort_order: _order, ...client } = owner.get(id)!; return client; }),
    };
  }
  @Get('create') @RequirePermission(VIEW, CREATE)
  async createPage(@Res() _res: Response) { return this.web.page('Custodies/Create', await this.choices(null)); }

  @Get('reports/employee-file') @RequirePermission(VIEW)
  async files(@Res() _res: Response) {
    const rows = await context().db.$queryRaw<(Person & { given: unknown; spent: unknown; remaining: unknown; n: bigint })[]>`
      select t.id, t.name, t.email, coalesce(sum(c.amount + c.collected_amount), 0) as given, coalesce(sum(c.total_expenses), 0) as spent, coalesce(sum(c.remaining_amount) filter (where c.status <> 'settled'), 0) as remaining, count(c.id) as n
      from users t left join custodies c on c.employee_id = t.id and c.status <> 'rejected' and ${this.scope.rows('custodies', 'c')} where ${this.roster()} group by t.id order by coalesce(sum(c.remaining_amount) filter (where c.status <> 'settled'), 0) desc, t.name, t.id`;
    return this.web.page('Custodies/EmployeeCustodyFile', { filters: [], employees: rows.map((row) => ({ id: row.id, name: row.name, email: row.email, total_given: float(row.given), total_spent: float(row.spent), total_remaining: float(row.remaining), custodies_count: row.n })) });
  }
  @Get('reports/employee-file/:id') @RequirePermission(VIEW)
  async file(@Param('id') id: string, @Res() _res: Response) {
    const employee = (await this.lists.named<Person>('users', PERSON, [BigInt(id)]))(BigInt(id));
    if (!employee) throw new NotFound();
    await this.inBranch(employee.id);
    const { db } = context();
    const rows = await db.$queryRaw<custodies[]>`select t.* from custodies t where ${this.scope.rows('custodies', 't')} and t.employee_id = ${employee.id} and t.status <> 'rejected' order by t.given_at desc nulls first, t.created_at desc, t.id desc`;
    const expenses = await db.custody_expenses.findMany({ where: { custody_id: { in: rows.map((row) => row.id) }, deleted_at: null }, orderBy: [{ expense_date: 'asc' }, { created_at: 'asc' }, { id: 'asc' }] });
    const place = await this.lists.named<Named>('branches', 'id, name', rows.map((row) => row.branch_id));
    const left = (row: custodies) => (row.status === 'settled' ? 0 : Number(row.remaining_amount));
    return this.web.page('Custodies/EmployeeCustodyFileShow', {
      employee, summary: { total_given: round(sum(rows.flatMap((row) => [row.amount, row.collected_amount]))), total_spent: round(sum(rows.map((row) => row.total_expenses))), total_remaining: round(sum(rows.map(left))), custodies_count: rows.length },
      custodies: rows.map((row) => ({
        id: row.id, code: row.code, amount: Number(row.amount), collected_amount: Number(row.collected_amount), total_expenses: Number(row.total_expenses), remaining_amount: left(row), status: row.status, status_label: CUSTODY_STATUSES[row.status] ?? 'غير محدد',
        given_at: minutes(row.given_at), renewed_at: minutes(row.renewed_at), branch_id: place(row.branch_id)?.id ?? null, branch_name: place(row.branch_id)?.name ?? null,
        expenses: expenses.filter((one) => one.custody_id === row.id).map((one) => ({
          id: one.id, expense_category: one.expense_category, expense_category_label: KINDS[one.expense_category] ?? KINDS.other, type: one.type, type_label: TYPES[one.type] ?? TYPES.expenses, amount: Number(one.amount), description: one.description,
          expense_date: dayText(one.expense_date), expense_datetime: minutes(one.created_at), notes: one.notes,
        })),
      })),
    });
  }

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.open(id);
    return this.web.page('Custodies/Edit', { custody: (await this.shown([custody]))[0], ...(await this.choices(custody)) });
  }

  @Get(':id') @RequirePermission(OWN_RULE)
  async show(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.open(id);
    const { db } = context();
    const own = { where: { custody_id: custody.id }, orderBy: { id: 'asc' } } as const;
    const [expenses, documents, renewals, payments, filePayments, analyses] = await Promise.all([
      db.custody_expenses.findMany({ ...own, where: { ...own.where, deleted_at: null } }), db.custody_documents.findMany({ where: { OR: [own.where, { custody_expenses: { custody_id: custody.id } }] }, orderBy: { id: 'asc' } }), db.custody_renewals.findMany({ ...own, orderBy: [{ renewed_at: 'desc' }, { id: 'desc' }] }),
      db.$queryRaw<object[]>`select t.id, t.custody_id, t.payment_number, t.client_name, t.amount, t.payment_date from payments t where ${this.scope.rows('payments', 't')} and t.custody_id = ${custody.id} and t.status = 'completed' order by t.id`,
      db.$queryRaw<{ id: bigint; client_file_invoice_id: bigint; payment_number: string; amount: unknown; payment_date: Date }[]>`select t.id, t.client_file_invoice_id, t.payment_number, t.amount, t.payment_date from client_file_invoice_payments t where ${this.scope.rows('client_file_invoice_payments', 't')} and t.custody_id = ${custody.id} order by t.id`, this.lists.analyses(),
    ]);
    const person = await this.lists.named<Person>('users', PERSON, [custody.employee_id, custody.accountant_approved_by, custody.admin_approved_by, custody.created_by, custody.assigned_approver_id, ...expenses.map((row) => row.created_by), ...renewals.map((row) => row.renewed_by)]);
    const place = await this.lists.named<Named>('branches', 'id, name', [custody.branch_id]);
    const invoice = await this.lists.named<{ id: bigint; invoice_number: string }>('client_file_invoices', 'id, invoice_number', filePayments.map((row) => row.client_file_invoice_id));
    const [client] = custody.client_id === null ? [] : await db.$queryRaw<object[]>`select clients.id, clients.name, clients.company from clients where ${await this.lists.clientScope.base()} and clients.id = ${custody.client_id}`;
    const papers = documents.map((row) => ({ ...row, file_url: row.file_path ? fileUrl(row.file_path) : null }));
    return this.web.page('Custodies/Show', {
      custody: {
        ...(await this.shown([custody]))[0], company_amount: round(Number(custody.total_expenses) * (Number(custody.company_percentage) / 100)), client_total: 0,
        employee: person(custody.employee_id), branch: place(custody.branch_id), accountant_approver: person(custody.accountant_approved_by), admin_approver: person(custody.admin_approved_by), creator: person(custody.created_by), assigned_approver: person(custody.assigned_approver_id), client: client ?? null,
        expenses: expenses.map((row: custody_expenses) => ({ ...fixed(row), expense_date: dayText(row.expense_date), creator: person(row.created_by), analysis_label: analyses.find((one) => one.id === row.analysis_id)?.label ?? null, documents: papers.filter((paper) => paper.custody_expense_id === row.id) })),
        documents: papers.filter((paper) => paper.custody_id === custody.id), renewals: renewals.map((row: custody_renewals) => ({ ...fixed(row), renewed_by_user: person(row.renewed_by) })),
        collected_payments: payments.map(fixed), collected_file_payments: filePayments.map((row) => ({ ...fixed(row), invoice: invoice(row.client_file_invoice_id) })),
      },
      costCenters: await this.lists.costCenters([custody.cost_center_id, ...expenses.map((row) => row.cost_center_id)]), accounts: await this.lists.accountNames(sql`t.account_type = 'expenses' and ${this.lists.taking}`), analyses,
    });
  }

  // The form

  private async inBranch(employee: bigint) { if (this.branch !== null && (await this.branchOf(employee)) !== this.branch) throw new Refused('لا يمكنك اختيار موظف خارج فرعك.'); }
  private async form(paying: boolean, isNew: boolean) {
    // The screen's pickers send '' where nothing is chosen, and a word chooses nothing.
    const sent = formBody();
    const picked = Object.fromEntries(['employee_id', 'client_id', 'client_file_id', 'cost_center_id'].map((name) => [name, /^[+-]?\d+(\.\d+)?$/.test(text(sent[name])) ? Math.trunc(Number(sent[name])) : null]));
    Object.assign(web().req.body as object, picked);
    const banks = (await this.ledger.linked(context().db, currentUser().tenantId, 'bank')).map((bank) => String(bank.id));
    const known: Check = (value, label) => (banks.includes(text(value)) ? null : `قيمة ${label} غير مدعومة.`);
    const method = text(sent.payment_method);
    const body = await validForm({
      amount: required(amount(0.01, ANY)), employee_id: required(wholeId(this.scope.chosen('users', sql`t.status = 'active' and (t.role is null or t.role not in ('client', 'partner'))`))), client_id: nullable(wholeId(this.scope.chosen('clients'))), client_file_id: nullable(wholeId(this.scope.chosen('client_files'))),
      cost_center_id: idIn(this.scope, 'cost_centers'), ...(isNew && { company_percentage: nullable(amount(0, 100)) }), payment_method: (paying ? required : nullable)(oneOf(...PAY_METHODS, 'other')), bank_account_id: (NON_CASH.includes(method) && banks.length > 1 ? required : nullable)(wholeId(known)),
      purpose: nullable(string()), notes: nullable(string()), ...(isNew && { given_at: nullable(date) }),
    });
    const employee = BigInt(text(body.employee_id));
    await this.inBranch(employee);
    const words = (name: string) => (body[name] === undefined ? {} : { [name]: body[name] as string | null });
    return {
      body, data: {
        amount: new Prisma.Decimal(text(body.amount)).toDecimalPlaces(2), employee_id: employee, branch_id: await this.branchOf(employee), client_id: idOf(body.client_id), client_file_id: idOf(body.client_file_id), cost_center_id: idOf(body.cost_center_id), ...words('payment_method'), ...words('purpose'), ...words('notes'),
        ...(body.bank_account_id !== undefined && { bank_account_id: idOf(body.bank_account_id) }), deduct_from_project: false,
      },
    };
  }
  /** What the books refuse is told on the screen that asked. */
  private async told(failure: string, work: () => Promise<unknown>) {
    try { return await work(); } catch (error) { if (error instanceof Rejected) return this.refused(`${failure}: ${error.message}`); throw error; }
  }

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const user = currentUser();
    const active = user.isAdmin || user.can('finance.custodies.activate_on_create');
    const { body, data } = await this.form(active, true);
    return this.told('فشل في إنشاء العهدة', async () => {
      const custody = await this.custodies.create({ ...data, ...(text(body.company_percentage) && { company_percentage: text(body.company_percentage) }), given_at: parseTime(body.given_at) ?? this.records.now() }, active);
      await accessChanged([custody.employee_id]);
      return this.web.redirect(`${HOME}/${custody.id}`, { success: !active ? 'تم إنشاء العهدة. ستُفعّل بعد موافقة أدمن النظام على صفحة العهدة.' : user.isAdmin ? 'تم إنشاء العهدة وتفعيلها تلقائياً (سوبر أدمن/أدمن). يمكنك تسجيل المصروفات فوراً.' : 'تم إنشاء العهدة وتفعيلها فوراً وفق صلاحيتك. يمكنك تسجيل المصروفات.' });
    });
  }

  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.open(id);
    if (DONE.includes(custody.status)) return this.refused('لا يمكن تعديل العهدة بعد الإغلاق أو التسوية.');
    const { data } = await this.form(custody.status === 'approved', false);
    return this.told('فشل في تحديث العهدة', async () => {
      const saved = await this.custodies.change(custody.id, async (work, now) => {
        if (DONE.includes(now.status)) return 'لا يمكن تعديل العهدة بعد الإغلاق أو التسوية.';
        if (Number(now.total_expenses) > Number(data.amount) + Number(now.collected_amount)) return null;
        const next = await this.custodies.save(work, now, data);
        if (next.status === 'approved' && (['amount', 'cost_center_id', 'client_id', 'payment_method', 'bank_account_id'] as const).some((name) => String(next[name]) !== String(now[name]))) await this.custodies.giveAgain(work, next);
        return next;
      });
      if (saved === null) return this.refused('المبلغ الجديد أقل من إجمالي المصروفات الحالية.', 'amount');
      if (typeof saved === 'string') return this.refused(saved);
      await accessChanged([custody.employee_id, saved.employee_id]);
      if (saved.employee_id !== custody.employee_id) await this.custodies.tellReassigned(saved);
      return this.web.redirect(`${HOME}/${id}`, { success: 'تم تحديث العهدة بنجاح.' });
    });
  }

  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.open(id);
    const wrong = await this.custodies.change(custody.id, async ({ tx }, now) => {
      if (Number(now.total_expenses) > 0.00001) return 'لا يمكن حذف العهدة بعد تسجيل مصروفات عليها.';
      if (await tx.journal_entries.count({ where: { reference_type: CUSTODY, reference_id: now.id, status: 'posted' } })) return 'لا يمكن حذف العهدة لأنها مرتبطة بقيد يومية مرحّل.';
      await tx.custodies.update({ where: { id: now.id }, data: { deleted_at: this.records.now(), updated_at: this.records.now() } });
      return null;
    });
    if (wrong) { web().session.flashErrors({ error: [wrong] }); return this.web.redirect(HOME); }
    return this.web.redirect(HOME, { success: 'تم حذف العهدة بنجاح.' });
  }

  // Approving

  /** Moves a custody on, unless someone else moved it first. */
  private async move(custody: custodies, from: string, wrong: string, failure: string, done: string, work: (work: Work, custody: custodies) => Promise<unknown>) {
    return this.told(failure, async () => ((await this.custodies.change(custody.id, async (own, now) => { if (now.status !== from) return false; await work(own, now); return true; })) ? this.web.back({ success: done }) : this.refused(wrong)));
  }

  @Post(':id/approve-accountant') @HttpCode(200) @RequirePermission(VIEW)
  async approveFirst(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.toDecide(id, 'ليس لديك صلاحية اعتماد أو رفض هذه العهدة في مرحلة المحاسب.');
    const [wrong, from, user] = ['لا يمكن الموافقة على هذه العهدة في حالتها الحالية', 'pending_accountant_approval', currentUser()];
    if (custody.status !== from) return this.refused(wrong);
    await validForm({ notes: nullable(string()) });
    const seen = { accountant_approved_by: user.id, accountant_approved_at: this.records.now() };
    return this.move(custody, from, wrong, 'فشل في اعتماد العهدة', user.isAdmin ? 'تم اعتماد العهدة بالكامل (محاسب وأدمن). يمكن الآن تسجيل المصروفات.' : 'تم اعتماد العهدة من المحاسب. في انتظار موافقة الأدمن.', async (work, now) => (user.isAdmin ? this.approve(work, now, seen) : this.custodies.save(work, now, { ...seen, status: 'pending_admin_approval' })));
  }
  private async approve(work: Work, custody: custodies, more: Prisma.custodiesUncheckedUpdateInput = {}) {
    if (!custody.payment_method) throw new ValidationError({ error: ['حدد طريقة الدفع من تعديل العهدة قبل اعتمادها'] });
    await this.custodies.activate(work, await this.custodies.save(work, custody, { ...more, status: 'approved', admin_approved_by: currentUser().id, admin_approved_at: this.records.now() }));
  }
  @Post(':id/approve-admin') @HttpCode(200) @RequirePermission(VIEW)
  async approveLast(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.toDecide(id);
    const [wrong, from] = ['لا يمكن الموافقة على هذه العهدة في حالتها الحالية', 'pending_admin_approval'];
    if (custody.status !== from) return this.refused(wrong);
    await validForm({ notes: nullable(string()) });
    return this.move(custody, from, wrong, 'فشل في اعتماد العهدة', 'تم اعتماد العهدة من الأدمن. يمكن الآن تسجيل المصروفات.', (work, now) => this.approve(work, now));
  }
  private async reject(custody: custodies, from: string, column: 'accountant_rejection_reason' | 'admin_rejection_reason', done: string) {
    const wrong = 'لا يمكن رفض هذه العهدة في حالتها الحالية';
    if (custody.status !== from) return this.refused(wrong);
    const { rejection_reason: reason } = await validForm({ rejection_reason: required(string(1000)) });
    return this.move(custody, from, wrong, 'فشل في رفض العهدة', done, (work, now) => this.custodies.save(work, now, { status: 'rejected', [column]: text(reason) }));
  }
  @Post(':id/reject-accountant') @HttpCode(200) @RequirePermission(VIEW)
  async rejectFirst(@Param('id') id: string, @Res() _res: Response) { return this.reject(await this.toDecide(id, 'ليس لديك صلاحية اعتماد أو رفض هذه العهدة في مرحلة المحاسب.'), 'pending_accountant_approval', 'accountant_rejection_reason', 'تم رفض العهدة من المحاسب.'); }
  @Post(':id/reject-admin') @HttpCode(200) @RequirePermission(VIEW)
  async rejectLast(@Param('id') id: string, @Res() _res: Response) { return this.reject(await this.toDecide(id), 'pending_admin_approval', 'admin_rejection_reason', 'تم رفض العهدة من الأدمن.'); }

  @Post(':id/close') @HttpCode(200) @RequirePermission(VIEW)
  async close(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.toDecide(id);
    const wrong = 'لا يمكن إغلاق العهدة. يجب أن تكون معتمدة.';
    if (custody.status !== 'approved') return this.refused(wrong);
    const waiting = await this.custodies.change(custody.id, async (work, now) => {
      if (now.status !== 'approved') return wrong;
      if (await work.tx.custody_expenses.count({ where: { custody_id: now.id, status: 'pending', deleted_at: null } })) return 'توجد مصروفات في انتظار الاعتماد. اعتمدها أو ارفضها أولاً.';
      await this.custodies.save(work, now, { status: 'closed' });
      return null;
    });
    return waiting ? this.refused(waiting) : this.web.back({ success: 'تم إغلاق العهدة.' });
  }

  /** Two different people sign. */
  @Post(':id/settle') @HttpCode(200) @RequirePermission(VIEW)
  async settle(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.toDecide(id);
    const wrong = 'يجب إغلاق العهدة أولاً قبل التسوية';
    if (custody.status !== 'closed') return this.refused(wrong);
    const { settlement_notes: notes } = await validForm({ settlement_notes: nullable(string()) });
    const user = currentUser();
    try {
      const refusal = await this.custodies.change(custody.id, async (work, now) => {
        if (now.status !== 'closed') return wrong;
        if (now.settled_by_accountant === null) { await this.custodies.save(work, now, { settled_by_accountant: user.id, settlement_notes: text(notes) || null, ...(now.settled_by_manager !== null && { status: 'settled', settled_at: this.records.now() }) }); if (now.settled_by_manager === null) return null; }
        else if (now.settled_by_accountant === user.id) return 'التسوية تحتاج موافقة مستخدم ثانٍ غير صاحب الموافقة الأولى.';
        else await this.custodies.save(work, now, { ...(now.settled_by_manager === null && { settled_by_manager: user.id, settlement_notes: text(notes) || now.settlement_notes }), status: 'settled', settled_at: this.records.now() });
        await this.custodies.settle(work, await work.tx.custodies.findUniqueOrThrow({ where: { id: now.id } }));
        return null;
      });
      return refusal ? this.refused(refusal) : this.web.back({ success: 'تم تسجيل موافقتك على التسوية.' });
    } catch (error) {
      if (error instanceof Rejected || error instanceof ValidationError) return this.refused(`فشل في ترحيل قيد التسوية: ${error instanceof ValidationError ? messageOf(error) : error.message}`);
      throw error;
    }
  }

  @Post(':id/renew') @HttpCode(200) @RequirePermission(VIEW, EDIT)
  async renew(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.open(id);
    const form = await validForm({ amount_added: nullable(amount(0, ANY)), notes: nullable(string(1000)) });
    const [added, now] = [float(form.amount_added), this.records.now()];
    return this.told('فشل في تسجيل التجديد', async () => {
      const done = await this.custodies.change(custody.id, async (work, row) => {
        if (DONE.includes(row.status)) return false;
        const renewal = await work.tx.custody_renewals.create({ data: { custody_id: row.id, tenant_id: row.tenant_id, renewed_at: now, amount_added: added, renewed_by: currentUser().id, notes: (form.notes as string | undefined) ?? null, created_at: now, updated_at: now } });
        await this.custodies.renewed(work, renewal.id);
        const saved = await this.custodies.save(work, row, { renewed_at: now, ...(added > 0 && { amount: round(Number(row.amount) + added) }) });
        if (added > 0 && saved.status === 'approved') await this.custodies.give(work, saved, added);
        return true;
      });
      return done ? this.web.back({ success: added > 0 ? `تم تجديد العهدة وزيادة مبلغها بمقدار ${pounds(added)} ج.م.` : 'تم تسجيل تجديد العهدة في السجل.' }) : this.refused('لا يمكن تجديد عهدة مغلقة أو مسواة.');
    });
  }

  // Expenses

  private async expense(custody: custodies, id: string): Promise<custody_expenses> {
    const row = await context().db.custody_expenses.findFirst({ where: { id: BigInt(id), deleted_at: null } });
    if (row?.custody_id !== custody.id) throw new NotFound(row ? NOT_FOUND_MESSAGE : '');
    return row;
  }
  /** Finance changes any; an employee only what they wrote themselves, while the custody is open. */
  private async row(id: string, expenseId: string) {
    const custody = await this.find(id);
    const user = currentUser();
    await this.mayOpen(custody);
    const expense = await this.expense(custody, expenseId);
    if (!user.can(EDIT) && !(custody.employee_id === user.id && expense.created_by === user.id && !DONE.includes(custody.status))) throw new Refused('لا يمكنك تعديل أو حذف هذا البند.');
    return { custody, expense };
  }
  private fields = (sent: Record<string, unknown>): Record<string, Rule> => ({
    type: required(oneOf(...Object.keys(TYPES))), account_id: nullable(wholeId(this.scope.chosen('chart_of_accounts', this.lists.taking))), analysis_id: nullable(wholeId(say('التحليل المختار لا يتبع الحساب', this.scope.chosen('account_analyses', sql`t.account_id = ${idOf(/^\d{1,18}$/.test(text(sent.account_id)) ? sent.account_id : 0)}`)))),
    // The column takes 255 letters, whatever the form allows.
    cost_center_id: idIn(this.scope, 'cost_centers'), expense_category: required(oneOf(...Object.keys(KINDS))), amount: required(amount(0.01, ANY)), description: required(both(string(1000), string(255))), expense_date: required(date), notes: nullable(string()), payment_method: required(oneOf(...PAY_METHODS, 'other')),
  });
  /** What waits for approval holds its amount. */
  private async tooMuch({ tx }: Work, custody: custodies, more: unknown, but = 0n) {
    const { _sum } = await tx.custody_expenses.aggregate({ where: { custody_id: custody.id, deleted_at: null, status: { not: 'rejected' }, id: { not: but } }, _sum: { amount: true } });
    return round(Number(_sum.amount ?? 0) + float(more)) > round(Number(custody.amount) + Number(custody.collected_amount));
  }
  private readonly passed = 'المبلغ يتجاوز المبلغ المتبقي في العهدة';
  @Post(':id/add-expense') @HttpCode(200) @RequirePermission(OWN_RULE)
  async addExpense(@Param('id') id: string, @Res() _res: Response) {
    const custody = await this.find(id);
    const user = currentUser();
    await this.mayOpen(custody);
    if (!user.can(EDIT) && !(custody.employee_id === user.id && custody.status === 'approved')) throw new Refused('لا يمكنك تسجيل صرف على هذه العهدة.');
    const closed = 'لا يمكن إضافة مصروفات. العهدة غير معتمدة بعد.';
    if (custody.status !== 'approved') return this.refused(closed);
    const billed = [true, 1, '1', 'true'].includes(formBody().create_gov_invoice as never);
    const asPaper = (check: Check) => (billed ? required(check) : nullable(check));
    const body = await validForm((sent) => ({
      ...this.fields(sent), project_id: nullable(both(integer, say('المشروع غير موجود.', this.scope.chosen('projects')))), client_id: nullable(both(integer, say('العميل غير موجود.', this.scope.chosen('clients')))),
      documents: nullable(list), ...eachOf(sent, 'documents', { '': () => nullable(every(file, maxKilobytes(MOST_KILOBYTES))) }),
      create_gov_invoice: nullable(flag), gov_entity: asPaper(string(255)), gov_invoice_number: upTo(100), gov_items: asPaper(every(list, atLeast(1))),
      ...eachOf(sent, 'gov_items', { description: () => upTo(500), quantity: () => nullable(amount(0, ANY)), rate: () => nullable(amount(0, ANY)) }),
      gov_tax_rate: nullable(amount(0, 100)), gov_currency: upTo(10), gov_status: nullable(oneOf('draft', 'submitted', 'approved', 'rejected', 'paid')), gov_invoice_date: nullable(date), gov_due_date: nullable(date), gov_description: upTo(2000), gov_notes: upTo(2000),
    }), { gov_entity: 'gov entity مطلوب في هذه الحالة.', gov_items: 'gov items مطلوب في هذه الحالة.' });
    const sent = Object.values((body.documents ?? {}) as Record<string, Upload | null>).filter((one) => one !== null);
    const wrong = await this.custodies.change(custody.id, async (work, now) => {
      if (now.status !== 'approved') return closed;
      if (await this.tooMuch(work, now, body.amount)) return this.passed;
      const { tx } = work;
      const key = (name: string) => (body[name] === undefined ? null : idOf(body[name]));
      const center = key('cost_center_id') ?? (await this.ledger.centerOfProject(tx, key('project_id'))) ?? (await this.ledger.centerOfClient(tx, key('client_id')));
      const spent = parseTime(body.expense_date)!;
      const row = await tx.custody_expenses.create({ data: this.papers.stamped({
        custody_id: now.id, type: text(body.type), expense_category: text(body.expense_category), amount: text(body.amount), description: text(body.description), expense_date: spent, notes: (body.notes as string | null | undefined) ?? null, payment_method: text(body.payment_method),
        cost_center_id: center, account_id: key('account_id'), analysis_id: key('analysis_id'), status: 'pending',
      }) });
      const more: Prisma.custody_expensesUncheckedUpdateInput = {};
      if (billed) more.government_invoice_id = await this.bill(work, now, row, body);
      const documents = [];
      for (const one of sent) {
        const path = await this.disk.keep(one, 'custody-documents', namedByKind(one));
        (work.undo ??= []).push(() => this.disk.remove(path));
        await tx.custody_documents.create({ data: { ...this.papers.own(), custody_id: now.id, custody_expense_id: row.id, type: 'invoice', file_path: path, file_name: one.name, mime_type: one.mime, file_size: one.size, uploaded_by: user.id, created_at: row.created_at, updated_at: row.created_at } });
        documents.push({ path, name: one.name, mime: one.mime });
      }
      if (documents.length) more.documents = documents;
      if (Object.keys(more).length) await tx.custody_expenses.update({ where: { id: row.id }, data: more });
      await this.custodies.count(work, now);
      return null;
    });
    return wrong ? this.refused(wrong) : this.web.back({ success: billed ? 'تم إضافة المصروف وإنشاء الفاتورة الحكومية بنجاح.' : 'تم إضافة المصروف وهو في انتظار اعتماد الحسابات.' });
  }
  /** The invoice of a government body that the expense paid. Without lines of its own it has one: the expense. */
  private async bill({ tx }: Work, custody: custodies, row: custody_expenses, body: Record<string, unknown>): Promise<bigint> {
    const words = (name: string) => (body[name] as string | null | undefined) ?? null;
    const sent = (Object.values(body.gov_items ?? {}) as Record<string, unknown>[]).filter((line) => ['description', 'quantity', 'rate'].some((name) => name in line));
    const items = (sent.length ? sent : [{ description: row.description } as Record<string, unknown>]).map((line) => {
      const [quantity, rate] = [float(line.quantity ?? 1), float(line.rate ?? body.amount)];
      return { description: text(line.description), quantity, rate, amount: quantity * rate };
    });
    const [subtotal, rate] = [sum(items.map((line) => line.amount)), float(body.gov_tax_rate)];
    const tax = round(subtotal * (rate / 100));
    const number = text(body.gov_invoice_number);
    const bill = await tx.government_invoices.create({ data: this.papers.stamped({
      invoice_number: number && number !== '0' ? number : await this.papers.nextNumber(tx, 'government_invoices', 'invoice_number', 'GOV-'), government_entity: text(body.gov_entity), items, subtotal: round(subtotal), tax_rate: rate, tax_amount: tax, total: round(subtotal + tax),
      currency: words('gov_currency') ?? 'EGP', status: words('gov_status') ?? 'draft', invoice_date: parseTime(body.gov_invoice_date) ?? row.expense_date, due_date: parseTime(body.gov_due_date), description: words('gov_description') ?? row.description, notes: words('gov_notes'),
      custody_id: custody.id, custody_expense_id: row.id, employee_id: custody.employee_id, source: 'custody',
    }) });
    return bill.id;
  }
  @Delete(':id/expenses/:expense') @RequirePermission(OWN_RULE)
  async dropExpense(@Param('id') id: string, @Param('expense') expenseId: string, @Res() _res: Response) {
    const { custody, expense } = await this.row(id, expenseId);
    const [done, posted] = ['لا يمكن حذف المصروفات بعد إغلاق أو تسوية العهدة.', 'لا يمكن حذف مصروف معتمد ومرحّل.'];
    const wrong = await this.custodies.change(custody.id, async (work, now) => {
      const row = await work.tx.custody_expenses.findUniqueOrThrow({ where: { id: expense.id } });
      if (DONE.includes(now.status)) return done;
      if (row.journal_entry_id) return posted;
      const papers = await work.tx.custody_documents.findMany({ where: { custody_expense_id: row.id } });
      await work.tx.custody_documents.deleteMany({ where: { custody_expense_id: row.id } });
      work.after.push(async () => { for (const paper of papers) await this.disk.remove(paper.file_path); });
      const at = this.records.now();
      await work.tx.custody_expenses.update({ where: { id: row.id }, data: { deleted_at: at, updated_at: at } });
      await this.custodies.count(work, now);
      return null;
    });
    return wrong ? this.refused(wrong) : this.web.back({ success: 'تم حذف المصروف بنجاح.' });
  }
  @Put(':id/expenses/:expense') @RequirePermission(OWN_RULE)
  async updateExpense(@Param('id') id: string, @Param('expense') expenseId: string, @Res() _res: Response) {
    const { custody, expense } = await this.row(id, expenseId);
    const [done, posted] = ['لا يمكن تعديل المصروفات بعد إغلاق أو تسوية العهدة.', 'لا يمكن تعديل مصروف معتمد ومرحّل.'];
    if (DONE.includes(custody.status)) return this.refused(done);
    if (expense.journal_entry_id) return this.refused(posted);
    const body = await validForm((sent) => this.fields(sent));
    const wrong = await this.custodies.change(custody.id, async (work, now) => {
      const row = await work.tx.custody_expenses.findUniqueOrThrow({ where: { id: expense.id } });
      if (DONE.includes(now.status)) return done;
      if (row.journal_entry_id || row.deleted_at) return posted;
      if (await this.tooMuch(work, now, body.amount, row.id)) return this.passed;
      const ids = Object.fromEntries((['account_id', 'analysis_id', 'cost_center_id'] as const).filter((name) => body[name] !== undefined).map((name) => [name, idOf(body[name])]));
      await work.tx.custody_expenses.update({ where: { id: row.id }, data: {
        ...ids, type: text(body.type), expense_category: text(body.expense_category), amount: text(body.amount), description: text(body.description), expense_date: parseTime(body.expense_date)!, ...(body.notes !== undefined && { notes: body.notes as string | null }), payment_method: text(body.payment_method),
        ...(row.status === 'rejected' && { status: 'pending', rejection_reason: null }), updated_at: this.records.now(),
      } });
      await this.custodies.count(work, now);
      return null;
    });
    return wrong ? this.refused(wrong) : this.web.back({ success: 'تم تحديث المصروف بنجاح.' });
  }

  private async review(id: string, expenseId: string, from: string, done: string, decide: (work: Work, custody: custodies, row: custody_expenses) => Promise<Prisma.custody_expensesUncheckedUpdateInput>) {
    const custody = await this.toDecide(id);
    const expense = await this.expense(custody, expenseId);
    try {
      const reviewed = await this.custodies.change(custody.id, async (work, now) => {
        const row = await work.tx.custody_expenses.findUniqueOrThrow({ where: { id: expense.id } });
        if (row.status !== from || row.deleted_at) return false;
        const at = this.records.now();
        await work.tx.custody_expenses.update({ where: { id: row.id }, data: { ...(await decide(work, now, row)), approved_by: currentUser().id, approved_at: at, updated_at: at } });
        await this.custodies.count(work, now);
        return true;
      });
      return reviewed ? this.web.back({ success: done }) : this.refused('تمت مراجعة هذا المصروف من قبل.');
    } catch (error) {
      if (error instanceof Rejected || error instanceof ValidationError) return this.refused(`فشل في مراجعة المصروف: ${error instanceof ValidationError ? messageOf(error) : error.message}`);
      throw error;
    }
  }
  @Post(':id/expenses/:expense/approve') @HttpCode(200) @RequirePermission(OWN_RULE)
  approveExpense(@Param('id') id: string, @Param('expense') expense: string, @Res() _res: Response) {
    return this.review(id, expense, 'pending', 'تم اعتماد المصروف وترحيل قيده.', async (work, custody, row) => ({ status: 'approved', journal_entry_id: await this.custodies.spend(work, custody, row) }));
  }
  @Post(':id/expenses/:expense/reject') @HttpCode(200) @RequirePermission(OWN_RULE)
  async rejectExpense(@Param('id') id: string, @Param('expense') expense: string, @Res() _res: Response) {
    await this.find(id);
    const { rejection_reason: reason } = await validForm({ rejection_reason: required(string(1000)) });
    return this.review(id, expense, 'pending', 'تم رفض المصروف.', () => Promise.resolve({ status: 'rejected', rejection_reason: text(reason).slice(0, 255) }));
  }
  @Post(':id/expenses/:expense/void') @HttpCode(200) @RequirePermission(OWN_RULE)
  async voidExpense(@Param('id') id: string, @Param('expense') expense: string, @Res() _res: Response) {
    if ((await this.find(id)).status !== 'approved') return this.refused('لا يمكن إلغاء مصروف من عهدة غير مفتوحة.');
    return this.review(id, expense, 'approved', 'تم إلغاء المصروف وعكس قيده.', async (work, _custody, row) => {
      await this.custodies.takeBack(work, row);
      return { status: 'rejected', rejection_reason: 'أُلغي بعد الاعتماد', journal_entry_id: null };
    });
  }
}
