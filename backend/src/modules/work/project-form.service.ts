import { Injectable } from '@nestjs/common';
import { Prisma, projects } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { countStatus } from '../../common/dashboard';
import { ValidationError } from '../../common/errors';
import { amount, Check, date, eachOf, every, exists, formBody, inPlainWords, list, nullable, oneOf, parseDay, required, Rule, sometimes, string, text, wrongFields } from '../../common/fields';
import { NotificationsService } from '../../common/notifications.service';
import { Upload } from '../../common/uploads';
import { TenantPrisma } from '../../prisma/databases';
import { idOf, idsOf } from '../clients/checks';
import { ClientRecords, Work } from '../clients/records.service';
import { ClientForms } from '../crm/forms';
import { LedgerService } from '../finance/ledger.service';
import { PapersService } from '../finance/papers.service';
import { Contracts } from './contracts.service';
import { PROJECT_STATUSES } from './labels';
import { PROJECT_UPLOAD, ProjectAttachments } from './project-attachments.service';
import { ProjectSettings } from './project-settings.service';
import { hidesBudget, Loaded, progressOf, Projects } from './projects.service';

const TEXTS = ['name', 'description', 'government_entity', 'city', 'work_type', 'unit_type', 'unit_area', 'site_address', 'renewal_note'] as const;
const CURRENCIES = ['EGP', 'USD', 'EUR', 'GBP'];
type Budget = { fees: number | null; honorarium: number | null; total: number };
/** Kinds of Office files that run by themselves, whatever is in them. */
const noMacros: Check = (value) => (value instanceof Upload && /\.(docm|dotm|xlsm|xltm|pptm|potm|ppsm|sldm)$/i.test(value.name) ? 'Macro-enabled Office documents are not allowed.' : null);
const blank = (value: unknown) => value === null || value === undefined || (typeof value === 'string' && !value.trim());
const php = (value: unknown) => (typeof value === 'number' ? value : typeof value === 'boolean' ? Number(value) : parseFloat(text(value)) || 0);

/** A project's form, for a new one and for changes: App\Http\Requests\Work\StoreProjectRequest and UpdateProjectRequest, with what saving them brings about. */
@Injectable()
export class ProjectForms {
  constructor(
    private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly settings: ProjectSettings, private readonly forms: ClientForms, private readonly contracts: Contracts, private readonly records: ClientRecords,
    private readonly files: ProjectAttachments, private readonly papers: PapersService, private readonly ledger: LedgerService, private readonly notifications: NotificationsService,
  ) {}

  private colleague = (): Check => exists('users', { deleted_at: null, tenant_id: currentUser().tenantId, role: { notIn: ['client', 'partner'] } });
  private branchOf = async (client: bigint | null) => (client === null ? null : (await context().db.clients.findUnique({ where: { id: client }, select: { branch_id: true } }))?.branch_id ?? null);
  /** Codes are counted in every company, as they are unique in the whole database; or in the branch alone, if the settings say so. */
  private async free(branch: bigint | null, but: bigint | null): Promise<Check> {
    const { db } = context();
    const perBranch = (await db.system_settings.findFirst({ orderBy: { id: 'asc' } }))?.reset_file_numbering_per_branch ?? false;
    return async (value, label) => ((await db.projects.count({ where: { code: text(value), ...(but !== null && { id: { not: but } }), ...(perBranch && { branch_id: branch }) } })) ? `هذه القيمة مستخدمة مسبقاً في ${label}.` : null);
  }

  private async read(project: Loaded | null) {
    const sent = formBody();
    const form = await this.settings.formFor(project !== null && hidesBudget(project));
    const asks = (key: string) => form.fields.find((field) => field.key === key)!.required;
    // Who may not see the budget does not change it: what is stored stays, not the form's zeros.
    const given = project && hidesBudget(project) ? project.budget ?? { honorarium: 0 } : sent.budget;
    const held = (given !== null && typeof given === 'object' ? given : {}) as Record<string, unknown>;
    const money = (key: string) => (!blank(held[key]) ? php(held[key]) : asks(`budget.${key}`) ? null : 0);
    const budget: Budget = { fees: money('fees'), honorarium: money('honorarium'), total: 0 };
    budget.total = (budget.fees ?? 0) + (budget.honorarium ?? 0);
    const body: Record<string, unknown> = { ...sent, budget };
    const clientId = /^[1-9]\d{0,17}$/.test(text(body.client_id)) ? BigInt(text(body.client_id)) : null;
    const branch = clientId === null ? project?.branch_id ?? null : await this.branchOf(clientId);

    const upTo = (max: number) => nullable(string(max));
    const person = this.colleague();
    const amounts = (key: string) => (asks(key) ? required : nullable)(amount(0, Infinity));
    const base: Record<string, Rule> = {
      code: (project ? required : nullable)(string(), await this.free(branch, project?.id ?? null)), name: required(string(255)), description: nullable(string()), government_entity: upTo(255), city: upTo(255), work_type: upTo(255), unit_type: upTo(255), unit_area: upTo(255), site_address: upTo(2048),
      client_id: nullable(exists('clients', { tenant_id: currentUser().tenantId })), status: required(oneOf(...Object.keys(PROJECT_STATUSES))), ...(project && { cancel_reason: (body.status === 'cancelled' && project.status !== 'cancelled' ? required : nullable)(string(1000)) }),
      start_date: required(date), end_date: nullable(every(date, (value, label) => (!parseDay(body.start_date) || (parseDay(value) ?? 0) >= parseDay(body.start_date)! ? null : `يجب أن يكون ${label} بعد أو يساوي تاريخ البدء.`))),
      budget: nullable(list), 'budget.fees': amounts('budget.fees'), 'budget.honorarium': amounts('budget.honorarium'), 'budget.total': nullable(amount(0, Infinity)),
      currency: upTo(3), project_manager_id: nullable(person), team_members: nullable(list), ...eachOf(body, 'team_members', { '': () => sometimes(person) }), attachments: nullable(list), ...eachOf(body, 'attachments', { '': () => sometimes(...PROJECT_UPLOAD, noMacros) }),
      renewal_reminder_date: nullable(date), renewal_note: upTo(2000),
    };
    const stored = (project?.custom_fields ?? {}) as Record<string, unknown>;
    const rules = await this.forms.rules(base, form, project ? (path) => (path.startsWith('custom_fields.') ? stored[path.slice(14)] : project[path as keyof projects]) : undefined);
    for (const key of ['budget.fees', 'budget.honorarium']) rules[key]!.presence = asks(key) ? 'required' : 'nullable';
    const errors = await wrongFields(body, rules, { ...this.forms.messages(form), cancel_reason: 'سبب إلغاء المشروع مطلوب' });
    if (Object.keys(errors).length) throw new ValidationError(inPlainWords(errors));

    const custom = Object.keys((body.custom_fields ?? {})).filter((key) => `custom_fields.${key}` in rules);
    const has = (key: string) => body[key] !== undefined;
    const team = idsOf(body.team_members) ?? [];
    const manager = idOf(body.project_manager_id);
    return {
      budget, branch, clientId, team: [...new Set([...team, ...(manager === null ? [] : [manager])])], files: Object.values((body.attachments ?? {}) as Record<string, Upload>), reason: text(body.cancel_reason),
      data: {
        ...Object.fromEntries(TEXTS.filter(has).map((key) => [key, body[key]])) as Partial<Pick<projects, (typeof TEXTS)[number]>>, ...(has('client_id') && { client_id: clientId }), ...(has('project_manager_id') && { project_manager_id: manager }),
        ...(!blank(body.currency) && { currency: text(body.currency) }), ...(has('end_date') && { end_date: parseDay(body.end_date) }), ...(custom.length ? { custom_fields: Object.fromEntries(custom.map((key) => [key, (body.custom_fields as Record<string, Prisma.InputJsonValue>)[key]])) } : {}),
        name: text(body.name), status: text(body.status), start_date: parseDay(body.start_date)!, renewal_reminder_date: parseDay(body.renewal_reminder_date),
      },
      code: text(body.code) || null,
    };
  }

  /** Two people who take one code at once: the second is told. */
  private async once<T>(save: () => Promise<T>): Promise<T> {
    try { return await save(); } catch (error) {
      if (!(error instanceof Prisma.PrismaClientKnownRequestError) || error.code !== 'P2002') throw error;
      const on = JSON.stringify(error.meta ?? {});
      if (on.includes('code')) throw new ValidationError({ code: ['هذا الكود مستخدم بالفعل. اتركه فارغاً للتوليد التلقائي أو اختر كوداً مختلفاً.'] });
      if (on.includes('invoice_number')) throw new ValidationError({ budget: ['تعذّر إنشاء الفاتورة التلقائية بسبب تعارض مؤقت. أعد المحاولة مرة واحدة.'] });
      throw new ValidationError({ _form: ['تعذّر حفظ المشروع بسبب تعارض في البيانات. راجع الحقول ثم أعد المحاولة.'] });
    }
  }
  /** The team becomes exactly these people. Who was on it keeps their place. */
  private async team({ tx }: Work, projectId: bigint, wanted: bigint[]) {
    const held = (await tx.project_user.findMany({ where: { project_id: projectId }, select: { user_id: true } })).map((row) => row.user_id);
    const now = this.projects.now();
    await tx.project_user.deleteMany({ where: { project_id: projectId, user_id: { notIn: wanted } } });
    await tx.project_user.createMany({ data: wanted.filter((id) => !held.includes(id)).map((id) => ({ project_id: projectId, user_id: id, created_at: now, updated_at: now })) });
  }
  private tell = (project: Pick<projects, 'id' | 'name' | 'code'>, title: string, except?: null) => this.notifications.sendToHolders('work.projects.view', { type: 'activity', title, message: `${project.name} (${project.code})`, path: `/projects/${project.id}`, label: 'عرض المشروع' }, except);

  async create(tell = true): Promise<projects> {
    const { data, code, branch, clientId, budget, team, files } = await this.read(null);
    const client = clientId === null ? null : await context().db.clients.findUnique({ where: { id: clientId } });
    const project = await this.once(() => this.records.transaction(async (work) => {
      const { project: saved } = await this.contracts.addProject(work, { ...data, code, branch_id: branch, budget, progress: 0 }, client?.name);
      await this.contracts.logProject(work, saved);
      if (client) await this.bill(work, saved, client, budget);
      await this.team(work, saved.id, team);
      await this.files.keep(work, saved.id, files, this.projects.now());
      return saved;
    }));
    if (tell) await this.tell(project, 'مشروع جديد', null);
    return project;
  }

  /** What the company is to be paid for the project becomes an invoice at once, unless a contract with its own payments does it. */
  private async bill(work: Work, project: projects, client: NonNullable<Awaited<ReturnType<ReturnType<typeof context>['db']['clients']['findUnique']>>>, budget: Budget) {
    const lines = ([['رسوم', budget.fees], ['أتعاب', budget.honorarium]] as const).filter(([, value]) => value! > 0);
    if (!lines.length) return;
    const contract = await this.prisma.within(work.tx).contracts.findFirst({
      where: { client_id: client.id, status: { in: ['draft', 'active'] }, OR: [{ project_id: null }, { project_id: project.id }], contract_payment_schedules: { some: {} } }, orderBy: { id: 'desc' }, select: { id: true },
    });
    if (contract) return this.records.log(work, client.id, { action: 'invoice_skipped', description: `لم تُنشأ فاتورة تلقائية للمشروع ${project.code}: الفوترة من جدول دفعات العقد`, subject: ['Contract', contract.id] });
    const now = this.projects.now();
    const today = new Date(dayText(now));
    const period = await this.ledger.assertOpen(work, today, 'budget.total').catch((error: unknown) => {
      if (!(error instanceof ValidationError)) throw error;
      throw new ValidationError({ 'budget.total': [`الرسوم والأتعاب تُصدر فاتورة للعميل عند الحفظ. ${String((error.getResponse() as { message: string }).message)}. افتح فترة محاسبية من المالية، أو اكتب المبالغ صفراً.`] });
    });
    const currency = CURRENCIES.includes(project.currency.toUpperCase()) ? project.currency.toUpperCase() : 'EGP';
    const invoice = await this.papers.saveInvoice(work, null, this.papers.withTotals(null, {
      client_id: client.id, client_name: client.name, client_email: client.email, client_phone: client.phone, client_address: client.address, project_id: project.id, currency,
      items: lines.map(([kind, value]) => ({ description: `${kind} — مشروع ${project.code} (${project.name})`, quantity: 1, rate: value, amount: value })),
      // A foreign one waits for its exchange rate.
      status: currency === 'EGP' ? 'sent' : 'draft', invoice_date: today, due_date: new Date(today.getTime() + 30 * 86_400_000), tax_rate: new Prisma.Decimal(0), description: `فاتورة تلقائية عند إنشاء المشروع: ${project.code}`, fiscal_period_id: period.id, sent_at: now,
    }));
    await this.records.log(work, client.id, { action: 'invoice_created', description: `تم إنشاء فاتورة تلقائية: ${invoice.invoice_number} (مشروع ${project.code})`, new: invoice.invoice_number, subject: ['Invoice', invoice.id] });
    work.after.push(() => web().cache.forget(`invoices_index_stats_${currentUser().id}`), () => this.notifications.sendToHolders('finance.invoices.view', {
      type: 'activity', title: 'فاتورة تلقائية من مشروع عميل', message: `فاتورة رقم ${invoice.invoice_number} — مشروع: ${project.code}`, path: `/finance/invoices/${invoice.id}`, label: 'عرض الفاتورة',
    }));
  }

  /** A project with papers, costs or entries stays. */
  async remove(project: projects) {
    await this.records.transaction(async (work) => {
      const { tx } = work;
      const where = { project_id: project.id, deleted_at: null };
      const center = await tx.cost_centers.findFirst({ where, select: { id: true } });
      const held = [
        ['عقود', await tx.contracts.count({ where })], ['مستخلصات', await tx.progress_claims.count({ where })], ['فواتير', await tx.invoices.count({ where })], ['مصروفات', await tx.expenses.count({ where })],
        ['صرف خامات', await tx.stock_movements.count({ where: { project_id: project.id } })], ['مخازن مرتبطة', await tx.warehouses.count({ where })],
        ['طلبات توريد', await tx.supply_orders.count({ where: { project_id: project.id } })], ['سجلات توالف', await tx.damage_records.count({ where: { project_id: project.id } })], ['خامات ونواقص', await tx.client_materials.count({ where: { project_id: project.id } })],
        ['فواتير موردين', await tx.supplier_invoices.count({ where })], ['دفعات موردين', await tx.supplier_payments.count({ where: { project_id: project.id } })], ['قيود يومية', center ? await tx.journal_entry_lines.count({ where: { cost_center_id: center.id } }) : 0],
      ].filter(([, count]) => count).map(([name]) => name);
      if (held.length) throw new ValidationError({ error: [`لا يمكن حذف المشروع «${project.name}» لأن له ${held.join('، ')}. غيّر حالته إلى «ملغي» بدلاً من حذفه.`] });
      if (project.client_id) await this.records.log(work, project.client_id, { action: 'project_deleted', description: `تم حذف مشروع: ${project.name}`, old: project.name, subject: ['Project', project.id] });
      const now = this.projects.now();
      await tx.projects.update({ where: { id: project.id }, data: { deleted_at: now, updated_at: now } });
      await countStatus(work, project.tenant_id, 'projects', project.status, null, now);
    });
  }

  /** `tell` is false for the API, which changes things without notifying anyone. */
  async update(project: projects, tell = true) {
    const [loaded] = await this.projects.load([project]);
    const { data, code, branch, budget, team, files, reason } = await this.read(loaded!);
    const was = (project.budget ?? {}) as Record<string, unknown>;
    // A budget that came from a contract or a file is a total alone, which the form reads as zeros.
    const keep = !budget.fees && !budget.honorarium && (loaded!.contracts_exists || (!Number(was.fees ?? 0) && !Number(was.honorarium ?? 0)));
    const moved = (data.renewal_reminder_date?.getTime() ?? null) !== (project.renewal_reminder_date?.getTime() ?? null);
    const saved = await this.once(() => this.records.transaction(async (work) => {
      const after = await this.save(work, project, { ...data, code: code!, ...('client_id' in data && data.client_id !== project.client_id && { branch_id: branch }), ...(keep ? {} : { budget }), ...(moved && { renewal_reminded_at: null }) }, reason);
      await this.team(work, project.id, team);
      await this.files.keep(work, project.id, files, this.projects.now());
      return after;
    }));
    if (tell) await this.tell(saved, 'تم تحديث مشروع');
  }
  /** Every change of a project, with what follows from it. */
  async save(work: Work, project: projects, data: Prisma.projectsUncheckedUpdateInput & { status: string }, reason = ''): Promise<projects> {
    const { tx } = work;
    const now = this.projects.now();
    const tasks = await this.prisma.within(tx).tasks.findMany({ where: { project_id: project.id, status: { not: 'cancelled' } }, select: { progress: true } });
    const saved = await tx.projects.update({ where: { id: project.id }, data: { ...data, progress: data.status === 'completed' ? 100 : progressOf(project, tasks), updated_at: now } });
    if (saved.status !== project.status) {
      await countStatus(work, project.tenant_id, 'projects', project.status, saved.status, now);
      this.projects.statusChanged(work, project.id, project.status, { status: saved.status, ...(saved.status === 'cancelled' && reason && { cancel_reason: reason }) });
    }
    if (saved.name !== project.name || saved.code !== project.code || saved.branch_id !== project.branch_id) await this.contracts.centerOf(work, saved);
    const why = saved.status === 'cancelled' && project.status !== 'cancelled' && reason ? ` — سبب الإلغاء: ${reason}` : '';
    if (saved.client_id !== null) await this.records.log(work, saved.client_id, { action: 'project_updated', description: `تم تحديث مشروع: ${saved.name} (${saved.code})${why}`, new: saved.name, subject: ['Project', saved.id] });
    return saved;
  }
}
