import { Controller, Delete, Get, HttpCode, Param, Patch, Post, Put, Res } from '@nestjs/common';
import { Prisma, tickets } from '@prisma/client';
import type { Response } from 'express';
import { RequirePermission } from '../../auth/auth.guard';
import { context, currentUser, web } from '../../common/context';
import { dayText, secondText } from '../../common/dates';
import { EMPTY, Exports } from '../../common/exports.service';
import { exists, flag, nullable, oneOf, required, say, sometimes, string, text, validForm } from '../../common/fields';
import { filtersOf, pageOf, paginate, perPageOf } from '../../common/paginate';
import { harmless } from '../../common/sheets';
import { TenantPrisma } from '../../prisma/databases';
import { Screen } from '../../web/screen';
import { NotFound, Refused } from '../../web/web-errors';
import { WebService } from '../../web/web.service';
import { idOf } from '../clients/checks';
import { all, any, ClientScope, Sql } from '../clients/client-scope';
import { ClientRecords } from '../clients/records.service';
import { asked, askedId, contains, flagged, onDays } from '../inventory/lookups';
import { Projects } from '../work/projects.service';

const { sql, join, raw } = Prisma;
const HOME = '/tickets';
const [VIEW, CREATE, EDIT, DELETE] = ['tickets.view', 'tickets.create', 'tickets.edit', 'tickets.delete'] as const;
const STAFF = ['superadmin', 'admin', 'staff', 'hr'];
const HELPERS = [...STAFF, 'employee', 'partner'];
type Look = [label: string, color: string];
const STATUSES: Record<string, Look> = { open: ['مفتوحة', 'yellow'], pending: ['معلقة', 'orange'], resolved: ['محلولة', 'green'], closed: ['مغلقة', 'gray'] };
const PRIORITIES: Record<string, Look> = { low: ['منخفضة', 'gray'], medium: ['متوسطة', 'blue'], high: ['عالية', 'orange'], urgent: ['عاجلة', 'red'] };
const TYPES: Record<string, string> = { support: 'دعم فني', bug: 'خلل تقني', feature: 'طلب ميزة', inquiry: 'استفسار', complaint: 'شكوى', general: 'عام' };
const CHOICES = { types: Object.entries(TYPES).map(([value, label]) => ({ value, label })), priorities: Object.entries(PRIORITIES).map(([value, [label]]) => ({ value, label })) };
const LONGEST = 65_535;
const REOPENED = { status: 'open', resolved_at: null, closed_at: null, resolution_notes: null };
const long = (what: string, most = LONGEST) => say(`${what} (الحد الأقصى ${most} حرفاً).`, string(most));

interface Row extends tickets { requester: string | null; requester_email: string | null; agent: string | null; client: string | null; company: string | null; answered_by: bigint | null; messages_count: bigint }

/** Support tickets. The people of the client portal stay in Laravel. */
@Controller('tickets')
@Screen('signed-in')
@RequirePermission(VIEW)
export class TicketsController {
  constructor(private readonly web: WebService, private readonly prisma: TenantPrisma, private readonly projects: Projects, private readonly scope: ClientScope, private readonly records: ClientRecords, private readonly exports: Exports) {}

  private seesAll = () => currentUser().isSuperAdmin || currentUser().can('tickets.view_all');
  /** Without "all tickets": those the user opened or was given. */
  private visible = (): Sql => all(sql`t.deleted_at is null`, this.projects.own('t'), currentUser().isPortalClient ? (currentUser().clientId === null ? sql`t.requester_id = ${currentUser().id}` : sql`t.client_id = ${currentUser().clientId}`) : this.seesAll() ? sql`true` : any(sql`t.requester_id = ${currentUser().id}`, sql`t.assigned_to = ${currentUser().id}`));

  private filters(): Sql {
    const search = asked('search');
    const chosen = ['status', 'priority', 'type'].filter((name) => asked(name) && asked(name) !== 'all').map((name) => sql`t.${raw(name)} = ${asked(name)}`);
    const agent = askedId('assigned_to');
    return all(
      this.visible(), ...chosen, ...(agent === null ? [] : [sql`t.assigned_to = ${agent}`]), ...onDays('t.created_at', asked('date_from'), asked('date_to')),
      ...(search ? [any(contains(search, 't.subject', 't.ticket_number', 't.description'), sql`exists (select 1 from users u where u.id = t.requester_id and u.deleted_at is null and ${contains(search, 'u.name')})`)] : []),
    );
  }
  private rows = async (where: Sql, tail: Sql = Prisma.empty) => context().db.$queryRaw<Row[]>`
    select t.*, r.name as requester, r.email as requester_email, a.name as agent, clients.name as client, clients.company,
      (select m.user_id from ticket_messages m where m.ticket_id = t.id order by m.created_at desc, m.id desc limit 1) as answered_by, (select count(*) from ticket_messages m where m.ticket_id = t.id) as messages_count
    from tickets t left join users r on r.id = t.requester_id and r.deleted_at is null left join users a on a.id = t.assigned_to and a.deleted_at is null left join clients on clients.id = t.client_id and ${await this.scope.base()}
    where ${where} ${tail}`;

  private async find(id: string): Promise<tickets> {
    const ticket = await this.prisma.db.tickets.findFirst({ where: { id: BigInt(id) } });
    if (!ticket) throw new NotFound();
    return ticket;
  }
  private ownClient({ client_id: client }: tickets) {
    const user = currentUser();
    if (user.isPortalClient && (client === null || client !== user.clientId)) throw new Refused('Unauthorized: You can only view your own client tickets.');
  }
  private agents = (roles: string[]) => this.prisma.db.users.findMany({ where: { role: { in: roles } }, orderBy: { name: 'asc' }, select: { id: true, name: true } });
  private shown = (row: Row) => ({
    id: row.id, ticketNumber: row.ticket_number, subject: row.subject, description: row.description, requester: { id: row.requester_id, name: row.requester, email: row.requester_email, company: row.company ?? '' },
    status: row.status, statusLabel: STATUSES[row.status]![0], statusColor: STATUSES[row.status]![1], priority: row.priority, priorityLabel: PRIORITIES[row.priority]![0], priorityColor: PRIORITIES[row.priority]![1],
    type: row.type, typeLabel: TYPES[row.type ?? 'general'] ?? row.type, category: row.category, requestedOn: row.created_at, lastResponse: row.last_response_at,
  });

  @Get('export') @RequirePermission(VIEW, 'tickets.export')
  async export(@Res() _res: Response) {
    const rows = await this.rows(this.filters(), sql`order by t.created_at desc, t.id desc`);
    if (!rows.length) return this.exports.refuse(EMPTY, 'لا توجد بيانات');
    const line = (row: Row) => [
      row.ticket_number, row.subject, row.requester, row.requester_email, STATUSES[row.status]?.[0] ?? row.status, PRIORITIES[row.priority]?.[0] ?? row.priority, TYPES[row.type ?? 'general'] ?? row.type, row.agent ?? 'غير معين', row.created_at && secondText(row.created_at),
    ].map((value) => `"${harmless(value ?? '').replaceAll('"', '""')}"`).join(',');
    const stamp = secondText(this.records.now()).replace(' ', '_').replaceAll(':', '-');
    return this.web.download(await this.exports.named(`tickets_${stamp}`, 'csv'), 'text/csv; charset=UTF-8', Buffer.from(['\uFEFFرقم التذكرة,الموضوع,الطالب,البريد الإلكتروني,الحالة,الأولوية,النوع,الوكيل,تاريخ الإنشاء', ...rows.map(line), ''].join('\n')));
  }
  @Get()
  async index(@Res() _res: Response) {
    const { req } = web();
    const user = currentUser();
    const perPage = perPageOf(req, 15);
    const where = this.filters();
    const [rows, [found], [stats], agents] = await Promise.all([
      this.rows(where, sql`order by t.created_at desc, t.id desc limit ${perPage} offset ${(pageOf(req) - 1) * perPage}`), context().db.$queryRaw<{ total: bigint }[]>`select count(*) total from tickets t where ${where}`,
      context().db.$queryRaw<Record<string, bigint>[]>`select count(*) total, ${join(Object.keys(STATUSES).map((status) => sql`count(*) filter (where status = ${status}) as ${raw(`"${status}"`)}`))} from tickets t where ${this.visible()}`, this.agents(HELPERS),
    ]);
    return this.web.page('Tickets/Index', {
      tickets: paginate(req, rows.map((row) => ({
        ...this.shown(row), agent: row.agent ?? 'غير معين', agentId: row.assigned_to, hasNewResponse: row.last_response_at !== null && row.answered_by !== null && row.answered_by !== row.requester_id, messagesCount: row.messages_count,
      })), Number(found!.total), perPage), stats, agents,
      filters: filtersOf(req, ['search', 'status', 'priority', 'type', 'assigned_to', 'date_from', 'date_to']), can: { create: user.can(CREATE), edit: user.can(EDIT), delete: user.can(DELETE), export: user.can('tickets.export'), view_all: this.seesAll() },
    });
  }

  @Get('create') @RequirePermission(VIEW, CREATE)
  async create(@Res() _res: Response) { return this.web.page('Tickets/Create', { agents: await this.agents(STAFF), ...CHOICES }); }

  @Get(':id')
  async show(@Param('id') id: string, @Res() _res: Response) {
    const user = currentUser();
    const ticket = await this.find(id);
    this.ownClient(ticket);
    if (!user.isPortalClient && !this.seesAll() && ticket.requester_id !== user.id && ticket.assigned_to !== user.id) throw new Refused('Unauthorized: You can only view your own or assigned tickets.');
    const [[row], messages, agents] = await Promise.all([
      this.rows(sql`t.id = ${ticket.id}`), context().db.ticket_messages.findMany({ where: { ticket_id: ticket.id, ...(user.isPortalClient && { is_internal: false }) }, orderBy: [{ created_at: 'desc' }, { id: 'desc' }], include: { users: { select: { id: true, name: true, email: true, role: true } } } }),
      user.isSuperAdmin || HELPERS.includes(user.role) ? this.agents(HELPERS) : null,
    ]);
    return this.web.page('Tickets/Show', {
      replyMessageMaxChars: LONGEST,
      ticket: {
        ...this.shown(row!), agent: row!.agent === null ? null : { id: row!.assigned_to, name: row!.agent }, client: row!.client === null ? null : { id: row!.client_id, name: row!.client, company: row!.company },
        resolvedAt: row!.resolved_at, closedAt: row!.closed_at, resolutionNotes: row!.resolution_notes,
      },
      messages: messages.map(({ id: key, message, is_internal: isInternal, attachments, created_at: createdAt, users }) => ({ id: key, message, isInternal, attachments, createdAt, user: users })), agents,
    });
  }

  @Get(':id/edit') @RequirePermission(VIEW, EDIT)
  async edit(@Param('id') id: string, @Res() _res: Response) {
    const { ticket_number: ticketNumber, subject, description, status, priority, type, category, assigned_to, client_id, ...ticket } = await this.find(id);
    return this.web.page('Tickets/Edit', { ticket: { id: ticket.id, ticketNumber, subject, description, status, priority, type, category, assigned_to, client_id }, agents: await this.agents(STAFF), ...CHOICES });
  }

  // Changes

  private async form(isNew: boolean) {
    const own = { tenant_id: currentUser().tenantId ?? undefined };
    const form = await validForm({
      subject: required(string(), say('يجب ألا يتجاوز موضوع التذكرة 255 حرفاً.', string(255))), description: (isNew ? required : nullable)(string(), long('وصف التذكرة طويل جداً')), priority: required(say('الأولوية المحددة غير صالحة.', oneOf(...Object.keys(PRIORITIES)))),
      ...(!isNew && { status: required(say('حالة التذكرة غير صالحة.', oneOf(...Object.keys(STATUSES)))) }), type: nullable(string(), say('نوع التذكرة غير صالح.', oneOf(...Object.keys(TYPES)))), category: nullable(string(100)),
      assigned_to: nullable(say('الوكيل المحدد غير موجود.', exists('users', own))), client_id: nullable(say('العميل المحدد غير موجود.', exists('clients', own))), ...(!isNew && { resolution_notes: nullable(string(), long('ملاحظات الحل طويلة جداً')) }),
    }, { subject: 'موضوع التذكرة مطلوب.', description: 'وصف التذكرة مطلوب.', priority: 'أولوية التذكرة مطلوبة.', status: 'حالة التذكرة مطلوبة.' });
    const words = (name: string) => form[name] as string | null | undefined;
    return {
      subject: text(form.subject), description: words('description') ?? undefined, priority: text(form.priority), type: words('type'), category: words('category'),
      ...(form.assigned_to !== undefined && { assigned_to: idOf(form.assigned_to) }), ...(form.client_id !== undefined && { client_id: idOf(form.client_id) }), ...(!isNew && { status: text(form.status), resolution_notes: words('resolution_notes') }),
    };
  }

  @Post() @RequirePermission(VIEW, CREATE)
  async store(@Res() _res: Response) {
    const { description = '', ...form } = await this.form(true);
    const user = currentUser();
    if (user.isPortalClient && user.clientId !== null) form.client_id = user.clientId;
    const now = this.projects.now();
    const day = `TKT${dayText(now).replaceAll('-', '')}`;
    const id = await this.records.transaction(async (work) => {
      const { tx } = work;
      // One number after the other: numbers are shared by all companies of the database.
      await tx.$executeRaw`select pg_advisory_xact_lock(hashtext('ticket_number'))`;
      const [last] = await tx.$queryRaw<{ number: string }[]>`select ticket_number as number from tickets where ticket_number like ${`${day}%`} order by ticket_number desc limit 1`;
      const number = day + String(Number(last?.number.slice(-4) ?? 0) + 1).padStart(4, '0');
      const ticket = await tx.tickets.create({ data: { ...form, tenant_id: user.tenantId, description, ticket_number: number, requester_id: user.id, last_response_at: now, created_at: now, updated_at: now } });
      if (ticket.client_id) await this.records.log(work, ticket.client_id, { action: 'ticket_created', description: `تم إنشاء تذكرة شكوى: ${number} - ${ticket.subject}`, new: number, subject: ['Ticket', ticket.id] });
      await tx.ticket_messages.create({ data: { ticket_id: ticket.id, user_id: user.id, message: description, is_internal: false, created_at: now, updated_at: now } });
      return ticket.id;
    });
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم إنشاء التذكرة بنجاح' });
  }

  private save = (ticket: tickets, data: Prisma.ticketsUncheckedUpdateManyInput) => this.prisma.db.tickets.updateMany({ where: { id: ticket.id }, data: { ...data, updated_at: this.projects.now() } });

  @Put(':id') @RequirePermission(VIEW, EDIT)
  async update(@Param('id') id: string, @Res() _res: Response) {
    const ticket = await this.find(id);
    await this.save(ticket, await this.form(false));
    return this.web.redirect(`${HOME}/${id}`, { success: 'تم تحديث التذكرة بنجاح' });
  }
  @Delete(':id') @RequirePermission(VIEW, DELETE)
  async destroy(@Param('id') id: string, @Res() _res: Response) {
    await this.save(await this.find(id), { deleted_at: this.projects.now() });
    return this.web.redirect(HOME, { success: 'تم حذف التذكرة بنجاح' });
  }

  @Post(':id/reply') @HttpCode(200) @RequirePermission(VIEW, EDIT)
  async reply(@Param('id') id: string, @Res() _res: Response) {
    const ticket = await this.find(id);
    this.ownClient(ticket);
    const form = await validForm({ message: required(string(), long('نص الرد طويل جداً')), is_internal: sometimes(flag) }, { message: 'نص الرد مطلوب.' });
    const [user, now] = [currentUser(), this.projects.now()];
    await this.records.transaction(async ({ tx }) => {
      await tx.ticket_messages.create({ data: { ticket_id: ticket.id, user_id: user.id, message: text(form.message), is_internal: !user.isPortalClient && flagged(form.is_internal), created_at: now, updated_at: now } });
      // An answer from who asked opens it again.
      await tx.tickets.updateMany({ where: { id: ticket.id }, data: { last_response_at: now, updated_at: now, ...(['closed', 'resolved'].includes(ticket.status) && ticket.requester_id === user.id && REOPENED) } });
    });
    return this.web.back({ success: 'تم إضافة الرد بنجاح' });
  }

  @Patch(':id/status') @RequirePermission(VIEW, EDIT)
  async status(@Param('id') id: string, @Res() _res: Response) {
    const ticket = await this.find(id);
    const form = await validForm({ status: required(oneOf(...Object.keys(STATUSES))), resolution_notes: nullable(string(LONGEST)) });
    const [status, now] = [text(form.status), this.projects.now()];
    const reopened = status === 'open' && ['closed', 'resolved'].includes(ticket.status);
    await this.save(ticket, status === 'resolved' ? { status, resolved_at: now, resolution_notes: (form.resolution_notes as string | undefined) ?? null } : status === 'closed' ? { status, closed_at: now } : reopened ? REOPENED : { status });
    return this.web.back({ success: 'تم تحديث حالة التذكرة' });
  }

  @Patch(':id/assign') @RequirePermission(VIEW, EDIT)
  async assign(@Param('id') id: string, @Res() _res: Response) {
    const ticket = await this.find(id);
    const person = idOf((await validForm({ assigned_to: nullable(exists('users', { tenant_id: currentUser().tenantId ?? undefined })) })).assigned_to);
    if (person) {
      const [fit] = await context().db.$queryRaw<unknown[]>`select 1 from users u where u.id = ${person} and (u.role in (${join(HELPERS)}) or exists (select 1 from user_role ur join roles r on r.id = ur.role_id and r.deleted_at is null where ur.user_id = u.id and r.slug = 'superadmin'))`;
      if (!fit) return this.web.backWithErrors({ assigned_to: ['يمكن تعيين التذكرة فقط للموظفين أو فريق الموارد البشرية'] });
    }
    await this.save(ticket, { assigned_to: person });
    return this.web.back({ success: 'تم تعيين الوكيل بنجاح' });
  }
}
