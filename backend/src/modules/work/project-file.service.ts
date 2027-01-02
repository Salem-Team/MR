import { Injectable } from '@nestjs/common';
import { project_attachments, projects } from '@prisma/client';
import { context, currentUser } from '../../common/context';
import { float } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { ClientScope } from '../clients/client-scope';
import { DocumentRules, fileSize, fileUrl, INSPECTION_CARD } from '../clients/documents';
import { JourneyService } from '../clients/journey.service';
import { filled } from '../clients/records.service';
import { STAGE_LABELS } from '../clients/stages';
import { optionNames } from '../crm/people';
import { asked, askedNumber } from '../inventory/lookups';
import { CLOSED, PROJECT_STATUSES } from './labels';
import { ProjectCosts } from './project-costs.service';
import { ProjectSettings } from './project-settings.service';
import { day, hidesBudget, Loaded, Projects, seesActual, seesContracts, shownProgress, url } from './projects.service';

/** Each design card with the client's stage behind it and the kinds of the client's files it shows. */
export const DESIGNS: Record<string, { label: string; stage: string | null; files: string[] }> = {
  design_2d: { label: 'تصميمات 2D', stage: 'design2d', files: ['2d', STAGE_LABELS.design2d!] }, design_3d: { label: 'تصميمات 3D', stage: 'design3d', files: ['3d', STAGE_LABELS.design3d!] },
  technical_drawings: { label: 'اللوحات الفنية', stage: null, files: [] }, measurements: { label: 'المقاسات والمعاينات', stage: null, files: [INSPECTION_CARD] },
};
export const SCHEDULE_STATUSES: Record<string, string> = { pending: 'قيد الانتظار', due: 'مستحق', paid: 'مدفوع', cancelled: 'ملغي' };
export const attachmentLinks = ({ id, project_id: project }: Pick<project_attachments, 'id' | 'project_id'>) => ({ view_url: url(`/projects/${project}/attachments/${id}/view`), download_url: url(`/projects/${project}/attachments/${id}/download`) });

/** The page of one project and the form that opens over it. */
@Injectable()
export class ProjectFile {
  constructor(
    private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly costs: ProjectCosts, private readonly settings: ProjectSettings, private readonly scope: ClientScope,
    private readonly journeys: JourneyService, private readonly documents: DocumentRules,
  ) {}

  private attachments = (id: bigint) => context().db.project_attachments.findMany({ where: { project_id: id, design_type: null }, orderBy: { id: 'asc' } });

  /** What the form needs: for a new project, or to change this one. */
  async form(project: Loaded | null) {
    const hidden = project !== null && hidesBudget(project);
    const clients = await this.projects.pickClients(project?.client_id ?? null);
    const shared = { clients, users: await this.projects.roster(), definition: await this.settings.formFor(hidden), unit_types: await optionNames(this.prisma, 'unit_type') };
    if (project) {
      const { id, code, name, description, government_entity, city, work_type, unit_type, unit_area, site_address, client_id, status, currency, project_manager_id, renewal_note, custom_fields } = project;
      return {
        ...shared, team_member_ids: project.team.map((member) => member.id),
        project: {
          id, code, name, description, government_entity, city, work_type, unit_type, unit_area, site_address, client_id, status, currency, project_manager_id, renewal_note, custom_fields,
          start_date: day(project.start_date), end_date: day(project.end_date), renewal_reminder_date: day(project.renewal_reminder_date), budget: hidden ? null : project.budget,
          attachments: (await this.attachments(id)).map((row) => ({ id: row.id, original_filename: row.original_filename, view_url: attachmentLinks(row).view_url })),
        },
      };
    }
    const chosen = clients.find((client) => client.id === askedNumber('client_id'));
    const sites = currentUser().canOpenClients ? await context().db.clients.findMany({ where: { id: { in: clients.map((client) => client.id) } }, select: { id: true, unit_type: true, unit_area: true, unit_location: true, visit_location: true } }) : [];
    const known = sites.map((row) => [String(row.id), Object.fromEntries(Object.entries({ unit_type: row.unit_type, unit_area: row.unit_area, city: row.unit_location, site_address: row.visit_location }).filter(([, value]) => filled(value)))] as const).filter(([, site]) => Object.keys(site).length);
    return {
      ...shared, client_sites: known.length ? Object.fromEntries(known) : [], preselected_client_id: chosen?.id ?? null, default_project_name: chosen ? [chosen.name, chosen.company].filter(Boolean).join(' — ') : null,
    };
  }

  /** What has to be settled by hand when the project is cancelled. */
  private async commitments(id: bigint): Promise<string | null> {
    const { db } = context();
    const [invoices, contract] = await Promise.all([
      db.invoices.count({ where: { project_id: id, deleted_at: null, status: { notIn: ['draft', 'cancelled', 'paid'] } } }), db.contracts.count({ where: { project_id: id, deleted_at: null, status: 'active' } }),
    ]);
    const parts = [...(invoices ? [`${invoices} فاتورة غير محصلة`] : []), ...(contract ? ['عقد نشط'] : [])];
    return parts.length ? `تنبيه: على المشروع ${parts.join(' و')}، ولن تُلغى تلقائياً. سوِّها بعد الإلغاء.` : null;
  }

  private async contract(id: bigint) {
    const { db } = this.prisma;
    const contract = await db.contracts.findFirst({ where: { project_id: id, ...(currentUser().isPortalClient && { client_id: currentUser().clientId ?? -1n }) }, orderBy: { id: 'desc' } });
    if (!contract) return null;
    const user = currentUser();
    const client = user.canOpenClients ? contract.client_id : null;
    const [schedules, quote] = await Promise.all([
      db.contract_payment_schedules.findMany({ where: { contract_id: contract.id }, orderBy: [{ sort_order: 'asc' }, { id: 'asc' }] }),
      contract.price_quote_id && user.can('finance.price_quotes.view') ? db.price_quotes.findFirst({ where: { id: contract.price_quote_id }, select: { id: true } }) : null,
    ]);
    return {
      number: contract.contract_number, execution_type: contract.execution_type, fee_percent: contract.fee_percent && float(contract.fee_percent), value: float(contract.value), currency: contract.currency,
      payment_schedules: schedules.map((row) => ({ id: row.id, title: row.title, amount: row.amount && float(row.amount), due_date: day(row.due_date), status: row.status, status_label: SCHEDULE_STATUSES[row.status] ?? row.status })),
      links: { contract: url(`/work/contracts/${contract.id}`), price_quote: quote && url(`/finance/price-quotes/${quote.id}`), boq: client && url(`/leads/${client}/boq`), client: client && url(`/leads/${client}`) },
    };
  }

  /** The newest frozen copy of the client's estimate. */
  private async estimate(project: Loaded) {
    const snapshot = await this.prisma.db.project_boqs.findFirst({ where: { project_id: project.id }, orderBy: { id: 'desc' } });
    const by = snapshot && (await this.projects.users([snapshot.frozen_by])).get(snapshot.frozen_by!);
    return {
      canFreeze: currentUser().can('work.projects.boq_freeze'),
      snapshot: snapshot && {
        number: snapshot.number, issued_at: day(snapshot.issued_at), total: float(snapshot.total), estimated_cost: snapshot.estimated_cost && float(snapshot.estimated_cost), currency: project.currency, frozen_by: by?.name ?? null, frozen_at: day(snapshot.frozen_at),
        items: (snapshot.items as Record<string, unknown>[]).map(({ extra: _, ...item }) => item),
      },
    };
  }

  /** The design stages of the project, with what the client's journey already holds for those who may open the client. */
  private async designs(project: projects) {
    const { db } = context();
    const [stages, files] = await Promise.all([
      this.prisma.db.project_design_stages.findMany({ where: { project_id: project.id } }), db.project_attachments.findMany({ where: { project_id: project.id, design_type: { not: null } }, orderBy: { id: 'desc' } }),
    ]);
    const people = await this.projects.users(stages.map((stage) => stage.assignee_id));
    const seen = (await this.projects.clients([project.client_id])).size > 0;
    const client = seen ? await db.clients.findUnique({ where: { id: project.client_id! } }) : null;
    const journey = client && (await this.scope.may('view', client)) ? await this.journeys.load(client) : null;
    const hidden = journey ? this.documents.hiddenTypes(journey.seesFee(currentUser())) : [];
    const wanted = Object.values(DESIGNS).flatMap((design) => design.files).filter((type) => !hidden.includes(type));
    const documents = journey ? await db.client_documents.findMany({ where: { client_id: client!.id, file_type: { in: wanted } }, orderBy: { id: 'desc' } }) : [];
    return Object.entries(DESIGNS).map(([type, design]) => {
      const row = stages.find((stage) => stage.type === type);
      const finished = design.stage !== null && Boolean(journey?.rows.findLast((stage) => stage.stage === design.stage)?.completed_at);
      return {
        type, label: design.label, status: row?.status ?? null, effective_status: row?.status ?? (finished ? 'done' : 'not_started'), assignee_id: row?.assignee_id ?? null, assignee: people.get(row?.assignee_id as bigint)?.name ?? null, due_date: day(row?.due_date ?? null),
        files: files.filter((file) => file.design_type === type).map((file) => ({ id: file.id, name: file.original_filename, size: fileSize(file.file_size, true), ...attachmentLinks(file) })),
        client_files: documents.filter((file) => design.files.includes(file.file_type!)).map((file) => ({ id: file.id, name: file.name || file.original_filename, size: fileSize(file.file_size), view_url: fileUrl(file.file_path) })),
      };
    });
  }

  private async tasks(id: bigint) {
    const { db } = this.prisma;
    const rows = await db.tasks.findMany({ where: { project_id: id }, orderBy: { id: 'asc' } });
    const [people, files, { late }] = await Promise.all([
      this.projects.users(rows.map((row) => row.assigned_to)), context().db.task_attachments.findMany({ where: { task_id: { in: rows.map((row) => row.id) } }, orderBy: { id: 'asc' } }), this.projects.taskFacts(),
    ]);
    const count = (status: string) => rows.filter((row) => row.status === status).length;
    const place = (row: (typeof rows)[number]) => `${CLOSED.includes(row.status) ? 1 : 0}${day(row.due_date) ?? '9999'}`;
    return {
      stats: { total: rows.length - count('cancelled'), completed: count('completed'), in_progress: count('in_progress'), review: count('review'), todo: count('todo') },
      list: [...rows].sort((a, b) => (place(a) < place(b) ? -1 : place(a) > place(b) ? 1 : 0)).map((row) => ({ id: row.id, name: row.name, status: row.status, assignee: people.get(row.assigned_to!)?.name ?? null, due_date: day(row.due_date), overdue: late(row) })),
      files: rows.flatMap((row) => files.filter((file) => file.task_id === row.id).map((file) => ({
        task_id: row.id, task_name: row.name, attachment_id: file.id, original_filename: file.original_filename, view_count: file.view_count, is_completed: file.is_completed,
        view_url: url(`/api/tasks/${row.id}/attachments/${file.id}/view`), download_url: url(`/api/tasks/${row.id}/attachments/${file.id}/download`),
      }))),
    };
  }

  async page(row: projects) {
    const [project] = (await this.projects.load([row])) as [Loaded];
    const user = currentUser();
    const staff = !user.isPortalClient;
    const { id, client, manager } = project;
    const [tasks, attachments, [stages]] = [await this.tasks(id), await this.attachments(id), await this.settings.stagesOf([row])];
    return {
      project: {
        id, code: row.code, name: row.name, cancel_warning: await this.commitments(id), description: row.description, government_entity: row.government_entity, city: row.city, work_type: row.work_type, unit_type: row.unit_type, unit_area: row.unit_area, site_address: row.site_address,
        client: client && { id: client.id, name: client.name, company: client.company, branch: client.branch }, status: row.status, status_label: PROJECT_STATUSES[row.status] ?? row.status, progress: shownProgress(project),
        start_date: day(row.start_date), end_date: day(row.end_date), renewal_reminder_date: day(row.renewal_reminder_date), renewal_note: row.renewal_note, renewal_reminded_at: row.renewal_reminded_at, ...(await this.settings.shownWith(row)), ...(!staff && { custom_values: [] }),
        budget: hidesBudget(project) ? null : row.budget, currency: row.currency, project_manager: manager && { id: manager.id, name: manager.name }, team_members: project.team.map((member) => ({ id: member.id, name: member.name, role: member.role })),
        attachments: attachments.map((file) => ({ id: file.id, original_filename: file.original_filename, file_size: file.file_size, formatted_file_size: fileSize(file.file_size, true), mime_type: file.mime_type, ...attachmentLinks(file) })),
        created_at: row.created_at, updated_at: row.updated_at,
      },
      stages, contract: seesContracts() ? await this.contract(id) : null,
      ...(project.contracts_exists && user.canBoq() ? { projectBoq: await this.estimate(project) } : {}),
      ...(user.can('warehouses.movements.view') ? await this.costs.materials(id) : {}),
      ...(staff ? await this.inventory(id) : {}),
      ...(seesActual() ? { costs: await this.charged(project) } : {}),
      ...(!user.isMoneyBlind && user.can('finance.progress_claims.view') ? { subcontractors: await this.costs.subcontractors(project) } : {}),
      design: await this.designs(row), designUsers: staff && user.can('work.projects.edit') ? await this.projects.roster() : [],
      taskStats: tasks.stats, tasks: user.can('work.tasks.view') ? tasks.list : null, taskAssignees: staff && user.can('work.tasks.create') ? this.projects.assignable(project).map(({ id: person, name }) => ({ id: person, name })) : null,
      project_form: staff && asked('edit') && user.can('work.projects.edit') ? await this.form(project) : null, attachmentsAnalysis: tasks.files,
      can: { edit: staff && user.can('work.projects.edit'), upload: user.can('work.projects.edit'), task_edit: staff && user.can('work.tasks.edit'), task_delete: staff && user.can('work.tasks.delete') },
    };
  }
  /** What the inventory ties to the project; each list only for those who may open its own screen. */
  private async inventory(id: bigint) {
    const user = currentUser();
    const { db } = context();
    const main = user.can('warehouses.main.view');
    const where = { project_id: id, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) };
    const newest = { id: 'desc' } as const;
    return {
      ...(main ? { warehouses: await db.warehouses.findMany({ where: { ...where, deleted_at: null }, orderBy: newest, select: { id: true, name: true, code: true, location: true } }) } : {}),
      ...(main && user.can('warehouses.damage.view') ? {
        damages: (await db.damage_records.findMany({ where, orderBy: newest, include: { inventory_items: { select: { name: true } }, warehouses: { select: { name: true } } } }))
          .map((row) => ({ id: row.id, item: row.inventory_items.name, warehouse: row.warehouses?.name ?? null, quantity: row.quantity, date: day(row.created_at) })),
      } : {}),
      ...(user.can('warehouses.supply_orders.view') ? {
        supplyOrders: (await db.supply_orders.findMany({ where, orderBy: newest })).map((row) => ({ id: row.id, number: row.number, status: row.status, date: day(row.requested_at) })),
      } : {}),
      ...(user.can('workflow.materials.manage') || user.can('workflow.materials.view') ? {
        shortages: (await db.client_materials.findMany({ where: { ...where, availability: { not: 'available' } }, orderBy: newest, include: { supply_orders: { select: { number: true } } } }))
          .map((row) => ({ id: row.id, name: row.name, unit: row.unit, quantity: Number(row.quantity), missing: Number(row.quantity.minus(row.available_qty)), order_number: row.supply_orders?.number ?? null })),
      } : {}),
    };
  }
  private async charged(project: Loaded) {
    const center = await this.prisma.db.cost_centers.findFirst({ where: { project_id: project.id }, select: { code: true, name: true } });
    return { ...(await this.costs.breakdown(project.id)), ...(await this.costs.rows([project]))[0], center };
  }
}
