import { createHash, createHmac, timingSafeEqual } from 'node:crypto';
import { Controller, Delete, Get, Inject, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { clients, contracts, Prisma, projects, tasks, users } from '@prisma/client';
import { hash } from 'bcrypt';
import { isEmail } from 'class-validator';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { ApiError, NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { amount, Check, date, every, exists, formBody, integer, nullable, oneOf, parseDay, required, Rule, sometimes, string, text, validForm, wrongFields } from '../../common/fields';
import { float } from '../../common/numbers';
import { pageOf, paginate } from '../../common/paginate';
import { servedAs } from '../../common/uploads';
import { ENV, Env } from '../../config/env';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { ClientFormReader } from '../clients/client-form.service';
import { ClientLists } from '../clients/client-lists.service';
import { ClientRemoval } from '../clients/client-removal.service';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { JourneyService } from '../clients/journey.service';
import { ClientRecords } from '../clients/records.service';
import { CUSTODY_STATUSES } from '../finance/custodies.controller';
import { EmployeesService } from '../hr/employees.service';
import { PROTECTED_EMAIL } from '../hr/employees.controller';
import { contains } from '../inventory/lookups';
import { countTitle, titleChanged, titleRole } from '../roles/job-titles';
import { RolesService } from '../roles/roles.service';
import { ContractForms } from '../work/contract-form.service';
import { Contracts } from '../work/contracts.service';
import { CONTRACT_STATUSES, PROJECT_STATUSES, TASK_STATUSES } from '../work/labels';
import { ProjectAttachments } from '../work/project-attachments.service';
import { ProjectForms } from '../work/project-form.service';
import { hidesBudget, Projects } from '../work/projects.service';
import { sentTask, taskForm } from '../work/tasks.controller';
import { Tasks } from '../work/tasks.service';

const { sql, join } = Prisma;
const SECRET = ['password', 'portal_password_recoverable', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'salary', 'payroll_custom_json', 'social_insurable_wage', 'boq_document'];
/** Kept without a time. The other days come with midnight, as Laravel sends them. */
const DAYS = ['start_date', 'end_date', 'due_date', 'completed_at', 'renewal_reminder_date', 'social_insurance_start_date', 'medical_insurance_start_date'];
const isEmpty = (value: unknown) => value !== null && typeof value === 'object' && Object.getPrototypeOf(value) === Object.prototype && !Object.keys(value).length;
/** A whole row the way Laravel's models write it. */
const whole = (row: object): Record<string, unknown> => Object.fromEntries(Object.entries(row).filter(([key]) => !SECRET.includes(key)).map(([key, value]: [string, unknown]) => [
  key, value instanceof Prisma.Decimal ? value.toFixed(2) : value instanceof Date && DAYS.includes(key) ? dayText(value) : isEmpty(value) ? [] : value,
]));
const shownUser = (row: users) => ({ ...whole(row), areas: row.areas ?? [] });
/** Someone named inside another record: all about them only for those who may open employees. */
const person = (row: users | null | undefined) => row && (currentUser().can('hr.employees.view') ? shownUser(row) : { id: row.id, name: row.name, email: row.email });
const named = (row: { id: bigint; name: string } | null | undefined) => (row ? { id: row.id, name: row.name } : null);
const company = () => { const { tenantId } = currentUser(); return tenantId === null ? {} : { tenant_id: tenantId }; };

/** What may not be done is answered in one way, whatever the reason. */
async function allowed<T>(work: () => Promise<T>): Promise<T> {
  try { return await work(); } catch (error) {
    if (error instanceof Denied || error instanceof Refused) throw new ApiError(403, 'Unauthorized');
    throw error;
  }
}
/** The filters of a list, from its address. */
async function filters(rules: Record<string, Rule>) {
  const { query } = web().req;
  const sent = Object.fromEntries(Object.entries(query).map(([key, value]) => [key, typeof value === 'string' ? value.trim() || null : value]));
  const errors = await wrongFields(sent, { search: nullable(string(255)), ...rules, per_page: sometimes(integer, amount(1, 100)) });
  if (Object.keys(errors).length) throw new ValidationError(errors);
  return { sent, search: text(sent.search), status: text(sent.status), size: text(sent.per_page) ? Number(sent.per_page) : 15 };
}
/** One page of a table, newest first. */
async function page<T extends { id: bigint }>(table: string, where: Sql, size: number, dress: (rows: T[]) => Promise<object[]> | object[]) {
  const { db } = context();
  const { req } = web();
  const from = Prisma.raw(table);
  const [[{ total }], rows] = await Promise.all([
    db.$queryRaw<[{ total: number }]>`select count(*)::int total from ${from} where ${where}`, db.$queryRaw<{ id: bigint }[]>`select id from ${from} where ${where} order by created_at desc, id desc limit ${size} offset ${(pageOf(req) - 1) * size}`,
  ]);
  const ids = rows.map((row) => row.id);
  const found = (ids.length ? await (db[table as 'clients'] as unknown as { findMany(by: object): Promise<T[]> }).findMany({ where: { id: { in: ids } } }) : []).sort((a, b) => ids.indexOf(a.id) - ids.indexOf(b.id));
  return paginate(req, await dress(found), total, size);
}

@Controller('api/v1/branches')
export class ApiBranchController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope) {}

  @Get(':id') @RequirePermission('branches.view')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const { db } = this.prisma;
    const branch = await db.branches.findFirst({ where: { id: BigInt(id) } });
    if (!branch) throw new NotFound();
    const { branchScope } = currentUser();
    if (branchScope !== null && branchScope !== branch.id) throw new ApiError(403, 'Unauthorized');
    const where = { branch_id: branch.id };
    const [manager, people, clients, custodies, spent] = await Promise.all([
      branch.manager_id === null ? null : db.users.findFirst({ where: { id: branch.manager_id } }), db.users.count({ where }),
      context().db.$queryRaw<object[]>`select clients.id, clients.branch_id, clients.name, clients.company, clients.email, clients.status from clients where clients.branch_id = ${branch.id} and ${await this.scope.base()} order by clients.id`,
      db.custodies.findMany({ where, orderBy: { id: 'asc' } }),
      context().db.$queryRaw<{ id: bigint; fees: unknown; expenses: unknown }[]>`select e.custody_id as id, sum(e.amount) filter (where e.type = 'fees') as fees, sum(e.amount) filter (where e.type = 'expenses') as expenses
        from custody_expenses e join custodies c on c.id = e.custody_id where c.branch_id = ${branch.id} and e.status = 'approved' and e.deleted_at is null group by e.custody_id`,
    ]);
    return this.web.json({
      ...whole(branch), users_count: people, custodies_count: custodies.length, clients_count: clients.length, manager: person(manager) ?? null,
      // Laravel always sends an empty list here; the count beside it is right.
      users: [], clients,
      custodies: custodies.map((row) => {
        const own = spent.find(({ id: of }) => of === row.id);
        return { ...whole(row), total_fees: float(own?.fees), total_expenses_operating: float(own?.expenses), status_label: CUSTODY_STATUSES[row.status] ?? 'غير محدد' };
      }),
    });
  }
}

@Controller('api/v1/clients')
export class ApiClientsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly form: ClientFormReader, private readonly lists: ClientLists,
    private readonly journeys: JourneyService, private readonly removal: ClientRemoval,
  ) {}

  private async changed() { await web().cache.forget('clients_dropdown'); await this.records.countsChanged(); }

  @Get() @RequirePermission('clients.view')
  async index(@Res() _res: Response) {
    const { sent, search, status, size } = await filters({ status: nullable(string(), oneOf('active', 'inactive', 'prospect')), branch_id: nullable(every(integer, exists('branches', company()))) });
    const user = currentUser();
    const branch = user.branchScope ?? idOf(sent.branch_id);
    const own = user.limitedToOwnWork ? this.scope.onOwnWork(user) : branch === null ? sql`true` : sql`clients.branch_id = ${branch}`;
    const where = all(await this.scope.base(), own, search ? contains(search, 'clients.name', 'clients.company', 'clients.email') : sql`true`, status ? sql`clients.status = ${status}` : sql`true`);
    return this.web.json(await page<clients>('clients', where, size, async (rows) => {
      const branches = await this.prisma.db.branches.findMany({ where: { id: { in: rows.flatMap((row) => row.branch_id ?? []) } }, select: { id: true, name: true } });
      return rows.map((row) => ({ ...whole(row), branch: branches.find(({ id }) => id === row.branch_id) ?? null }));
    }));
  }

  /** A call repeated with its own key gets the first answer again, for a day. */
  private keyOf() {
    const { req } = web();
    const key = req.get('x-idempotency-key') ?? formBody().idempotency_key;
    if (typeof key !== 'string' || !key.trim() || Buffer.byteLength(key.trim()) > 512) return null;
    return `idempotency:${currentUser().id}:${createHash('sha256').update(key.trim()).digest('hex')}`;
  }

  @Post() @RequirePermission('clients.create')
  async store(@Res() _res: Response) {
    const user = currentUser();
    const { data } = await this.form.read(text(formBody().form) === 'lead' ? 'lead' : 'client', null);
    const key = this.keyOf();
    const before = key && (await web().cache.load(key));
    if (before) return this.web.json(JSON.parse(text((before as { body?: unknown }).body)), 201, { 'X-Idempotency-Replayed': 'true' });
    if (user.branchScope !== null) data.branch_id = user.branchScope;
    const client = await this.records.transaction(async (work) => {
      const { client: added, chosen, lost } = await this.records.create(work, data);
      if (!lost) await this.records.attempt(work, `Client ${added.id} has no journey`, () => this.journeys.start(work, added, chosen, null, null));
      const now = await work.tx.clients.findUniqueOrThrow({ where: { id: added.id } });
      await this.records.created(work, now);
      return now;
    });
    await this.changed();
    const body = this.scope.plain(whole(client));
    if (key) await web().cache.put(key, { status: 201, headers: [], body: JSON.stringify(body) }, 86_400);
    return this.web.json(body, 201);
  }

  @Get(':id') @RequirePermission('clients.view')
  async show(@Param('id') id: string, @Res() _res: Response) { return this.web.json(whole(await allowed(() => this.scope.open(id)))); }

  private async save(id: string) {
    const client = await this.scope.find(id);
    const { data } = await this.form.read(await this.lists.kindOf(client), client);
    if (!(await this.scope.may('update', client))) throw new ApiError(403, 'Unauthorized');
    const { branchScope } = currentUser();
    if (branchScope !== null) data.branch_id = branchScope;
    await this.records.transaction((work) => this.records.update(work, client, data));
    await this.changed();
    return this.web.json(whole(await context().db.clients.findUniqueOrThrow({ where: { id: client.id } })));
  }
  @Put(':id') @RequirePermission('clients.edit') update(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }
  @Patch(':id') @RequirePermission('clients.edit') patch(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }

  @Delete(':id') @RequirePermission('clients.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const client = await allowed(() => this.scope.open(id, 'delete'));
    await this.records.transaction((work) => this.removal.remove(work, [client]));
    await this.changed();
    return this.web.json(null, 204);
  }
}

@Controller('api/v1/tasks')
export class ApiTasksController {
  constructor(private readonly web: WebService, private readonly tasks: Tasks, private readonly projects: Projects, private readonly records: ClientRecords) {}

  private async dressed(rows: tasks[]) {
    const { db } = context();
    const [facts, projects, people] = await Promise.all([
      this.projects.taskFacts(), db.projects.findMany({ where: { id: { in: rows.map((row) => row.project_id) }, deleted_at: null, ...company() }, select: { id: true, name: true, code: true } }), this.projects.users(rows.map((row) => row.assigned_to)),
    ]);
    return rows.map((row) => ({ ...whole(row), ...facts.of(row), project: projects.find(({ id }) => id === row.project_id) ?? null, assigned_user: named(people.get(row.assigned_to!)) }));
  }

  /** Those who work on their own projects only get no others, here as on the screen. */
  @Get() @RequirePermission('work.tasks.view')
  async index(@Res() _res: Response) {
    const { sent, search, status, size } = await filters({ status: nullable(string(), oneOf(...Object.keys(TASK_STATUSES))), project_id: nullable(every(integer, exists('projects', company()))) });
    const project = idOf(sent.project_id);
    const where = all(
      sql`tasks.deleted_at is null`, this.projects.own('tasks'), currentUser().limitedToOwnProjects ? sql`tasks.project_id in (select projects.id from projects where ${this.projects.visible()})` : sql`true`,
      search ? contains(search, 'tasks.name') : sql`true`, status ? sql`tasks.status = ${status}` : sql`true`, project === null ? sql`true` : sql`tasks.project_id = ${project}`,
    );
    return this.web.json(await page<tasks>('tasks', where, size, (rows) => this.dressed(rows)));
  }

  /** The project and the person have to be the company's own. */
  private async read() {
    const form = await taskForm();
    const [project, who] = [BigInt(text(form.project_id)), idOf(form.assigned_to)];
    if (!(await this.tasks.projectOf(project))) throw new ValidationError({ project_id: ['القيمة المختارة في المشروع غير موجودة.'] });
    if (who !== null && !(await this.projects.users([who])).size) throw new ValidationError({ assigned_to: ['القيمة المختارة في المسند إليه غير موجودة.'] });
    return { ...sentTask(form), project_id: project };
  }

  @Post() @RequirePermission('work.tasks.create')
  async store(@Res() _res: Response) {
    const data = await this.read();
    const now = this.projects.now();
    const task = await this.records.transaction(async (work) => {
      const created = await work.tx.tasks.create({ data: {
        ...data, progress: await this.tasks.progress(0n, data.status), completed_at: data.status === 'completed' ? now : null, created_by: currentUser().id, tenant_id: currentUser().tenantId, created_at: now, updated_at: now,
      } });
      await this.tasks.added(work, created);
      return created;
    });
    return this.web.json((await this.dressed([task]))[0], 201);
  }

  @Get(':id') @RequirePermission('work.tasks.view')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const task = await allowed(() => this.tasks.open(id));
    const { db } = context();
    const [facts, project, who, subtasks] = await Promise.all([
      this.projects.taskFacts(), this.tasks.projectOf(task.project_id), task.assigned_to === null ? null : db.users.findFirst({ where: { id: task.assigned_to, deleted_at: null, ...company() } }),
      db.task_subtasks.findMany({ where: { task_id: task.id }, orderBy: [{ order_index: 'asc' }, { id: 'asc' }] }),
    ]);
    return this.web.json({ ...whole(task), ...facts.of(task), project: project && shownProject(project, hidesBudget(project)), assigned_user: person(who) ?? null, subtasks: subtasks.map(whole) });
  }

  private async save(id: string) {
    const task = await allowed(() => this.tasks.open(id));
    const data = await this.read();
    await this.records.transaction((work) => this.tasks.change(work, task, { ...data, completed_at: data.status === 'completed' ? task.completed_at ?? this.projects.now() : null }));
    return this.web.json((await this.dressed([await context().db.tasks.findUniqueOrThrow({ where: { id: task.id } })]))[0]);
  }
  @Put(':id') @RequirePermission('work.tasks.edit') update(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }
  @Patch(':id') @RequirePermission('work.tasks.edit') patch(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }

  @Delete(':id') @RequirePermission('work.tasks.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const task = await allowed(() => this.tasks.open(id));
    await this.records.transaction((work) => this.tasks.remove(work, task));
    return this.web.json(null, 204);
  }
}

/** Only the columns: what was loaded beside them is sent under Laravel's names. */
const shownProject = (row: projects, hidden: boolean) => {
  const { client: _client, manager: _manager, team: _team, tasks: _tasks, contracts_exists: _exists, ...columns } = row as projects & Record<string, unknown>;
  return { ...whole(columns), ...(hidden && { budget: null, consumed_budget_amount: null }) };
};

@Controller('api/v1/projects')
export class ApiProjectsController {
  constructor(private readonly web: WebService, private readonly projects: Projects, private readonly forms: ProjectForms, private readonly contracts: Contracts, @Inject(ENV) private readonly env: Env) {}

  private open = (id: string) => allowed(() => this.projects.open(id));
  private async dressed(rows: projects[]) {
    return (await this.projects.load(rows)).map((row) => ({
      ...shownProject(row, hidesBudget(row)), client: row.client && { id: row.client.id, name: row.client.name, company: row.client.company }, project_manager: named(row.manager),
      team: row.team.map(({ id, name, project_id, role, created_at, updated_at }) => ({ id, name, pivot: { project_id, user_id: id, role, created_at, updated_at } })),
    }));
  }

  @Get() @RequirePermission('work.projects.view')
  async index(@Res() _res: Response) {
    const { search, status, size } = await filters({ status: nullable(string(), oneOf(...Object.keys(PROJECT_STATUSES))) });
    const where = all(
      this.projects.visible(), status ? sql`projects.status = ${status}` : sql`true`,
      search ? all(any(contains(search, 'projects.name', 'projects.code'), sql`exists (select 1 from clients where clients.id = projects.client_id and ${await this.contracts.seenClients()} and ${contains(search, 'clients.name', 'clients.company')})`)) : sql`true`,
    );
    return this.web.json(await page<projects>('projects', where, size, async (rows) => (await this.dressed(rows)).map(({ team: _team, ...row }) => row)));
  }
  private async answer(id: bigint, status = 200) {
    const [{ team, ...row }] = (await this.dressed([await context().db.projects.findUniqueOrThrow({ where: { id } })])) as [Awaited<ReturnType<typeof this.dressed>>[number]];
    return this.web.json({ ...row, team_members: team }, status);
  }

  @Post() @RequirePermission('work.projects.create')
  async store(@Res() _res: Response) { return this.answer((await this.forms.create(false)).id, 201); }

  @Get(':id') @RequirePermission('work.projects.view')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const project = await this.open(id);
    const [loaded] = await this.projects.load([project]);
    const { db } = context();
    const [client, people, tasks, facts] = await Promise.all([
      this.contracts.clientOf(project), db.users.findMany({ where: { id: { in: [...(project.project_manager_id === null ? [] : [project.project_manager_id]), ...loaded!.team.map((member) => member.id)] }, deleted_at: null, ...company() } }),
      db.tasks.findMany({ where: { project_id: project.id, deleted_at: null, ...company() }, orderBy: { id: 'asc' } }), this.projects.taskFacts(),
    ]);
    const who = (one: bigint | null) => person(people.find((row) => row.id === one)) ?? null;
    return this.web.json({
      ...shownProject(project, hidesBudget(loaded!)), client: client && whole(client), project_manager: who(project.project_manager_id),
      team_members: loaded!.team.map(({ id: one, project_id, role, created_at, updated_at }) => ({ ...who(one), pivot: { project_id, user_id: one, role, created_at, updated_at } })), tasks: tasks.map((task) => ({ ...whole(task), ...facts.of(task) })),
    });
  }

  private async save(id: string) {
    const project = await this.open(id);
    await this.forms.update(project, false);
    return this.answer(project.id);
  }
  @Put(':id') @RequirePermission('work.projects.edit') update(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }
  @Patch(':id') @RequirePermission('work.projects.edit') patch(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }

  @Delete(':id') @RequirePermission('work.projects.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    await this.forms.remove(await this.open(id));
    return this.web.json(null, 204);
  }

  /** An address that opens the file without signing in, for five minutes. */
  @Get(':id/attachments/:attachment/download-url') @RequirePermission('work.projects.view')
  async link(@Param('id') id: string, @Param('attachment') attachment: string, @Res() _res: Response) {
    const row = await context().db.project_attachments.findFirst({ where: { id: BigInt(attachment) } });
    if (!row) throw new NotFound();
    const project = await this.open(id);
    if (row.project_id !== project.id) throw new ApiError(404, 'Not found.');
    const url = `${web().origin}/signed/project-attachments/${row.id}?expires=${Math.floor(Date.now() / 1000) + 300}`;
    return this.web.json({ url: `${url}&signature=${signature(this.env, url)}`, expires_in: 300 });
  }
}

/** Laravel's own signature, so that a link made on one side opens on the other. */
const signature = (env: Env, url: string) => createHmac('sha256', env.web!.appKey).update(url).digest('hex');

@Controller('signed/project-attachments')
export class SignedFilesController {
  constructor(private readonly web: WebService, private readonly files: ProjectAttachments, @Inject(ENV) private readonly env: Env) {}

  @Get(':id') @Screen('public')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const { req, origin } = web();
    const { expires, signature: given } = req.query;
    const wanted = Buffer.from(signature(this.env, `${origin}${req.path}?expires=${text(expires)}`));
    const sent = Buffer.from(text(given));
    if (sent.length !== wanted.length || !timingSafeEqual(sent, wanted) || Number(expires) <= Date.now() / 1000) throw new Refused('Invalid or expired link.');
    // The signature was made for whoever could open the project, and the company is that of the address.
    const row = await context().db.project_attachments.findFirst({ where: { id: BigInt(id) } });
    if (!row) throw new NotFound(NOT_FOUND_MESSAGE);
    const bytes = await this.files.read(row);
    return this.web.download(row.original_filename, servedAs(bytes), bytes, { inline: false });
  }
}

@Controller('api/v1/contracts')
export class ApiContractsController {
  constructor(private readonly web: WebService, private readonly contracts: Contracts, private readonly forms: ContractForms, private readonly records: ClientRecords) {}

  private async dressed(rows: contracts[]) {
    const parties = await this.contracts.parties(rows);
    return rows.map((row) => ({ ...whole(row), ...parties(row) }));
  }

  @Get() @RequirePermission('work.contracts.view')
  async index(@Res() _res: Response) {
    const { search, status, size } = await filters({ status: nullable(string(), oneOf(...Object.keys(CONTRACT_STATUSES))) });
    const where = all(this.contracts.mine(), search ? contains(search, 'contracts.contract_number', 'contracts.subject') : sql`true`, status ? sql`contracts.status = ${status}` : sql`true`);
    return this.web.json(await page<contracts>('contracts', where, size, (rows) => this.dressed(rows)));
  }

  /** The API asks for less than the form on the screen: a subject is enough. */
  private async read(contract: contracts | null): Promise<Partial<contracts>> {
    const free = nullable(date);
    const ours = company();
    const sent = await validForm({
      subject: (contract ? sometimes : required)(string(255)), title: nullable(string(500)), location_link: nullable(string(1000)), location_type: nullable(oneOf('branch', 'site', 'manual')), location_id: nullable(every(integer, amount(1, Infinity))),
      client_id: nullable(exists('clients', ours)), party_type: nullable(oneOf('template', 'client', 'employee', 'other')), party_id: nullable(integer), party_name: nullable(string(500)), type: nullable(oneOf('service', 'maintenance', 'consulting', 'support', 'other')),
      value: nullable(amount(0, Infinity)), currency: nullable(string(3)), start_date: free, end_date: free, status: nullable(oneOf(...Object.keys(CONTRACT_STATUSES))), description: nullable(string()), terms: nullable(string()),
      execution_type: nullable(oneOf('cost_plus', 'boq', 'lump_sum')), fee_percent: nullable(amount(0, 100)),
    });
    const party = sent.party_type;
    if (contract && party === 'other') await validForm({ party_name: required(string(500)) });
    // The other side of a contract is one of the company's own, also when it is new.
    if ((contract && (party === 'client' || party === 'employee')) || (sent.party_id != null && (party === 'client' || party === 'employee'))) await validForm({ party_id: required(exists(party === 'client' ? 'clients' : 'users', ours)) });
    const has = (key: string) => sent[key] !== undefined && !(sent[key] === null && ['type', 'currency', 'status', 'subject'].includes(key));
    const take = <T>(keys: string[], as: (value: unknown) => T) => Object.fromEntries(keys.filter(has).map((key) => [key, as(sent[key])]));
    const given = {
      ...take(['subject', 'title', 'location_link', 'party_type', 'party_name', 'type', 'currency', 'status', 'description', 'terms', 'execution_type'], (value) => value), ...take(['client_id', 'party_id'], idOf), ...take(['start_date', 'end_date'], parseDay),
      ...take(['value', 'fee_percent'], (value) => (value === null ? null : new Prisma.Decimal(text(value)))),
    } as Partial<contracts>;
    if (party === 'client' && given.party_id) given.client_id = given.party_id;
    if (['employee', 'other', 'template'].includes(text(party))) given.client_id = null;
    if (party === 'other' || party === 'template') given.party_id = null;
    if (party === 'template') given.party_name = null;
    return contract && !has('location_type') && !has('location_id') ? given : { ...given, ...(await this.forms.place(sent)) };
  }

  @Post() @RequirePermission('work.contracts.create')
  async store(@Res() _res: Response) {
    const given = await this.read(null);
    const saved = await this.records.transaction((work) => this.contracts.save(work, null, {
      ...given, contract_number: this.contracts.newNumber(), type: given.type ?? 'other', currency: given.currency ?? 'EGP', status: given.status ?? 'draft', created_by: currentUser().id,
    }));
    return this.web.json((await this.dressed([saved]))[0], 201);
  }

  @Get(':id') @RequirePermission('work.contracts.view')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const contract = await allowed(() => this.contracts.open(id));
    const [[shown], client, attachments] = await Promise.all([this.dressed([contract]), this.contracts.clientOf(contract), context().db.contract_attachments.findMany({ where: { contract_id: contract.id }, orderBy: { id: 'asc' } })]);
    return this.web.json({ ...shown, client: client && whole(client), attachments: attachments.map(whole) });
  }

  private async save(id: string) {
    const contract = await allowed(() => this.contracts.open(id));
    const given = await this.read(contract);
    const saved = await this.records.transaction((work) => this.contracts.save(work, contract, given));
    return this.web.json((await this.dressed([saved]))[0]);
  }
  @Put(':id') @RequirePermission('work.contracts.edit') update(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }
  @Patch(':id') @RequirePermission('work.contracts.edit') patch(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }

  @Delete(':id') @RequirePermission('work.contracts.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const contract = await allowed(() => this.contracts.open(id));
    await this.records.transaction((work) => this.contracts.remove(work, contract));
    return this.web.json(null, 204);
  }
}

const WORKING = ['active', 'inactive', 'on_leave', 'terminated'];
/** Employees of the company; a branch manager reaches those of the branch only, as on the screen. */
@Controller('api/v1/employees')
export class ApiEmployeesController {
  constructor(private readonly web: WebService, private readonly employees: EmployeesService, private readonly roles: RolesService) {}

  private open = (id: string) => allowed(() => this.employees.findInBranch(id));
  private async dressed(rows: users[], full = false) {
    const { db } = context();
    const where = (key: 'department_id' | 'designation_id') => ({ id: { in: rows.flatMap((row) => row[key] ?? []) }, deleted_at: null });
    const [departments, titles] = await Promise.all([db.departments.findMany({ where: where('department_id') }), db.designations.findMany({ where: where('designation_id') })]);
    return rows.map((row) => {
      const [department, title] = [departments.find(({ id }) => id === row.department_id), titles.find(({ id }) => id === row.designation_id)];
      return { ...shownUser(row), department: full && department ? whole(department) : named(department), designation: title ? (full ? whole(title) : { id: title.id, name: title.name, name_ar: title.name_ar }) : null };
    });
  }

  @Get() @RequirePermission('hr.employees.view')
  async index(@Res() _res: Response) {
    const { sent, search, status, size } = await filters({ status: nullable(string(), oneOf(...WORKING)), department_id: nullable(every(integer, exists('departments', company()))) });
    const { tenantId, branchScope } = currentUser();
    const department = idOf(sent.department_id);
    const where = all(
      sql`users.deleted_at is null and (users.role is null or users.role not in (${join(['client', 'partner'])}))`, tenantId === null ? sql`true` : sql`users.tenant_id = ${tenantId}`, branchScope === null ? sql`true` : sql`users.branch_id = ${branchScope}`,
      search ? contains(search, 'users.name', 'users.email', 'users.employee_code') : sql`true`, status ? sql`users.status = ${status}` : sql`true`, department === null ? sql`true` : sql`users.department_id = ${department}`,
    );
    return this.web.json(await page<users>('users', where, size, (rows) => this.dressed(rows)));
  }

  private async read(employee: users | null) {
    const { db } = context();
    const ours = company();
    const email: Check = (value, label) => (isEmail(text(value), { require_tld: false }) ? null : `صيغة ${label} غير صحيحة.`);
    const free: Check = async (value, label) => ((await db.users.count({ where: { email: text(value).trim().toLowerCase(), ...(employee && { id: { not: employee.id } }) } })) ? `قيمة ${label} مستخدمة من قبل.` : null);
    const long: Check = (value, label) => ([...text(value)].length < 8 ? `يجب ألا يقل طول ${label} عن 8 حروف.` : null);
    const form = await validForm({
      name: employee ? { ...required(string(255)), presence: 'filled' } : required(string(255)), email: employee ? sometimes(email, string(255), free) : required(email, free), password: (employee ? nullable : required)(string(), long),
      department_id: nullable(exists('departments', ours)), designation_id: nullable(exists('designations', currentUser().tenantId === null ? {} : { OR: [ours, { tenant_id: null }] })), phone: nullable(string(50)), status: nullable(oneOf(...WORKING)),
    });
    const title = form.designation_id === undefined ? undefined : idOf(form.designation_id);
    const role = await titleRole(db, title ?? null);
    if (role) await allowed(async () => { await Promise.resolve(this.roles.assertMayAssign(currentUser(), role)); });
    const words = (key: string) => (form[key] === undefined ? {} : { [key]: form[key] as string | null });
    return {
      title, columns: {
        ...words('name'), ...(form.email === undefined ? {} : { email: text(form.email).trim().toLowerCase() }), ...words('phone'), ...(form.status ? { status: text(form.status) } : {}), ...(form.department_id === undefined ? {} : { department_id: idOf(form.department_id) }),
        ...(title === undefined ? {} : { designation_id: title }), ...(form.password ? { password: (await hash(text(form.password), 12)).replace(/^\$2b\$/, '$2y$') } : {}),
      },
    };
  }
  private async retitle(tx: Prisma.TransactionClient, id: bigint, before: bigint | null, after: bigint | null) {
    if (before === after) return;
    const { id: by, tenantId } = currentUser();
    const now = this.roles.now();
    for (const title of [before, after]) await countTitle(tx, title, tenantId, now);
    await titleChanged(tx, id, before, after, by, now);
  }
  private answer = async (id: bigint, status = 200) => this.web.json((await this.dressed([await context().db.users.findUniqueOrThrow({ where: { id } })]))[0], status);

  @Post() @RequirePermission('hr.employees.create')
  async store(@Res() _res: Response) {
    const { title, columns } = await this.read(null);
    const now = this.roles.now();
    const { tenantId, branchScope } = currentUser();
    const id = await context().db.$transaction(async (tx) => {
      const added = await tx.users.create({ data: {
        status: 'active', ...(columns as typeof columns & { name: string; email: string; password: string }), role: 'employee', employee_code: await this.employees.freeCode(tx), branch_id: branchScope, tenant_id: tenantId, created_at: now, updated_at: now,
      }, select: { id: true } });
      await this.retitle(tx, added.id, null, title ?? null);
      return added.id;
    });
    await this.employees.changed(id, columns.email!);
    return this.answer(id, 201);
  }

  @Get(':id') @RequirePermission('hr.employees.view')
  async show(@Param('id') id: string, @Res() _res: Response) { return this.web.json((await this.dressed([await this.open(id)], true))[0]); }

  private async save(id: string) {
    const employee = await this.open(id);
    const { title, columns } = await this.read(employee);
    await context().db.$transaction(async (tx) => {
      await tx.users.update({ where: { id: employee.id }, data: { ...(columns as Prisma.usersUncheckedUpdateInput), updated_at: this.roles.now() } });
      if (title !== undefined) await this.retitle(tx, employee.id, employee.designation_id, title);
    });
    await this.employees.changed(employee.id, employee.email, ...(columns.email ? [columns.email] : []));
    return this.answer(employee.id);
  }
  @Put(':id') @RequirePermission('hr.employees.edit') update(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }
  @Patch(':id') @RequirePermission('hr.employees.edit') patch(@Param('id') id: string, @Res() _res: Response) { return this.save(id); }

  @Delete(':id') @RequirePermission('hr.employees.delete')
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    const employee = await this.open(id);
    if (employee.email.trim().toLowerCase() === PROTECTED_EMAIL) throw new ApiError(422, 'لا يمكن حذف حساب المدير الأساسي للنظام (superadmin@admin.com).');
    const now = this.roles.now();
    await context().db.$transaction(async (tx) => {
      await tx.users.update({ where: { id: employee.id }, data: { deleted_at: now, updated_at: now } });
      await countTitle(tx, employee.designation_id, currentUser().tenantId, now);
    });
    await this.employees.changed(employee.id, employee.email);
    return this.web.json(null, 204);
  }
}
