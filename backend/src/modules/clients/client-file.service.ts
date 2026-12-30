import { Injectable } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import { context, currentUser, web } from '../../common/context';
import { dayText } from '../../common/dates';
import { float, round } from '../../common/numbers';
import { setting } from '../../common/settings';
import { TenantPrisma } from '../../prisma/databases';
import { WebService } from '../../web/web.service';
import { DEAL_STAGES } from '../crm/deals.controller';
import { ClientForms } from '../crm/forms';
import { LeadStatusesService } from '../crm/lead-statuses.service';
import { NAMED } from '../crm/people';
import { boqTotals } from './boq';
import { ClientLists, initials, isTrue } from './client-lists.service';
import { ClientScope } from './client-scope';
import { DocumentRules, fileUrl } from './documents';
import { Journey, JourneyService, mayReassign } from './journey.service';
import { JourneyView } from './journey-view.service';
import { ClientRecords, filled } from './records.service';
import { STAGE_LABELS } from './stages';

const LAST = 50;
const DOWN = 'desc' as const;
const latest = { orderBy: [{ created_at: DOWN }, { id: DOWN }], take: LAST };
const day = (value: Date | null) => value && dayText(value);
const money = (value: Prisma.Decimal | null) => value && value.toFixed(2);
const CLIENT_STATUSES: Record<string, [label: string, color: string]> = { active: ['نشط', 'success'], inactive: ['غير نشط', 'error'], pending: ['قيد المراجعة', 'warning'], prospect: ['عميل محتمل', 'info'] };
const PROJECT: Record<string, string> = { planning: 'قيد التخطيط', in_progress: 'قيد التنفيذ', on_hold: 'متوقف', completed: 'مكتمل', cancelled: 'ملغي' };
const TASK: Record<string, string> = { todo: 'قيد الانتظار', in_progress: 'قيد التنفيذ', review: 'قيد المراجعة', completed: 'مكتمل', cancelled: 'ملغي' };
const INVOICE: Record<string, string> = { draft: 'مسودة', sent: 'مرسلة', paid: 'مدفوعة', overdue: 'متأخرة', cancelled: 'ملغاة', partially_paid: 'مدفوعة جزئياً' };
const CONTRACT: Record<string, string> = { draft: 'مسودة', active: 'نشط', completed: 'مكتمل', cancelled: 'ملغي', expired: 'منتهي' };
const TICKET: Record<string, string> = { open: 'مفتوحة', pending: 'معلقة', resolved: 'محلولة', closed: 'مغلقة' };
/** Log entries that speak of amounts, kept from people who may not see any. */
const FINANCE_ACTIONS = ['contract_created', 'contract_updated', 'contract_deleted', 'invoice_created', 'invoice_updated', 'invoice_deleted', 'contract_emailed', 'contract_signed', 'client_file_created', 'client_file_updated', 'price_quote_sent', 'payment_received'];
const WITHOUT_FINANCE: Prisma.client_activitiesWhereInput = {
  action: { notIn: FINANCE_ACTIONS },
  NOT: [{ description: { contains: `«${STAGE_LABELS.offer}»` } }, { description: { contains: `«${STAGE_LABELS.boq_pricing}»` } }, { action: 'journey_updated', OR: [{ description: { startsWith: 'تسعير:' } }, { description: { startsWith: 'مقايسة:' } }] }],
};

function fileSize(bytes: number) {
  let [size, unit] = [bytes, 0];
  while (size > 1024 && unit < 3) { size /= 1024; unit++; }
  return `${round(size)} ${['B', 'KB', 'MB', 'GB'][unit]}`;
}
export const mayCopyPassword = () => currentUser().isSuperAdmin || currentUser().can('clients.copy_portal_credentials');

/** Everything on the client's own page, as far as this user may see it. */
@Injectable()
export class ClientFile {
  constructor(
    private readonly prisma: TenantPrisma, private readonly web: WebService, private readonly scope: ClientScope, private readonly lists: ClientLists, private readonly forms: ClientForms, private readonly statuses: LeadStatusesService,
    private readonly journeys: JourneyService, private readonly view: JourneyView, private readonly documents: DocumentRules, private readonly records: ClientRecords,
  ) {}

  private names = async (ids: (bigint | null)[]) => {
    const wanted = [...new Set(ids)].filter((id) => id !== null);
    return new Map((wanted.length ? await this.prisma.db.users.findMany({ where: { id: { in: wanted } }, select: NAMED }) : []).map((user) => [user.id, user]));
  };
  private url(path: string) { return web().origin + path; }

  /** The password itself is never on the page, only whether there is one to copy. */
  private async credentials(client: clients) {
    if (!mayCopyPassword()) return null;
    const account = await this.records.portalUser(client);
    if (!account) return filled(client.email) ? { email: client.email, has_password: false, portal_linked: false } : null;
    return { email: account.email, has_password: Boolean(this.password(account)), portal_linked: true };
  }
  password = ({ portal_password_recoverable: kept }: { portal_password_recoverable: string | null }) => (kept ? this.web.encrypter.decrypt(kept) : null);

  private async owners(client: clients) {
    const users = await this.prisma.db.users.findMany({ where: { tenant_id: client.tenant_id ?? currentUser().tenantId, status: 'active', role: { not: 'client' } }, orderBy: { name: 'asc' }, select: NAMED });
    const held = await context().db.user_role.findMany({ where: { user_id: { in: users.map((user) => user.id) }, roles: { deleted_at: null } }, orderBy: { id: 'asc' }, select: { user_id: true, roles: { select: { name: true, name_ar: true } } } });
    return users.map(({ id, name }) => { const roles = held.filter((row) => row.user_id === id).map(({ roles: role }) => role.name_ar || role.name).join('، '); return { id, name: roles ? `${name} — ${roles}` : name }; });
  }

  /** The person's own fields, and those of the form they were in before. */
  private async formSide(client: clients) {
    const kind = await this.lists.kindOf(client);
    const [own, other] = await Promise.all([this.forms.get(kind), this.forms.get(kind === 'lead' ? 'client' : 'lead')]);
    const answers = new Map([...this.forms.customValues(other, client.custom_fields), ...this.forms.customValues(own, client.custom_fields)].map((row) => [row.key, row]));
    const inOrder = [...this.forms.customValues(own, client.custom_fields), ...this.forms.customValues(other, client.custom_fields)].map((row) => row.key);
    const field = (key: string) => own.fields.find((f) => f.key === key)!;
    return {
      unit_labels: Object.fromEntries(own.fields.filter((f) => ['unit_type', 'unit_location', 'unit_finishing', 'unit_area'].includes(f.key)).map((f) => [f.key, f.label])),
      custom_values: [...new Set(inOrder)].map((key) => { const { label, value } = answers.get(key)!; return { label, value }; }),
      needs_data: (['name', 'phone', 'unit_type', 'unit_location'] as const).some((key) => !filled(client[key]) && field(key).visible && field(key).required),
      potential: currentUser().can('leads.view') && kind === 'lead',
    };
  }

  private async files(client: clients, journey: Journey) {
    const user = currentUser();
    const hidden = this.documents.hiddenTypes(journey.seesFee(user));
    const { db } = context();
    const where: Prisma.client_documentsWhereInput = { client_id: client.id, ...(hidden.length ? { OR: [{ file_type: null }, { file_type: { notIn: hidden } }] } : {}) };
    const [rows, count, designs] = await Promise.all([
      db.client_documents.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 100 }), db.client_documents.count({ where }),
      db.client_documents.findMany({ where: { client_id: client.id, file_type: { in: ['2d', STAGE_LABELS.design3d!] } }, orderBy: { id: 'asc' }, select: { id: true, file_type: true } }),
    ]);
    const uploaders = await this.names(rows.map((row) => row.uploaded_by));
    /** A design's version is its place among those of its kind; the client answers only the newest. */
    const design = (row: (typeof rows)[number]) => {
      const kind = designs.filter((other) => other.file_type === row.file_type);
      const place = kind.findIndex(({ id }) => id === row.id);
      return place < 0 ? { version: null, can_review: false } : { version: place + 1, can_review: place === kind.length - 1 && this.journeys.mayReview(journey, user, row.file_type === '2d' ? 'design2d' : 'design3d') };
    };
    return {
      count,
      documents: rows.map((row) => {
        const uploader = row.uploaded_by === null ? undefined : uploaders.get(row.uploaded_by);
        return {
          id: row.id, name: row.name, filename: row.filename, original_filename: row.original_filename, file_size: row.file_size, mime_type: row.mime_type, file_type: row.file_type, ...design(row), review_status: row.review_status, review_note: row.review_note, notes: row.notes,
          renew_at: day(row.renew_at), renewal_title: row.renewal_title, renewal_description: row.renewal_description, has_calendar_reminder: row.calendar_event_id !== null, created_at: row.created_at, download_url: fileUrl(row.file_path),
          formatted_file_size: fileSize(Number(row.file_size)), uploader: uploader ? { name: uploader.name } : null,
        };
      }),
    };
  }

  private async tasks(client: clients) {
    const { db } = this.prisma;
    const projects = await db.projects.findMany({ where: { client_id: client.id }, select: NAMED });
    const where = { project_id: { in: projects.map((project) => project.id) } };
    const [count, rows, started, review] = await Promise.all([db.tasks.count({ where }), db.tasks.findMany({ where, ...latest }), setting('projects.progress_in_progress'), setting('projects.progress_review')]);
    const parts = await context().db.task_subtasks.findMany({ where: { task_id: { in: rows.map((row) => row.id) } }, select: { task_id: true, is_completed: true } });
    const byStatus: Record<string, number> = { in_progress: Math.trunc(float(started)), review: Math.trunc(float(review)), completed: 100 };
    return {
      count,
      tasks: rows.map((row) => {
        const own = parts.filter((part) => part.task_id === row.id);
        const { id, name } = projects.find((project) => project.id === row.project_id)!;
        return {
          id: row.id, name: row.name, status: row.status, status_label: TASK[row.status] ?? row.status, priority: row.priority, progress: own.length ? round((own.filter((part) => part.is_completed).length / own.length) * 100, 0) : byStatus[row.status] ?? 0,
          due_date: day(row.due_date), project: { id, name }, url: `/work/tasks/${row.id}`, edit_url: `/work/tasks/${row.id}/edit`,
        };
      }),
    };
  }

  /** Deals, quotes and estimates, each behind its own permission. */
  private async sales(client: clients) {
    const user = currentUser();
    const { db } = this.prisma;
    const own = { client_id: client.id };
    const [quotes, estimates, boqs, deals] = [user.can('finance.price_quotes.view'), !user.isMoneyBlind && user.can('finance.estimates.view'), !user.isMoneyBlind && user.canBoq(), !user.isMoneyBlind && user.can('crm.deals.view')];
    const props: Record<string, unknown> = user.isMoneyBlind ? (quotes ? { can_price_quotes: true } : {}) : { can_price_quotes: quotes, can_estimates: estimates || boqs, can_deals: deals };
    const stats: Record<string, number> = {};
    const made = (time: Date | null) => time && this.scope.iso(time);
    if (deals) {
      const rows = await db.deals.findMany({ where: own, ...latest });
      const people = await this.names(rows.map((row) => row.owner_id));
      stats.deals_count = await db.deals.count({ where: own });
      props.deals = rows.map((row) => ({
        id: row.id, title: row.title, stage: row.stage, stage_label: DEAL_STAGES[row.stage] ?? row.stage, value: money(row.value), currency: row.currency, owner_name: (row.owner_id !== null && people.get(row.owner_id)?.name) || null,
        expected_close_date: day(row.expected_close_date), url: this.url(`/crm/deals/${row.id}`),
      }));
    }
    if (quotes) {
      stats.price_quotes_count = await db.price_quotes.count({ where: own });
      props.priceQuotes = (await db.price_quotes.findMany({ where: own, ...latest })).map((row) => ({ id: row.id, quote_number: row.quote_number, status: row.status, total: money(row.total), currency: row.currency, created_at: made(row.created_at), url: this.url(`/finance/price-quotes/${row.id}`) }));
    }
    if (estimates || boqs) {
      const boq = boqs ? await db.client_boqs.findFirst({ where: own, include: { client_boq_items: { orderBy: [{ group_no: 'asc' }, { sort: 'asc' }] } } }) : null;
      const where = { ...own, deleted_at: null };
      const old = estimates ? await context().db.estimates.findMany({ where, ...latest }) : [];
      stats.estimates_count = (estimates ? await context().db.estimates.count({ where }) : 0) + (boq ? 1 : 0);
      // The BOQ of the journey comes before the older estimates.
      props.estimates = [
        ...(boq ? [{ id: boq.id, number: boq.number, status: boq.status, status_label: boq.status === 'issued' ? 'نهائية' : 'مبدئية', total: boqTotals(boq, boq.client_boq_items).total, currency: 'EGP', created_at: made(boq.created_at), url: this.url(`/leads/${client.id}/boq`) }] : []),
        ...old.map((row) => ({ id: row.id, number: row.estimate_number, status: row.status, total: money(row.total), currency: row.currency, created_at: made(row.created_at), url: this.url(`/finance/estimates/${row.id}`) })),
      ];
    }
    return { props, stats };
  }

  private async log(where: Prisma.client_activitiesWhereInput) {
    const rows = await context().db.client_activities.findMany({ where, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], take: 100 });
    const people = await this.names(rows.map((row) => row.user_id));
    return rows.map((row) => ({ id: row.id, action: row.action, description: row.description, user: (row.user_id !== null && people.get(row.user_id)) || null, created_at: row.created_at && this.scope.iso(row.created_at) }));
  }

  private async details(client: clients) {
    const { db } = this.prisma;
    const pick = (id: bigint | null) => ({ where: { id: id ?? -1n } });
    const [branch, status, sub, helpers, first, readOnly, hasContract] = await Promise.all([
      db.branches.findFirst({ ...pick(client.branch_id), select: NAMED }), db.lead_statuses.findFirst({ ...pick(client.lead_status_id), select: { ...NAMED, key: true, color: true } }), db.lead_sub_statuses.findFirst({ ...pick(client.lead_sub_status_id), select: { name: true } }),
      this.lists.helpers([client]), context().db.client_activities.findFirst({ where: { client_id: client.id, action: 'client_created' }, orderBy: { created_at: 'desc' }, select: { user_id: true } }), this.scope.isReadOnly(client),
      db.contracts.count({ where: { client_id: client.id, status: { in: ['active', 'completed'] } } }),
    ]);
    const people = await this.names([client.assigned_to, client.qualified_by, first?.user_id ?? null]);
    const nameOf = (id: bigint | null | undefined) => (id ? people.get(id)?.name : null) ?? null;
    const [label, color] = CLIENT_STATUSES[client.status] ?? ['غير محدد', 'secondary'];
    const { id, name, company, activity_type, email, phone, address, website, whatsapp, facebook, instagram, tax_number, notes, unit_type, unit_location, unit_finishing, unit_area, lead_status_id, loss_reason, is_qualified, source, priority, assigned_to, created_at, updated_at } = client;
    return {
      id, name, company, activity_type, email, phone, address, website, whatsapp, facebook, instagram, tax_number, status: client.status, notes, unit_type, unit_location, unit_finishing, unit_area, lead_status_id, loss_reason, is_qualified, source, priority, assigned_to, created_at, updated_at,
      project_names: client.project_names ?? [], follow_up_at: client.follow_up_at && this.scope.iso(client.follow_up_at), branch, initials: initials(name), status_label: label, status_color: color, lead_sub_status: sub?.name ?? null, lead_status: status,
      qualified_at: client.qualified_at && this.scope.iso(client.qualified_at), qualifier_name: nameOf(client.qualified_by), assignee_name: nameOf(assigned_to), helper_ids: helpers.get(id)!.map((helper) => helper.id), helper_names: helpers.get(id)!.map((helper) => helper.name),
      creator_name: nameOf(first?.user_id), signed: hasContract > 0 || status?.key === 'done', read_only: readOnly, ...(await this.formSide(client)),
    };
  }

  async page(client: clients) {
    const user = currentUser();
    const blind = user.isMoneyBlind;
    const { db } = this.prisma;
    const own = { client_id: client.id };
    const [journey, mayChange, currency] = await Promise.all([this.journeys.load(client), this.scope.may('update', client), setting('crm.default_currency')]);
    const [files, tasks, sales] = await Promise.all([this.files(client, journey), this.tasks(client), this.sales(client)]);
    const canHistory = user.isAdmin || user.can('clients.history.view');
    const count = { projects: () => db.projects.count({ where: own }), invoices: () => db.invoices.count({ where: own }), contracts: () => db.contracts.count({ where: own }), tickets: () => db.tickets.count({ where: own }) };
    const amounts = blind ? {} : {
      invoices: async () => (await db.invoices.findMany({ where: own, orderBy: [{ invoice_date: 'desc' }, { id: 'desc' }], take: LAST })).map((row) => ({
        id: row.id, invoice_number: row.invoice_number, total: money(row.total), currency: row.currency ?? currency, status: row.status, status_label: INVOICE[row.status] ?? 'غير محدد', invoice_date: day(row.invoice_date), due_date: day(row.due_date), url: `/finance/invoices/${row.id}`, edit_url: `/finance/invoices/${row.id}/edit`,
      })),
      contracts: async () => (await db.contracts.findMany({ where: own, ...latest })).map((row) => ({
        id: row.id, contract_number: row.contract_number, subject: row.subject, value: money(row.value), currency: row.currency ?? currency, status: row.status, status_label: CONTRACT[row.status] ?? row.status, start_date: day(row.start_date), end_date: day(row.end_date), url: `/work/contracts/${row.id}`, edit_url: `/work/contracts/${row.id}/edit`,
      })),
    };
    return {
      can_history: canHistory, client: () => this.details(client), portal_credentials_view: () => this.credentials(client), edit_form: () => (isTrue(web().req.query.edit) && mayChange ? this.lists.editForm(client, mayReassign(user)) : null),
      documents: files.documents, tasks: tasks.tasks, ...amounts,
      projects: async () => (await db.projects.findMany({ where: own, ...latest })).map((row) => ({
        id: row.id, code: row.code, name: row.name, status: row.status, status_label: PROJECT[row.status] ?? row.status, progress: row.progress ?? 0, start_date: day(row.start_date), end_date: day(row.end_date), url: `/projects/${row.id}`, edit_url: `/projects/${row.id}/edit`,
      })),
      tickets: async () => (await db.tickets.findMany({ where: own, ...latest })).map((row) => ({ id: row.id, ticket_number: row.ticket_number, subject: row.subject, status: row.status, status_label: TICKET[row.status] ?? row.status, priority: row.priority, created_at: row.created_at && this.scope.iso(row.created_at), url: `/tickets/${row.id}` })),
      stats: async () => ({ ...sales.stats, projects_count: await count.projects(), tasks_count: tasks.count, ...(blind ? {} : { invoices_count: await count.invoices(), contracts_count: await count.contracts() }), tickets_count: await count.tickets(), documents_count: files.count }),
      activities: () => (canHistory ? this.log({ client_id: client.id, AND: [{ action: { not: 'note' } }, ...(blind ? [WITHOUT_FINANCE] : [])] }) : []),
      note_history: async () => (await this.log({ client_id: client.id, action: 'note' })).map(({ id, description, user: writer, created_at }) => ({ id, note: description, user_name: writer?.name ?? null, created_at })),
      lead_statuses: () => this.statuses.active(), activity_types: () => this.lists.names('activity_type'), loss_reasons: () => this.lists.names('loss_reason'), sources: () => this.lists.names('lead_source'), priorities: () => this.lists.names('priority'),
      journey: () => this.view.steps(client.id), workflow: () => this.view.workflow(journey), visible_stages: journey.visible(user), can_workflow: this.view.mayWork(journey), stage_permissions: this.view.permissions(journey),
      can_assign: mayChange && mayReassign(user), can_manage_workflow: user.isAdmin, can_set_entry: mayReassign(user), can_start_journey: user.isAdmin && !journey.rows.length, sales_owners: () => (mayChange ? this.owners(client) : []), ...sales.props,
    };
  }
}
