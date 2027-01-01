import { Controller, Get, Param, Post, Put, Res } from '@nestjs/common';
import type { clients } from '@prisma/client';
import type { Response } from 'express';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NotificationsService } from '../../common/notifications.service';
import { NOT_FOUND_MESSAGE } from '../../common/errors';
import { clockTime, flag, nullable, plainForm, sometimes, string, text } from '../../common/fields';
import { Exports, PDF_FAILED } from '../../common/exports.service';
import { PdfPrinter } from '../../common/pdf';
import { writeCsvParts } from '../../common/sheets';
import { truthy } from '../../common/numbers';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { realTime } from './checks';
import { ClientFile, mayCopyPassword } from './client-file.service';
import { ClientFormReader, PortalAccounts } from './client-form.service';
import { ClientLists } from './client-lists.service';
import { ClientPapers } from './client-papers.service';
import { ClientScope } from './client-scope';
import { InspectionCard } from './inspection-card.service';
import { mayReassign, JourneyService } from './journey.service';
import { ClientRecords } from './records.service';

const PORTAL_CREATED = 'client_portal_created';
/** 2027-02-01 10:30 */
const minutes = (time: Date) => time.toISOString().slice(0, 16).replace('T', ' ');

/** The list of clients and leads, the client's file, and the form that adds or changes one. */
@Controller('leads')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class ClientsController {
  constructor(
    private readonly web: WebService, private readonly scope: ClientScope, private readonly lists: ClientLists, private readonly file: ClientFile, private readonly form: ClientFormReader, private readonly portal: PortalAccounts,
    private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly notifications: NotificationsService, private readonly card: InspectionCard,
    private readonly papers: ClientPapers, private readonly exports: Exports, private readonly printer: PdfPrinter,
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
      if (!lost) await this.records.attempt(work, `Client ${added.id} has no journey`, () => this.journeys.start(work, added, chosen, entry, entry === '2d3d' ? text(body.journey_cost_type) : null));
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

    await this.notifications.sendToHolders('leads.view', { type: 'activity', title: 'عميل جديد', message: `${client.name}${client.company ? ` – ${client.company}` : ''}`, path: `/leads/${client.id}`, label: 'عرض العميل' }, null);
    await this.changed();
    if (login && mayCopyPassword()) web().session.flash('portal_credentials', { email: login, has_password: true });
    return this.web.redirect(`/leads/${client.id}`, { success: `تم إنشاء العميل بنجاح.${login ? ` تم تفعيل حساب الدخول للبوابة باسم الدخول: ${login}.` : ''}` });
  }

  /** Everything about one client, as PDF, a page to print (`format=html`) or a file for Excel. */
  @Get(':id/export') @RequirePermission('clients.export')
  async exportFile(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.find(id);
    if (currentUser().isMoneyBlind) throw new Refused();
    if (!(await this.scope.may('view', client))) throw new Denied();
    const format = text(web().req.query.format ?? 'pdf').toLowerCase();
    if (format === 'html') return this.web.printed(String(await this.papers.filePage(client)));
    const name = `client_${client.id}_${this.records.now().toISOString().slice(0, 19).replace('T', '_').replaceAll(':', '-')}`;
    if (format !== 'pdf') return this.web.download(await this.exports.named(name, 'csv'), 'application/vnd.ms-excel; charset=UTF-8', Buffer.from(writeCsvParts(await this.papers.fileParts(client))));
    const bytes = await this.printer.print(await this.papers.filePage(client));
    return bytes ? this.exports.send(name, 'pdf', bytes) : this.web.back({ error: PDF_FAILED });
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
  @Post(':id/inspection-card')
  async saveInspection(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const refused = await this.card.mayBeSaved(client);
    if (refused) return this.web.json({ message: refused }, 422);
    const body = await plainForm({
      client_name: nullable(string(120)), client_phone: nullable(string(40)), address: nullable(string(200)), area: nullable(string(60)), location: nullable(string(2048)), visit_at: nullable(realTime), visit_to: nullable(clockTime()),
      engineer_name: nullable(string(80)), engineer_phone: nullable(string(40)), delivery_text: nullable(string(80)), delivery_note: nullable(string(80)), bullets: nullable(string(1000)), generate: sometimes(flag),
    });
    await this.card.save(client, body);
    if (truthy(body.generate) && !(await this.card.generate(client))) return this.web.json({ message: 'حُفظت البيانات، لكن تعذّر إنشاء ملف PDF' }, 503);
    return this.web.json(await this.card.shown(client));
  }
  @Get(':id/inspection-card/pdf')
  async inspectionPdf(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const bytes = await this.card.pdf(client);
    if (!bytes) return this.web.json({ message: 'تعذّر إنشاء ملف PDF' }, 503);
    const saved = truthy(web().req.query.download);
    // It changes with every save.
    return this.web.download(saved ? `بطاقة_معاينة_${client.id}.pdf` : `inspection-card-${client.id}.pdf`, 'application/pdf', bytes, { inline: !saved, headers: { 'Cache-Control': 'no-store, private' } });
  }
}
