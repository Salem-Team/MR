import { Controller, Delete, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { clients, Prisma } from '@prisma/client';
import type { Response } from 'express';
import type { CurrentUser } from '../../auth/current-user';
import { OWN_RULE, RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { NOT_FOUND_MESSAGE, ValidationError } from '../../common/errors';
import { every, date, distinct, eachOf, flag, formBody, integer, list, maxItems, nullable, oneOf, parseDay, parseTime, plainForm, present, required, sometimes, string, text } from '../../common/fields';
import { float, truthy } from '../../common/numbers';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { Denied, NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { FinanceLists } from '../finance/lists';
import { activeStatus, assigneeRules, colleague, idOf, idsOf, keysOf, option, paid, realTime, subStatusOf } from './checks';
import { ClientRemoval } from './client-removal.service';
import { ClientScope } from './client-scope';
import { InspectionCard } from './inspection-card.service';
import { JourneyCompletion } from './journey-completion.service';
import { Journey, JourneyService, mayReassign } from './journey.service';
import { ClientData, ClientRecords, Work } from './records.service';
import { COST_TYPES, ENTRIES, JOURNEY, STAGE_LABELS } from './stages';
import { OfferSending } from './offer-sending.service';
import { StagesService } from './stages.service';

const LOSS_REASON = { loss_reason: 'سبب الخسارة مطلوب عند تحويل العميل المحتمل إلى خسارة' };
/** The older list of steps, and the stage each one stands for. */
const JOURNEY_STAGE: Record<string, string> = { site_visit: 'visit', design: 'design2d', drawings: 'design3d', pricing: 'price3d', boq: 'materials' };
const given = (values: Record<string, unknown>) => Object.fromEntries(Object.entries(values).filter(([, value]) => truthy(value)));
export const mayEndJourney = (user: CurrentUser) => user.isAdmin || user.can('clients.end_journey');
export const maySetLocation = (journey: Journey, user: CurrentUser) => mayReassign(user) || journey.holdsStage(user, 'booking', 'visit');
export const NOT_YOURS = 'هذه المرحلة ليست مسؤوليتك';

/** Everything that changes a client from their file or from the list, except the form itself. */
@Controller('leads')
@Screen('signed-in')
@RequirePermission(OWN_RULE)
export class ClientActionsController {
  constructor(
    private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly journeys: JourneyService, private readonly stages: StagesService,
    private readonly completion: JourneyCompletion, private readonly card: InspectionCard, private readonly removal: ClientRemoval, private readonly finance: FinanceLists, private readonly offer: OfferSending,
  ) {}

  private async done(message: string) {
    await this.records.countsChanged();
    return this.web.back({ success: message });
  }
  private async stage(client: clients, stage: string, action: 'act' | 'note' = 'act'): Promise<Journey> {
    const journey = await this.journeys.load(client);
    if (!journey.can(currentUser(), stage, action)) throw new Refused('لا تملك صلاحية هذا الإجراء في المرحلة');
    return journey;
  }
  /** Not back to a page that is no longer theirs: sales after the booking, the technical office after its stage. */
  private async moved(client: clients, message: string) {
    await this.records.countsChanged();
    const user = currentUser();
    if (!(await this.scope.isVisible(client, user)) || (await this.scope.isReadOnly(client, user))) return this.web.redirect('/leads', { success: message });
    return user.hidesProfiles ? this.web.redirect('/technical-office', { success: message }) : this.web.back({ success: message });
  }

  // The list.
  @Patch('bulk/assign')
  @RequirePermission('clients.edit')
  async bulkAssign(@Res() _res: Response) {
    if (!mayReassign(currentUser())) throw new Refused();
    const body = await plainForm((form): ReturnType<typeof assigneeRules> => (form.mode === 'distribute'
      ? { user_ids: required(list), ...eachOf(form, 'user_ids', { '': (every) => sometimes(integer, distinct(every), colleague) }) }
      : { ...assigneeRules(keysOf(form.helper_ids)), assigned_to: present(colleague) }));
    const { ids } = await plainForm((form) => ({ ids: required(list, maxItems(500)), ...eachOf(form, 'ids', { '': () => sometimes(integer) }) }));
    const chosen = [...new Set(idsOf(ids))];
    const seen = new Set(await this.scope.ids(Prisma.sql`${await this.scope.base()} and clients.id in (${Prisma.join(chosen)})`));
    const rows = await context().db.clients.findMany({ where: { id: { in: [...seen] } } });
    for (const row of rows) if (!(await this.scope.may('update', row))) throw new Denied();
    // Handing out in turn follows the order in which they were sent.
    rows.sort((a, b) => chosen.indexOf(a.id) - chosen.indexOf(b.id));
    const turn = body.mode === 'distribute' ? idsOf(body.user_ids)! : null;
    await this.records.transaction(async (work) => {
      for (const [i, row] of rows.entries()) await this.hand(work, row, turn ? { assigned_to: turn[i % turn.length], helper_ids: [] } : body);
    });
    return this.done(`تم تحديث المسؤول لـ ${rows.length} عميل`);
  }
  private async hand(work: Work, client: clients, body: Record<string, unknown>) {
    const saved = await this.records.update(work, client, 'assigned_to' in body ? { assigned_to: idOf(body.assigned_to) } : {});
    await this.records.syncAssignees(work, saved, idsOf(body.helper_ids), client.assigned_to);
  }

  @Delete('bulk')
  @RequirePermission('clients.delete')
  async bulkRemove(@Res() _res: Response) {
    const { ids } = await plainForm((form) => ({ ids: required(list, maxItems(500)), ...eachOf(form, 'ids', { '': () => sometimes(integer) }) }));
    const seen = await this.scope.ids(Prisma.sql`${await this.scope.base()} and clients.id in (${Prisma.join([...new Set(idsOf(ids))])})`);
    const rows = await context().db.clients.findMany({ where: { id: { in: seen } }, orderBy: { id: 'asc' } });
    for (const row of rows) if (!(await this.scope.may('delete', row))) throw new Denied();
    await this.records.transaction((work) => this.removal.remove(work, rows));
    await web().cache.forget('clients_dropdown');
    return this.done(`تم حذف ${rows.length} عميل`);
  }
  @Delete(':id')
  @RequirePermission('clients.delete')
  async remove(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'delete');
    await this.records.transaction((work) => this.removal.remove(work, [client]));
    await Promise.all([web().cache.forget('clients_dropdown'), this.records.countsChanged()]);
    return this.web.redirect('/leads', { success: 'تم حذف العميل بنجاح' });
  }
  @Post(':id/restore')
  @RequirePermission('clients.delete')
  async restore(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.findDeleted(id);
    await this.records.transaction((work) => this.removal.restore(work, client));
    return this.web.redirect('/leads', { success: 'تم استعادة العميل بنجاح' });
  }
  @Delete(':id/force-delete')
  @RequirePermission('clients.delete')
  async erase(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.findDeleted(id);
    await this.records.transaction((work) => this.removal.erase(work, client));
    return this.web.redirect('/leads', { success: 'تم حذف العميل نهائياً' });
  }

  @Patch(':id/assign')
  @RequirePermission('clients.edit')
  async assign(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'update');
    if (!mayReassign(currentUser())) throw new Refused();
    const body = await plainForm((form) => assigneeRules(keysOf(form.helper_ids)));
    await this.records.transaction((work) => this.hand(work, client, body));
    return this.done('تم تحديث المسؤول');
  }

  @Patch(':id/lead-status')
  @RequirePermission('clients.edit')
  async status(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'update');
    const sent = this.idIn('lead_status_id');
    const lost = sent !== client.lead_status_id && (await this.records.needsLossReason(sent));
    const body = await plainForm({ lead_status_id: required(integer, activeStatus(this.prisma, client.lead_status_id)), loss_reason: (lost ? required : nullable)(string(2000)) }, { lead_status_id: 'مرحلة المتابعة مطلوبة', ...LOSS_REASON });
    await this.records.transaction((work) => this.records.update(work, client, { lead_status_id: idOf(body.lead_status_id), ...given({ loss_reason: body.loss_reason }) }));
    return this.done('تم تحديث مرحلة المتابعة');
  }
  /** An id as sent, before the form is checked. */
  private idIn = (field: string) => { const value = text(formBody()[field]); return /^[1-9]\d{0,17}$/.test(value) ? BigInt(value) : null; };

  @Patch(':id/classification')
  @RequirePermission('clients.edit')
  async classify(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'update');
    const { priority, source } = await plainForm({ priority: nullable(every(string(), option(this.prisma, 'priority', client.priority))), source: nullable(every(string(), option(this.prisma, 'lead_source', client.source))) });
    await this.records.transaction((work) => this.records.update(work, client, { priority, source } as ClientData));
    return this.done('تم تحديث بيانات العميل');
  }

  @Post(':id/qualify')
  @RequirePermission('clients.edit')
  async qualify(@Res() _res: Response, @Param('id') id: string) {
    await this.records.qualify(await this.scope.open(id, 'update'), true);
    return this.web.back({ success: 'تم تأهيل العميل' });
  }
  @Delete(':id/qualify')
  @RequirePermission('clients.edit')
  async unqualify(@Res() _res: Response, @Param('id') id: string) {
    await this.records.qualify(await this.scope.open(id, 'update'), false);
    return this.web.back({ success: 'تم إلغاء تأهيل العميل' });
  }

  // The log.
  @Post(':id/activities')
  @RequirePermission('clients.edit')
  async activity(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'update');
    const sent = this.idIn('lead_status_id');
    const body = await plainForm({
      type: required(every(string(), option(this.prisma, 'activity_type'))), note: required(string(2000)), follow_up_at: nullable(date), no_follow_up: sometimes(flag),
      lead_status_id: nullable(integer, activeStatus(this.prisma, client.lead_status_id)), lead_sub_status_id: nullable(integer, subStatusOf(sent ?? client.lead_status_id)),
      loss_reason: ((await this.records.needsLossReason(sent)) ? required : nullable)(string(2000)),
    }, { ...LOSS_REASON, type: 'نوع النشاط مطلوب', note: 'الملاحظة مطلوبة' });
    await this.records.transaction(async (work) => {
      // The text goes to the notes; the activity only records what was done.
      await this.records.log(work, client.id, { action: body.type as string, description: '' });
      const noted = await this.records.addNote(work, client, body.note as string);
      // What was left empty keeps its value, except a follow-up said not to be set.
      const saved = await this.records.update(work, noted, given({ follow_up_at: parseTime(body.follow_up_at), lead_status_id: idOf(body.lead_status_id), lead_sub_status_id: idOf(body.lead_sub_status_id), loss_reason: body.loss_reason }));
      const { follow_up_at: at } = truthy(body.no_follow_up) ? await this.records.update(work, saved, { follow_up_at: null }) : saved;
      const dates = [client, saved, { follow_up_at: at }].map((row) => row.follow_up_at?.getTime());
      if (dates[0] !== dates[1] || dates[1] !== dates[2]) await this.records.log(work, client.id, { action: 'follow_up_changed', description: at ? `تم تحديد موعد متابعة: ${at.toISOString().slice(0, 16).replace('T', ' ')}` : 'تم إلغاء موعد المتابعة' });
    });
    return this.done('تم تسجيل النشاط');
  }

  @Post(':id/notes')
  @RequirePermission('clients.edit')
  async note(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id, 'update');
    const { note } = await plainForm({ note: required(string(5000)) }, { note: 'الملاحظة مطلوبة' });
    await this.records.transaction((work) => this.records.addNote(work, client, note as string));
    return this.web.back({ success: 'تمت إضافة الملاحظة' });
  }

  @Post(':id/workflow/note')
  async stageNote(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const user = currentUser();
    const visible = (await this.journeys.load(client)).visible(user);
    const body = await plainForm({ stage: required(oneOf(...visible)), note: required(string(2000)) }, { note: 'الملاحظة مطلوبة' });
    const [stage, note] = [body.stage as string, body.note as string];
    const journey = await this.stage(client, stage, 'note');
    if (user.hidesProfiles && !journey.held(user).includes(stage)) throw new Refused(NOT_YOURS);
    await this.records.log({ tx: context().db }, client.id, { action: 'stage_note', description: `«${this.stages.logLabel(journey.all, stage)}»: ${note}`, old: note, new: stage });
    return this.web.back({ success: 'تمت إضافة الملاحظة' });
  }

  @Put(':id/journey/:stage')
  @RequirePermission('clients.edit')
  async step(@Res() _res: Response, @Param('id') id: string, @Param('stage') stage: string) {
    const client = await this.scope.open(id, 'update');
    if (!Object.hasOwn(JOURNEY, stage)) throw new NotFound(NOT_FOUND_MESSAGE);
    const { open, holds } = await this.stage(client, JOURNEY_STAGE[stage]!).then((journey) => ({ open: journey.open, holds: journey.holds(currentUser()) }));
    if (open && !mayReassign(currentUser()) && !holds) throw new Refused(NOT_YOURS);
    const body = await plainForm({ completed_at: nullable(date), note: nullable(string(2000)) });
    await this.records.transaction(async (work) => {
      const key = { client_id: client.id, stage };
      const old = await work.tx.client_journey_stages.findFirst({ where: key });
      const row = { completed_at: 'completed_at' in body ? parseDay(body.completed_at) : old?.completed_at ?? null, note: 'note' in body ? (body.note as string | null) : old?.note ?? null };
      if (old && old.completed_at?.getTime() === row.completed_at?.getTime() && old.note === row.note) return;
      const now = this.records.now();
      if (old) await work.tx.client_journey_stages.update({ where: { id: old.id }, data: { ...row, updated_at: now } });
      else await work.tx.client_journey_stages.create({ data: { ...key, ...row, tenant_id: currentUser().tenantId, created_at: now, updated_at: now } });
      await this.records.log(work, client.id, { action: 'journey_updated', description: `${JOURNEY[stage]}: ${row.completed_at ? `تم الإنجاز بتاريخ ${row.completed_at.toISOString().slice(0, 10)}` : 'لم تنجز بعد'}${truthy(row.note) ? ` — ${row.note}` : ''}` });
    });
    return this.web.back({ success: 'تم تحديث رحلة العميل' });
  }

  // The journey.
  @Post(':id/workflow/complete')
  async complete(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const journey = await this.journeys.load(client);
    const { stage, visit_at: at, visit_location: place } = await plainForm({ stage: nullable(oneOf(...journey.keys)), visit_at: nullable(realTime), visit_location: nullable(string(2048)) }) as Record<string, string | null | undefined>;
    const open = stage ?? journey.rows.find((row) => !row.completed_at)?.stage;
    if (open && !journey.can(currentUser(), open, 'act')) throw new Refused('لا تملك صلاحية هذا الإجراء في المرحلة');
    const next = await this.completion.complete(client, stage ?? null, (stage ?? 'booking') === 'booking' && at ? { visit_at: at } : {});
    if (open === 'visit') this.card.generateLater(client);
    const saved = await context().db.clients.findUniqueOrThrow({ where: { id: client.id } });
    if (open === 'booking' && place) await this.records.transaction((work) => this.records.update(work, saved, { visit_location: place }));
    const to = next?.user_id ? await this.journeys.handover(await this.journeys.load(saved), next.stage) : null;
    return this.moved(saved, `تم إنهاء المرحلة${to ? ` وإسناد «${to.label}» إلى ${to.department ?? to.receiver}` : ''}`);
  }
  @Post(':id/workflow/fields')
  async fields(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const { stage } = await plainForm({ stage: required(oneOf(...(await this.journeys.load(client)).visible(currentUser()))) });
    await this.stage(client, stage as string);
    await this.completion.saveFields(client, stage as string);
    return this.web.back({ success: 'تم حفظ بيانات المرحلة' });
  }
  @Post(':id/workflow/price3d-paid')
  async payPrice3d(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'price3d');
    const body = await this.finance.receipt();
    await this.completion.payPrice3d(client, float(body.amount), body);
    return this.web.back({ success: 'تم تأكيد استلام المبلغ' });
  }

  /** The offer went to the client: by mail from here, or on WhatsApp from the employee's own phone. */
  @Post(':id/workflow/offer-sent')
  async offerSent(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'offer');
    await this.offer.sent(client, (await plainForm({ channel: nullable(oneOf('email', 'whatsapp')) })).channel === 'whatsapp' ? 'whatsapp' : 'email');
    return this.web.back({ success: 'تم تأكيد الإرسال للعميل' });
  }

  @Post(':id/workflow/visit-location')
  async location(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    if (!maySetLocation(await this.journeys.load(client), currentUser())) throw new Refused();
    const { visit_location: place } = await plainForm({ visit_location: required(string(2048)) }, { visit_location: 'اللوكيشن مطلوب' });
    await this.records.transaction(async (work) => {
      await this.records.update(work, client, { visit_location: place as string });
      await this.records.log(work, client.id, { action: 'workflow_updated', description: `لوكيشن المعاينة: ${place as string}` });
    });
    return this.web.back({ success: 'تم حفظ اللوكيشن' });
  }

  @Post(':id/workflow/visit-fee')
  async visitFee(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'visit');
    await this.journeys.recordVisitFee(client, float((await plainForm({ amount: paid })).amount));
    return this.web.back({ success: 'تم تسجيل رسوم المعاينة' });
  }
  @Post(':id/workflow/visit-free')
  async visitFree(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'visit');
    await this.journeys.waiveVisitFee(client);
    return this.web.back({ success: 'تم تسجيل المعاينة مجانية' });
  }
  @Post(':id/workflow/price3d')
  async price3d(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'price3d');
    await this.journeys.recordPrice3d(client, float((await plainForm({ amount: paid })).amount));
    return this.web.back({ success: 'تم تسجيل عرض سعر 3D' });
  }

  @Post(':id/workflow/meeting')
  async meeting(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await this.stage(client, 'meeting');
    const attendees = (await this.journeys.attendees(client.tenant_id)).map((person) => String(person.id));
    const rules = {
      meeting_at: nullable(realTime), meeting_mode: nullable(oneOf('online', 'offline')), cost_type: nullable(oneOf(...Object.keys(COST_TYPES))), notes: nullable(string(2000)), outcome: nullable(string(2000)),
      held: sometimes(flag), attendee_id: nullable(integer, oneOf(...attendees)),
    };
    const body = await plainForm(rules);
    await this.journeys.recordMeeting(client, Object.fromEntries(Object.keys(rules).filter((key) => key in body).map((key) => [key, body[key]])));
    return this.web.back({ success: 'تم حفظ بيانات الاجتماع' });
  }

  @Post(':id/workflow/reassign')
  async reassign(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const body = await plainForm((form) => { const { assigned_to: _, ...helpers } = assigneeRules(keysOf(form.helper_ids)); return { user_id: required(integer), ...helpers }; });
    const { db } = context();
    // A department manager chooses who does the stage, not who helps.
    const limited = (await this.journeys.candidates(db, await this.journeys.load(client), currentUser())) !== null;
    const to = BigInt(text(body.user_id));
    if (!(await db.users.count({ where: { id: to, tenant_id: client.tenant_id, deleted_at: null } }))) throw new NotFound(NOT_FOUND_MESSAGE);
    await this.journeys.reassign(client, to);
    const saved = await db.clients.findUniqueOrThrow({ where: { id: client.id } });
    await this.records.transaction((work) => this.records.syncAssignees(work, saved, limited ? null : idsOf(body.helper_ids), client.assigned_to));
    return this.moved(saved, 'تم تغيير المسؤول');
  }

  @Post(':id/workflow/rewind')
  async rewind(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    const { stage } = await plainForm({ stage: required(oneOf(...(await this.journeys.load(client)).keys)) });
    await this.journeys.rewind(client, stage as string);
    return this.moved(client, 'تم إرجاع العميل للمرحلة');
  }

  @Post(':id/workflow/end')
  async end(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    if (!mayEndJourney(currentUser())) throw new Refused();
    const { stage, reason } = await plainForm({ stage: required(string()), reason: nullable(string(500)) });
    await this.journeys.end(client, stage as string, (reason ?? null) as string | null);
    return this.moved(client, 'تم إنهاء رحلة العميل');
  }

  @Post(':id/workflow/start')
  async start(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    await plainForm({ stage: nullable(oneOf('data')) });
    if (!currentUser().isAdmin && !currentUser().can('clients.create')) throw new Refused();
    await this.records.transaction((work) => this.journeys.start(work, client));
    return this.done('تم بدء رحلة العميل');
  }

  @Post(':id/workflow/entry')
  async entry(@Res() _res: Response, @Param('id') id: string) {
    const client = await this.scope.open(id);
    if (!mayReassign(currentUser())) throw new Refused();
    const body = await plainForm((form) => ({ entry: required(oneOf(...Object.keys(ENTRIES))), cost_type: (form.entry === '2d3d' ? required : nullable)(oneOf(...Object.keys(COST_TYPES))) }), { cost_type: 'اختر طريقة التسعير' });
    await this.journeys.enter(client, body.entry as string, body.entry === '2d3d' ? (body.cost_type as string) : null);
    return this.done('تم نقل العميل');
  }

  /** The client's answer to the latest version of the 2D or 3D design. */
  @Post(':id/documents/:document/review')
  async review(@Res() _res: Response, @Param('id') id: string, @Param('document') documentId: string) {
    const client = await this.scope.find(id);
    const { db } = context();
    const document = await db.client_documents.findUnique({ where: { id: BigInt(documentId) } });
    if (!document || document.tenant_id !== client.tenant_id) throw new NotFound();
    if (!(await this.scope.may('view', client))) throw new Denied();
    if (document.client_id !== client.id) throw new Refused('المستند لا ينتمي لهذا العميل.');
    const user = currentUser();
    const is3d = document.file_type === STAGE_LABELS.design3d;
    if (!this.journeys.mayReview(await this.journeys.load(client), user, is3d ? 'design3d' : 'design2d')) throw new Refused(NOT_YOURS);
    const body = await plainForm((form) => ({ status: required(oneOf('approved', 'revision')), note: (form.status === 'revision' ? required : nullable)(string(2000)) }), { note: 'اكتب التعديل المطلوب' });
    const versions = await db.client_documents.findMany({ where: { client_id: client.id, file_type: is3d ? document.file_type : '2d' }, orderBy: { id: 'asc' }, select: { id: true } });
    const kind = is3d ? '3D' : '2D';
    if (versions.at(-1)?.id !== document.id) throw new ValidationError({ status: [`يمكن تسجيل الرد على آخر نسخة ${kind} فقط`] });
    const note = body.status === 'revision' ? (body.note as string) : null;
    const now = this.records.now();
    await db.client_documents.update({ where: { id: document.id }, data: { review_status: body.status as string, review_note: note, reviewed_by: user.id, reviewed_at: now, updated_at: now } });
    await this.records.log({ tx: db }, client.id, { action: 'document_reviewed', description: `${note ? 'العميل طلب تعديل' : 'العميل وافق'} على تصميم ${kind} v${versions.length}${note ? ` — ${note}` : ''}`, subject: ['ClientDocument', document.id] });
    return this.web.back({ success: 'تم تسجيل رد العميل' });
  }
}
