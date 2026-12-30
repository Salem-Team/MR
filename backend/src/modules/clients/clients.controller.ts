import { Controller, Get, Logger, Param, Post, Put, Res } from '@nestjs/common';
import type { clients } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NotificationsService } from '../../common/notifications.service';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { text } from '../../common/fields';
import { truthy } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { ClientFile, mayCopyPassword } from './client-file.service';
import { ClientFormReader, PortalAccounts } from './client-form.service';
import { ClientLists } from './client-lists.service';
import { ClientScope } from './client-scope';
import { InspectionCard } from './inspection-card.service';
import { mayReassign, JourneyService } from './journey.service';
import { ClientRecords, Work } from './records.service';

const PORTAL_CREATED = 'client_portal_created';
/** 2027-02-01 10:30 */
const minutes = (time: Date) => time.toISOString().slice(0, 16).replace('T', ' ');

/** The list of clients and leads, the client's file, and the form that adds or changes one. Import, export, files and deleting stay in Laravel. */
@Controller('leads')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class ClientsController {
  private readonly log = new Logger('Clients');
  constructor(
    private readonly web: WebService, private readonly scope: ClientScope, private readonly lists: ClientLists, private readonly file: ClientFile, private readonly form: ClientFormReader, private readonly portal: PortalAccounts,
    private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly notifications: NotificationsService, private readonly card: InspectionCard,
  ) {}

  @Get()
  async index(@Res() _res: Response) {
    const { req: { query }, session } = web();
    const user = currentUser();
    if (!user.canOpenClients) throw new Denied();
    if (typeof query.potential === 'string' && query.potential.trim() && !user.can('leads.view')) throw new Refused();
    // Without the clients page only the leads are theirs.
    if (query.potential !== '1' && !user.can('clients.view')) {
      session.reflash();
      return this.web.redirect(`/leads?${new URLSearchParams({ ...(Object.fromEntries(Object.entries(query).filter(([, value]) => typeof value === 'string' && value !== '')) as Record<string, string>), potential: '1' }).toString()}`);
    }
    const props = await this.lists.page();
    const mayEdit = user.can('clients.edit');
    const wanted = Number.parseInt(text(query.edit), 10);
    return this.web.page('Clients/Index', {
      ...props, can: { create: user.can('clients.create'), edit: mayEdit, delete: user.can('clients.delete'), assign: mayEdit && mayReassign(user), helpers: mayReassign(user) },
      edit_form: text(query.edit).trim() ? await this.editForm(await this.wanted(BigInt(wanted || 0))) : null,
    });
  }
  /** A client asked for in the address bar: a missing one shows the "not found" screen inside the system. */
  private wanted = (id: bigint) => this.scope.open(id, 'update').catch((error: unknown) => { throw error instanceof NotFound ? new NotFound(NOT_FOUND_MESSAGE) : error; });
  private editForm = (client: clients) => this.lists.editForm(client, mayReassign(currentUser()));

  @Get('create')
  @RequirePermission('clients.create')
  create(@Res() _res: Response) {
    return this.web.redirect('/leads?new=1');
  }

  private async changed() {
    await this.records.countsChanged();
    await web().cache.forget('clients_dropdown');
  }

  @Post()
  @RequirePermission('clients.create')
  async store(@Res() _res: Response) {
    const user = currentUser();
    const kind = text((web().req.body as Record<string, unknown> | undefined)?.form) === 'lead' ? 'lead' : 'client';
    const { data, body, helperIds, password } = await this.form.read(kind, null);
    if (user.branchScope !== null) data.branch_id = user.branchScope;
    if (truthy(body.pipeline) && !data.lead_status_id) data.lead_status_id = (await context().db.lead_statuses.findFirst({ where: { is_default: true, ...(user.tenantId === null ? {} : { tenant_id: user.tenantId }) }, select: { id: true } }))?.id ?? null;
    // Only those who may hand clients over choose where the journey starts.
    const entry = mayReassign(user) ? text(body.journey_entry) || null : null;
    const opensPortal = truthy(body.create_portal_account) && password !== null;

    const { client, login } = await this.records.transaction(async (work) => {
      const { client: added, chosen, lost } = await this.records.create(work, data);
      if (!lost) await this.begin(work, added, chosen, entry, entry === '2d3d' ? text(body.journey_cost_type) : null);
      // The journey may have put someone else in charge.
      const now = await work.tx.clients.findUniqueOrThrow({ where: { id: added.id } });
      await this.records.created(work, now);
      const note = (action: string, description: string) => this.records.log(work, now.id, { action, description });
      await note('client_created', 'تم إنشاء بيانات العميل');
      await this.records.syncAssignees(work, now, mayReassign(user) ? helperIds : null, now.assigned_to);
      if (now.follow_up_at) await note('follow_up_changed', `موعد متابعة: ${minutes(now.follow_up_at)}`);
      const name = opensPortal ? await this.portal.open(work, now, password, body.portal_force_password_change === undefined || truthy(body.portal_force_password_change)) : null;
      if (name) await note(PORTAL_CREATED, 'تم إنشاء حساب دخول للعميل (دور عميل — الصلاحيات من إعدادات الدور ويمكن تعديلها)');
      return { client: now, login: name };
    });

    await this.notifications.sendToHolders('leads.view', { type: 'activity', title: 'عميل جديد', message: `${client.name}${client.company ? ` – ${client.company}` : ''}`, path: `/leads/${client.id}`, label: 'عرض العميل' }, true);
    await this.changed();
    if (login && mayCopyPassword()) web().session.flash('portal_credentials', { email: login, has_password: true });
    return this.web.redirect(`/leads/${client.id}`, { success: `تم إنشاء العميل بنجاح.${login ? ` تم تفعيل حساب الدخول للبوابة باسم الدخول: ${login}.` : ''}` });
  }
  /** A journey that cannot start does not lose the client: it is undone on its own and reported. */
  private async begin(work: Work, client: clients, holder: bigint | null, entry: string | null, costType: string | null) {
    const planned = work.after.length;
    await work.tx.$executeRaw`savepoint journey`;
    try {
      await this.journeys.start(work, client, holder, entry, costType);
      await work.tx.$executeRaw`release savepoint journey`;
    } catch (error) {
      await work.tx.$executeRaw`rollback to savepoint journey`;
      work.after.length = planned;
      this.log.error(`Client ${client.id} has no journey`, error instanceof Error ? error.stack : String(error));
    }
  }

  @Get(':id')
  async show(@Res() _res: Response, @Param('id') id: string) {
    return this.web.page('Clients/Show', await this.file.page(await this.scope.open(id)));
  }

  @Get(':id/edit')
  @RequirePermission('clients.edit')
  async edit(@Res() _res: Response, @Param('id') id: string) {
    await this.scope.open(id, 'update');
    return this.web.redirect(`/leads/${id}?edit=1`);
  }

  @Put(':id')
  @RequirePermission('clients.edit')
  async update(@Res() _res: Response, @Param('id') id: string) {
    const user = currentUser();
    const client = await this.scope.find(id);
    const { data, body, helperIds, password } = await this.form.read(await this.lists.kindOf(client), client);
    if (!(await this.scope.may('update', client))) throw new Denied();
    if (user.branchScope !== null) data.branch_id = user.branchScope;

    const saved = await this.records.transaction(async (work) => {
      const next = await this.records.update(work, client, data);
      await this.records.syncAssignees(work, next, mayReassign(user) ? helperIds : null, client.assigned_to);
      await this.records.log(work, client.id, { action: 'client_updated', description: 'تم تحديث بيانات العميل' });
      if (next.follow_up_at?.getTime() !== client.follow_up_at?.getTime()) await this.records.log(work, client.id, { action: 'follow_up_changed', description: next.follow_up_at ? `تم تحديد موعد متابعة: ${minutes(next.follow_up_at)}` : 'تم إلغاء موعد المتابعة' });
      return next;
    });
    if (password && !mayCopyPassword()) throw new Refused();
    const mustChange = body.portal_force_password_change === undefined ? null : truthy(body.portal_force_password_change);
    const touched = await this.records.transaction(async (work) => {
      const account = await this.records.portalUser(saved, work.tx);
      if (account) return this.portal.change(work, account.id, password, mustChange);
      if (!password) return false;
      await this.portal.open(work, saved, password, mustChange ?? true);
      await this.records.log(work, client.id, { action: PORTAL_CREATED, description: 'تم إنشاء حساب دخول للعميل' });
      return true;
    });
    await this.changed();
    return this.web.redirect(`/leads/${id}`, { success: `تم تحديث العميل بنجاح.${touched ? ` تم تحديث إعدادات بوابة العميل${password ? ' وكلمة المرور' : ''}.` : ''}` });
  }

  @Get(':id/portal-password')
  @RequirePermission('clients.copy_portal_credentials')
  async password(@Res() _res: Response, @Param('id') id: string) {
    const account = await this.records.portalUser(await this.scope.open(id));
    const password = account && this.file.password(account);
    return password ? this.web.json({ password }) : this.web.json({ message: 'لا توجد كلمة مرور محفوظة لحساب البوابة.' }, 404);
  }

  @Get(':id/inspection-card')
  async inspection(@Res() _res: Response, @Param('id') id: string) {
    return this.web.json(await this.card.shown(await this.scope.open(id)));
  }
}
