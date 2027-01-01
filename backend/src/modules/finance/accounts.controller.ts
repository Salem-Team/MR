import { Controller, Delete, Get, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { account_analyses, audit_logs, chart_of_accounts, Prisma } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { Exports } from '../../common/exports.service';
import { amount, Check, filled, flag, formBody, integer, nullable, oneOf, required, sometimes, string, text, validForm } from '../../common/fields';
import { float, sum } from '../../common/numbers';
import { filtersOf, paginate } from '../../common/paginate';
import { Screen } from '../../web/screen';
import { NotFound } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { guideLines, guideTrades } from '../clients/boq-guide';
import { idOf } from '../clients/checks';
import { all } from '../clients/client-scope';
import { ClientRecords, Tx } from '../clients/records.service';
import { asked, askedNumber, flagged } from '../inventory/lookups';
import { LABELS, LOG_ACTIONS, shownLogs, typeLabel } from './account-log';
import { ANALYSIS_COLUMNS, COLUMNS, HELP } from './account-sheets';
import { AccountsImport } from './accounts-import.service';
import { ACCOUNT, ACCOUNT_TYPES, ChartService, defaultImpact, ownOrShared } from './chart.service';
import { inList } from './finance-scope';
import { LedgerService } from './ledger.service';
import { askedDay, FinanceLists } from './lists';
import { groupBy } from './money-reports';
import { money } from './report-files';

const { sql } = Prisma;
const [DASHBOARD, VIEW, EDIT] = ['finance.dashboard.view', 'finance.chart_of_accounts.view', 'finance.chart_of_accounts.edit'];
const HOME = '/finance/chart-of-accounts';
const BOQ_PARENT = 'تكلفة أعمال المقايسة';
const MOST_LOGGED = 10_000;
type Account = chart_of_accounts;
const squish = (value: string) => value.trim().replace(/\s+/gu, ' ');
const refuse = (field: string, message: string): never => { throw new ValidationError({ [field]: [message] }); };

/** The chart of accounts. */
@Controller('finance/chart-of-accounts')
@Screen('signed-in')
export class AccountsController {
  constructor(private readonly web: WebService, private readonly lists: FinanceLists, private readonly records: ClientRecords, private readonly chart: ChartService, private readonly ledger: LedgerService, private readonly exports: Exports, private readonly sheets: AccountsImport) {}
  private get scope() { return this.lists.scope; }
  private find = (id: string) => this.scope.find<Account>('chart_of_accounts', id);

  /** Accounts of other companies stay out of the log, and those deleted since stay in. */
  private logged = (action?: string) => all(sql`t.model_type = ${ACCOUNT}`, inList(sql`t.action`, action ? [action] : Object.keys(LOG_ACTIONS)), sql`exists (select 1 from chart_of_accounts a where a.id = t.model_id and ${this.scope.rows('chart_of_accounts', 'a', true)})`);

  @Get() @RequirePermission(DASHBOARD, VIEW)
  async index(@Res() _res: Response) {
    const { db } = context();
    const user = currentUser();
    const books = await this.lists.books();
    const [accounts, balances, branches] = [await books.allAccounts(), await books.accountBalances(), await this.scope.moneyBranches()];
    const byId = (name: string) => { const id = askedNumber(name); return accounts.find((account) => account.id === id) ?? null; };
    const period = await this.ledger.periodOf(db, new Date(books.today));
    return this.web.page('Finance/ChartOfAccounts/Index', {
      accounts: [...accounts].sort((a, b) => (a.account_code < b.account_code ? -1 : 1)).map((row) => ({
        id: row.id, account_code: row.account_code, account_name: row.account_name, account_type: row.account_type, parent_account_id: row.parent_account_id, branch_id: row.branch_id, description: row.description, is_active: row.is_active, accepts_costs: row.accepts_costs,
        activity_type: row.activity_type, activity_type_other: row.activity_type_other, cost_center_policy: row.cost_center_policy, analysis_type: row.analysis_type, statement_impact: row.statement_impact, opening_balance: Number(row.opening_balance),
        balance: balances.get(row.id)?.balance ?? 0,
        // The branch of a treasury or bank comes from its own screen, and is not changed here.
        effective_branch_id: branches.get(row.id) ?? row.branch_id,
      })),
      detail: async () => {
        const chosen = byId('account');
        if (!chosen) return null;
        const logs = await db.$queryRaw<audit_logs[]>`select t.* from audit_logs t where ${this.logged()} and t.model_id = ${chosen.id} order by t.id desc limit 5`;
        return { id: chosen.id, ...balances.get(chosen.id), subledger: await books.subledger(chosen), analyses: await books.analyses(chosen), log: await shownLogs(this.scope, logs) };
      },
      suggestedCode: async () => {
        const parent = byId('under');
        const type = parent?.account_type ?? asked('type');
        return ACCOUNT_TYPES.includes(type) ? this.chart.suggest(db, type, parent) : null;
      },
      period: period && { period_name: period.period_name, status: period.status },
      trashCount: async () => {
        if (!user.can('finance.chart_of_accounts.delete')) return 0;
        const [row] = await db.$queryRaw<{ n: bigint }[]>`select count(*) as n from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't', true)} and t.deleted_at is not null and ${this.scope.limit('chart_of_accounts', this.scope.locked(), 't')}`;
        return Number(row!.n);
      },
      boqTrades: [...(await guideTrades()).keys()], importPreview: () => web().session.get('accounts_import'), canLedger: user.can('finance.reports.view'), can: this.lists.can('chart_of_accounts'),
    });
  }

  @Get('log') @RequirePermission(DASHBOARD, VIEW)
  async log(@Res() _res: Response) {
    const { db } = context();
    const { req } = web();
    const [account, action, from, to] = [askedNumber('account'), asked('action'), askedDay('start_date'), askedDay('end_date')];
    const where = all(
      this.logged(action in LOG_ACTIONS ? action : undefined),
      account ? sql`t.model_id = ${account}` : sql`true`, from ? sql`t.created_at::date >= ${from}::date` : sql`true`, to ? sql`t.created_at::date <= ${to}::date` : sql`true`,
    );
    if (asked('format')) {
      await this.exports.format(nullable, 'xlsx');
      const logs = await db.$queryRaw<audit_logs[]>`select t.* from audit_logs t where ${where} order by t.id desc limit ${MOST_LOGGED + 1}`;
      if (logs.length > MOST_LOGGED) return this.web.back({ error: `السجل أكبر من ${MOST_LOGGED} عملية، حدد فترة أقصر` });
      return this.exports.table('سجل دليل الحسابات', `chart_of_accounts_log_${this.lists.today()}`, ['الوقت', 'المستخدم', 'العملية', 'الحساب', 'البيان', 'الحقل', 'قبل', 'بعد'], (await shownLogs(this.scope, logs)).flatMap((log) => (log.changes.length ? log.changes : [{ label: '', old: '', new: '' }]).map((change) => [log.at, log.user, log.action_label, log.account, log.note, change.label, change.old, change.new])));
    }
    const { rows, total } = await this.lists.page<audit_logs>('audit_logs', where, sql`t.id desc`, 50);
    return this.web.page('Finance/ChartOfAccounts/Log', {
      logs: paginate(req, await shownLogs(this.scope, rows), total, 50), filters: filtersOf(req, ['account', 'action', 'start_date', 'end_date']), actions: LOG_ACTIONS,
      accounts: await db.$queryRaw<object[]>`select t.id, t.account_code, t.account_name from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't', true)} order by t.account_code, t.id`,
    });
  }

  /** The chart in the order of its tree, in the columns it is read back from, or as a paper. */
  @Get('export') @RequirePermission(DASHBOARD, VIEW)
  async export(@Res() _res: Response) {
    const format = await this.exports.format(required);
    const { db } = context();
    const books = await this.lists.books();
    const chart = [...(await books.allAccounts())].sort((a, b) => (a.account_code < b.account_code ? -1 : 1));
    const byId = new Map(chart.map((row) => [row.id, row]));
    // An account whose parent is gone, or is of another type, stands on its own, as on the screen.
    const under = groupBy(chart, (row) => (row.parent_account_id !== null && byId.get(row.parent_account_id)?.account_type === row.account_type ? row.parent_account_id : null));
    const tree: { row: (typeof chart)[number]; depth: number }[] = [];
    const walk = (id: bigint | null, depth: number) => { for (const row of under.get(id) ?? []) { tree.push({ row, depth }); walk(row.id, depth + 1); } };
    walk(null, 0);
    tree.sort((a, b) => ACCOUNT_TYPES.indexOf(a.row.account_type) - ACCOUNT_TYPES.indexOf(b.row.account_type));
    // Its own balance on its own side, without those under it, so that none is added twice.
    const balances = await books.accountBalances();
    const sides = ({ id, account_type: type }: (typeof chart)[number]) => { const net = (['assets', 'expenses'].includes(type) ? 1 : -1) * (balances.get(id)?.balance ?? 0); return [Math.max(net, 0), Math.max(-net, 0)] as const; };
    const [name, today] = [`chart_of_accounts_${books.today}`, books.today];
    if (format === 'pdf') {
      const total = (side: 0 | 1) => money(sum(tree.map(({ row }) => sides(row)[side])));
      return this.exports.table('دليل الحسابات', name, ['رقم الحساب', 'اسم الحساب', 'النوع', 'مدين', 'دائن'], [
        ...tree.map(({ row, depth }) => [row.account_code, '— '.repeat(depth) + row.account_name, typeLabel(row.account_type), ...sides(row).map((amount) => (amount ? money(amount) : ''))]), ['الإجمالي', '', '', total(0), total(1)],
      ], { التاريخ: today }, { landscape: false });
    }
    const branches = new Map((await db.$queryRaw<{ id: bigint; name: string }[]>`select t.id, t.name from branches t where ${this.scope.rows('branches', 't')}`).map((row) => [row.id, row.name]));
    const cell = (row: (typeof chart)[number], field: keyof typeof COLUMNS) => {
      if (field === 'parent_code') return byId.get(row.parent_account_id ?? 0n)?.account_code;
      if (field === 'branch') return branches.get(row.branch_id ?? 0n);
      const value = row[field];
      return LABELS[field] ? LABELS[field][typeof value === 'boolean' ? Number(value) : String(value)] : field === 'opening_balance' ? Number(value) : value;
    };
    const analyses = await db.$queryRaw<{ code: string; general: string; special: string | null }[]>`
      select a.account_code as code, coalesce(p.name, t.name) as general, case when p.id is not null then t.name end as special from account_analyses t join chart_of_accounts a on a.id = t.account_id and ${this.scope.rows('chart_of_accounts', 'a')}
      left join account_analyses p on p.id = t.parent_id and ${this.scope.rows('account_analyses', 'p')} where ${this.scope.rows('account_analyses', 't')} order by a.account_code, coalesce(p.name, t.name) collate "C", coalesce(case when p.id is not null then t.name end, '') collate "C"`;
    return this.exports.sheets(name, [
      { title: 'دليل الحسابات', written: true, columns: [...Object.values(COLUMNS), 'مدين (للعرض)', 'دائن (للعرض)'], rows: tree.map(({ row }) => [...(Object.keys(COLUMNS) as (keyof typeof COLUMNS)[]).map((field) => cell(row, field)), ...sides(row)]) },
      { title: 'التحليلات', written: true, columns: Object.values(ANALYSIS_COLUMNS), rows: analyses.map((row) => [row.code, row.general, row.special]) },
    ]);
  }

  @Get('import/template') @RequirePermission(DASHBOARD, 'finance.chart_of_accounts.create')
  template(@Res() _res: Response) {
    return this.exports.template('chart_of_accounts_template', [['نموذج دليل الحسابات', Object.values(COLUMNS)], ['التحليلات', Object.values(ANALYSIS_COLUMNS)]], 'تعليمات دليل الحسابات', HELP);
  }
  /** First what would change, then, once confirmed, the change itself. */
  @Post('import') @RequirePermission(DASHBOARD, 'finance.chart_of_accounts.create')
  async import(@Res() _res: Response) {
    await this.scope.mayWrite();
    const { confirmed, ...result } = await this.sheets.run();
    if (!confirmed) return this.web.back({ accounts_import: result });
    return this.web.redirect(HOME, { success: `تم الاستيراد: ${result.added} حساب جديد، ${result.updated} حساب معدّل، ${result.analyses} تحليل جديد` });
  }

  @Get('create') @RequirePermission(DASHBOARD, VIEW, 'finance.chart_of_accounts.create')
  create(@Res() _res: Response) { return this.web.redirect(`${HOME}?form=new`); }
  @Get(':id/edit') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async edit(@Res() _res: Response, @Param('id') id: string) { return this.web.redirect(`${HOME}?account=${(await this.find(id)).id}&form=edit`); }

  @Get(':id') @RequirePermission(DASHBOARD, VIEW)
  async show(@Res() _res: Response, @Param('id') id: string) {
    const { db } = context();
    const account = await this.find(id);
    const [parent] = account.parent_account_id === null ? [] : await db.$queryRaw<Pick<Account, 'account_name'>[]>`select t.account_name from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't')} and t.id = ${account.parent_account_id}`;
    const lines = sql`from journal_entry_lines l join journal_entries e on e.id = l.journal_entry_id where l.account_id = ${account.id} and (e.tenant_id is null or e.tenant_id = ${account.tenant_id ?? currentUser().tenantId}) and ${this.scope.limit('journal_entries', this.scope.locked(), 'e')}`;
    const recent = await db.$queryRaw<{ id: bigint; description: string | null; debit_amount: Prisma.Decimal; credit_amount: Prisma.Decimal; entry: bigint; number: string; day: Date }[]>`
      select l.id, l.description, l.debit_amount, l.credit_amount, e.id as entry, e.entry_number as number, e.entry_date as day ${lines} order by l.created_at desc nulls last, l.id desc limit 10`;
    const [sums] = await db.$queryRaw<{ debit: Prisma.Decimal | null; credit: Prisma.Decimal | null }[]>`select sum(l.debit_amount) as debit, sum(l.credit_amount) as credit ${lines}`;
    return this.web.page('Finance/ChartOfAccounts/Show', {
      account: {
        id: account.id, account_code: account.account_code, account_name: account.account_name, account_type: account.account_type, account_type_label: typeLabel(account.account_type), parent_account_id: account.parent_account_id, parent_account_name: parent?.account_name ?? null,
        description: account.description, opening_balance: float(account.opening_balance), current_balance: float(account.current_balance), is_active: account.is_active, normal_balance: account.normal_balance, accepts_costs: account.accepts_costs,
        activity_type: account.activity_type, activity_type_other: account.activity_type_other, cost_center_policy: account.cost_center_policy, analysis_type: account.analysis_type, statement_impact: account.statement_impact,
      },
      recentTransactions: recent.map((line) => ({
        id: line.id, description: line.description, debit_amount: float(line.debit_amount), credit_amount: float(line.credit_amount), journal_entry: { id: line.entry, entry_number: line.number, entry_date: dayText(line.day) },
      })),
      balanceSummary: { opening_balance: account.opening_balance.toFixed(2), total_debits: sums!.debit?.toFixed(2) ?? 0, total_credits: sums!.credit?.toFixed(2) ?? 0, current_balance: account.current_balance.toFixed(2) },
    });
  }

  @Post() @RequirePermission(DASHBOARD, VIEW, 'finance.chart_of_accounts.create')
  async store(@Res() _res: Response) {
    await this.scope.mayWrite();
    const form = await this.form(null);
    const saved = await this.records.transaction(async (work) => {
      const parent = form.parent_account_id ? await work.tx.chart_of_accounts.findUnique({ where: { id: form.parent_account_id } }) : null;
      const opening = form.opening_balance ?? 0;
      return this.chart.create(work, {
        ...form, tenant_id: currentUser().tenantId, account_code: form.account_code ?? (await this.chart.suggest(work.tx, form.account_type, parent)), opening_balance: opening, current_balance: opening,
      });
    });
    return this.web.redirect(`${HOME}?account=${saved.id}`, { success: 'تم إنشاء الحساب بنجاح' });
  }

  @Put(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  async update(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.find(id);
    await this.scope.mayWrite(account);
    const { account_code: code, ...form } = await this.form(account);
    await this.records.transaction(async (work) => this.chart.update(work, await this.hold(work.tx, account), { ...form, ...(code !== null && { account_code: code }) }));
    return this.web.redirect(`${HOME}?account=${account.id}`, { success: 'تم تحديث الحساب بنجاح' });
  }
  @Patch(':id') @RequirePermission(DASHBOARD, VIEW, EDIT)
  patch(@Res() res: Response, @Param('id') id: string) { return this.update(res, id); }

  /** The account as it stands once no entry is moving it. */
  private async hold(tx: Tx, { id }: Account): Promise<Account> {
    await tx.$queryRaw`select id from chart_of_accounts where id = ${id} for update`;
    return tx.chart_of_accounts.findUniqueOrThrow({ where: { id } });
  }

  /** Dragged to another place in the tree. */
  @Patch(':id/parent') @RequirePermission(DASHBOARD, EDIT)
  async move(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.find(id);
    await this.scope.mayWrite(account);
    const parentId = idOf((await validForm({ parent_account_id: nullable(integer, this.scope.chosen('chart_of_accounts')) })).parent_account_id);
    const error = await this.chart.parentError(account, parentId, account.account_type);
    if (error) refuse('parent_account_id', error);
    await this.records.transaction(async (work) => this.chart.update(work, await this.hold(work.tx, account), { parent_account_id: parentId }, 'نقل بالسحب في الشجرة'));
    return this.web.back({ success: `تم نقل حساب ${account.account_name}` });
  }

  @Delete(':id') @RequirePermission(DASHBOARD, VIEW, 'finance.chart_of_accounts.delete')
  async destroy(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.find(id);
    await this.scope.mayWrite(account);
    const reason = await this.chart.deletionBlocker(account);
    if (reason) return this.web.back({ error: reason });
    await this.records.transaction(async (work) => {
      const now = this.records.now();
      await work.tx.chart_of_accounts.update({ where: { id: account.id }, data: { deleted_at: now, updated_at: now } });
      this.chart.log(work, account, 'deleted');
    });
    return this.web.redirect(account.parent_account_id ? `${HOME}?account=${account.parent_account_id}` : HOME, { success: 'تم نقل الحساب إلى سلة المحذوفات، ويمكن استعادته منها' });
  }

  private async form(account: Account | null) {
    const { db } = context();
    const sent = formBody();
    const { chosen } = this.scope;
    // An account takes the type of the one above it when none is given.
    if (!sent.account_type && /^\d{1,18}$/.test(text(sent.parent_account_id))) {
      const [parent] = await db.$queryRaw<Pick<Account, 'account_type'>[]>`select t.account_type from chart_of_accounts t where ${this.scope.rows('chart_of_accounts', 't')} and t.id = ${BigInt(text(sent.parent_account_id))}`;
      if (parent) (web().req.body as Record<string, unknown>).account_type = parent.account_type;
    }
    const type = text(formBody().account_type);
    // Unique in the whole database, deleted accounts included.
    const free: Check = async (value, label) => ((await db.chart_of_accounts.count({ where: { account_code: text(value), ...(account && { id: { not: account.id } }) } })) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const body = await validForm({
      account_code: (account ? required : nullable)(string(20), free), account_name: required(string(255)), account_type: required(oneOf(...ACCOUNT_TYPES)), parent_account_id: nullable(chosen('chart_of_accounts')), branch_id: nullable(chosen('branches')), description: nullable(string()),
      opening_balance: (account ? filled : nullable)(amount(0, 9_999_999_999_999)), is_active: sometimes(flag), accepts_costs: sometimes(flag), activity_type: filled(oneOf('operating', 'investing', 'financing', 'other')),
      activity_type_other: (sent.activity_type === 'other' ? required : nullable)(string(100)), cost_center_policy: filled(oneOf('required', 'not_accepted', 'optional')), analysis_type: filled(oneOf('general', 'special')),
      statement_impact: filled(oneOf(defaultImpact(type), 'cash_flow', 'equity_changes')),
    }, { activity_type_other: 'activity type other مطلوب في هذه الحالة.' });
    const word = (name: string) => (name in body ? { [name]: body[name] === null ? null : text(body[name]) } : {});
    const id = (name: string) => (name in body ? { [name]: idOf(body[name]) } : {});
    const yes = (name: string) => (name in body ? { [name]: flagged(body[name]) } : {});

    const parentId = idOf(body.parent_account_id);
    const parentError = account ? null : await this.chart.parentError(null, parentId, type);
    const errors: Record<string, string[]> = account ? await this.chart.changeErrors(account, { type, parentId, active: flagged(body.is_active, true) }) : parentError ? { parent_account_id: [parentError] } : {};
    if (Object.keys(errors).length) throw new ValidationError(errors);
    return {
      account_code: body.account_code ? text(body.account_code) : null, account_name: text(body.account_name), account_type: type,
      ...id('parent_account_id'), ...id('branch_id'), ...word('description'), ...word('activity_type'), ...word('activity_type_other'), ...word('cost_center_policy'), ...word('analysis_type'), ...word('statement_impact'),
      ...yes('is_active'), ...yes('accepts_costs'), ...((body.opening_balance ?? null) !== null && { opening_balance: Number(body.opening_balance) }),
    } as { account_code: string | null; account_name: string; account_type: string; parent_account_id?: bigint | null; opening_balance?: number };
  }

  // Analyses: a general one, with special ones under it

  private async analysis(account: Account, id: string): Promise<account_analyses> {
    const row = await this.scope.find<account_analyses>('account_analyses', id);
    if (row.account_id !== account.id) throw new NotFound(NOT_FOUND_MESSAGE);
    return row;
  }
  private async label(row: Pick<account_analyses, 'name' | 'parent_id'>, tx: Tx = context().db) {
    const parent = row.parent_id === null ? null : await tx.account_analyses.findUnique({ where: { id: row.parent_id } });
    return parent ? `${parent.name} › ${row.name}` : row.name;
  }
  private async analysisForm(account: Account, row: account_analyses | null) {
    const { db } = context();
    const body = await validForm({ name: required(string(150)), parent_id: nullable(integer) });
    const [name, parentId] = [squish(text(body.name)), idOf(body.parent_id)];
    // A special one stands under a general one of the same account, and nothing stands under a special one.
    if (parentId && !(await db.account_analyses.count({ where: { id: parentId, account_id: account.id, parent_id: null } }))) refuse('name', 'التحليل العام المختار لا يتبع هذا الحساب');
    if (parentId && row && (parentId === row.id || (await db.account_analyses.count({ where: { parent_id: row.id } })))) refuse('name', 'تحليل عام تحته تحليلات خاصة لا يصبح خاصاً');
    if (await db.account_analyses.count({ where: { account_id: account.id, parent_id: parentId, name, ...(row && { id: { not: row.id } }) } })) refuse('name', 'يوجد تحليل بنفس الاسم');
    return { name, parent_id: parentId };
  }

  @Post(':id/analyses') @RequirePermission(DASHBOARD, EDIT)
  async addAnalysis(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.find(id);
    await this.scope.mayWrite(account);
    const data = await this.analysisForm(account, null);
    const now = this.records.now();
    await this.records.transaction(async (work) => {
      const row = await work.tx.account_analyses.create({ data: { ...data, tenant_id: account.tenant_id ?? currentUser().tenantId, account_id: account.id, created_at: now, updated_at: now } });
      this.chart.log(work, account, 'analysis', null, null, `إضافة تحليل: ${await this.label(row, work.tx)}`);
    });
    return this.web.back({ success: 'تم إضافة التحليل' });
  }

  /** Adds the lines of an account of the bill of quantities' guide as general analyses, with each kind of expense under every one. Returns how many were not there. */
  private async addGuide(tx: Tx, account: Account, lines: string[]): Promise<number> {
    const now = this.records.now();
    const short = (words: string[]) => [...new Set(words.map((word) => [...squish(word)].slice(0, 150).join('').trimEnd()))].filter(Boolean);
    const [names, types] = [short(lines), short(await guideLines('expense_types'))];
    const old = await tx.account_analyses.findMany({ where: { account_id: account.id }, select: { id: true, name: true, parent_id: true } });
    const own = { tenant_id: account.tenant_id ?? currentUser().tenantId, account_id: account.id, created_at: now, updated_at: now };
    const general = new Map(old.filter((row) => row.parent_id === null).map((row) => [row.name, row.id]));
    const added = await tx.account_analyses.createManyAndReturn({ data: names.filter((name) => !general.has(name)).map((name) => ({ ...own, name })), select: { id: true, name: true } });
    for (const row of added) general.set(row.name, row.id);
    const under = new Set(old.map((row) => `${row.parent_id} ${row.name}`));
    const { count } = await tx.account_analyses.createMany({ data: names.flatMap((name) => types.map((type) => ({ ...own, parent_id: general.get(name)!, name: type }))).filter((row) => !under.has(`${row.parent_id} ${row.name}`)) });
    return added.length + count;
  }
  /** What the bill of quantities' guide says under one of its accounts, as analyses of this one. */
  @Post(':id/analyses/from-boq') @RequirePermission(DASHBOARD, EDIT)
  async analysesFromBoq(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.find(id);
    await this.scope.mayWrite(account);
    const trades = await guideTrades();
    const trade = text((await validForm({ trade: required(oneOf(...trades.keys())) })).trade);
    const added = await this.records.transaction(async (work) => {
      const count = await this.addGuide(work.tx, account, trades.get(trade)!);
      if (count) this.chart.log(work, account, 'analysis', null, null, `إضافة ${count} تحليل من المقايسة: ${trade}`);
      return count;
    });
    return this.web.back({ success: added ? `تم إضافة ${added} تحليل من المقايسة` : 'بنود هذا الحساب مضافة من قبل' });
  }
  /** An expense account for each account of the guide, with its analyses. One of the same name is used, not made twice. */
  @Post('boq-accounts') @RequirePermission(DASHBOARD, 'finance.chart_of_accounts.create', EDIT)
  async accountsFromBoq(@Res() _res: Response) {
    await this.scope.mayWrite();
    const trades = await guideTrades();
    // The same account is written in more than one way.
    const key = (name: string) => squish(name).replace(/[أإآ]/g, 'ا').replace(/^اعمال /, '').replace(/^ال/, '');
    const made = await this.records.transaction(async (work) => {
      const { tx } = work;
      const old = new Map((await tx.chart_of_accounts.findMany({ where: { account_type: 'expenses', deleted_at: null, ...ownOrShared() }, orderBy: { id: 'asc' } })).map((row) => [key(row.account_name), row]));
      const used = new Set((await tx.chart_of_accounts.findMany({ select: { account_code: true } })).map((row) => row.account_code));
      let [code, accounts, analyses] = [5700, 0, 0];
      const create = (name: string, parent?: Account) => {
        while (used.has(String(code))) code++;
        return this.chart.create(work, { account_code: String(code++), account_name: name, account_type: 'expenses', activity_type: 'operating', tenant_id: currentUser().tenantId, ...(parent && { parent_account_id: parent.id }) });
      };
      let parent: Account | undefined;
      for (const [trade, lines] of trades) {
        let account = old.get(key(trade));
        if (!account) {
          parent ??= old.get(key(BOQ_PARENT)) ?? (await create(BOQ_PARENT));
          account = await create(trade, parent);
          old.set(key(trade), account);
          accounts++;
        }
        analyses += await this.addGuide(tx, account, lines);
      }
      return { accounts, analyses };
    });
    return this.web.back({ success: made.accounts || made.analyses ? `تم إنشاء ${made.accounts} حساب و${made.analyses} تحليل من المقايسة` : 'حسابات المقايسة موجودة من قبل' });
  }

  /** Another name, or a special one dragged under another general one. Its movements go with it. */
  @Patch(':id/analyses/:analysis') @RequirePermission(DASHBOARD, EDIT)
  async changeAnalysis(@Res() _res: Response, @Param('id') id: string, @Param('analysis') analysisId: string) {
    const account = await this.find(id);
    const row = await this.analysis(account, analysisId);
    await this.scope.mayWrite(row);
    const data = await this.analysisForm(account, row);
    await this.records.transaction(async (work) => {
      const saved = await work.tx.account_analyses.update({ where: { id: row.id }, data: { ...data, updated_at: this.records.now() } });
      this.chart.log(work, account, 'analysis', null, null, `تعديل تحليل: ${await this.label(row, work.tx)} ← ${await this.label(saved, work.tx)}`);
    });
    return this.web.back({ success: 'تم تعديل التحليل' });
  }

  @Delete(':id/analyses/:analysis') @RequirePermission(DASHBOARD, EDIT)
  async removeAnalysis(@Res() _res: Response, @Param('id') id: string, @Param('analysis') analysisId: string) {
    const account = await this.find(id);
    const row = await this.analysis(account, analysisId);
    await this.scope.mayWrite(row);
    // Read from the tables themselves: a deleted paper still names its analysis.
    const [found] = await context().db.$queryRaw<{ used: boolean }[]>`with own as (select id from account_analyses where id = ${row.id} or parent_id = ${row.id})
      select exists (select 1 from journal_entry_lines where analysis_id in (select id from own)) or exists (select 1 from expenses where analysis_id in (select id from own)) or exists (select 1 from custody_expenses where analysis_id in (select id from own)) as used`;
    if (found!.used) refuse('analysis', 'التحليل مستخدم في حركات ولا يمكن حذفه');
    const label = await this.label(row);
    await this.records.transaction(async (work) => {
      await work.tx.account_analyses.delete({ where: { id: row.id } });
      this.chart.log(work, account, 'analysis', null, null, `حذف تحليل: ${label}`);
    });
    return this.web.back({ success: 'تم حذف التحليل' });
  }
}
